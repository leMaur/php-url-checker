<?php

declare(strict_types=1);

namespace Lemaur\UrlChecker;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;
use GuzzleHttp\Exception\InvalidArgumentException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Exception\MalformedUriException;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriComparator;
use GuzzleHttp\Psr7\UriResolver;
use Lemaur\UrlChecker\DataTransferObject\CheckData;
use Lemaur\UrlChecker\Enums\FailureKind;
use Lemaur\UrlChecker\Exceptions\BlockResponseBodyDownloadException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final class UrlChecker
{
    /**
     * Default maximum number of redirect hops to follow before giving up
     * and returning the last redirect response as-is. Guards against
     * redirect loops causing unbounded recursion.
     */
    public const DEFAULT_MAX_REDIRECTS = 5;

    /**
     * Status codes of the redirects that are followed.
     */
    private const array REDIRECT_STATUS_CODES = [301, 302, 303, 307, 308];

    /**
     * Request headers that are not sent on to another origin after a redirect.
     */
    private const array CREDENTIAL_HEADERS = ['Authorization', 'Cookie'];

    /**
     * @var array<int, ResponseInterface|Throwable|callable>
     */
    private static array $queue = [];

    /**
     * The faked items of this check. Set when the check is faked.
     *
     * @var array<int, ResponseInterface|Throwable|callable>
     */
    private array $fakeQueue = [];

    private ?MockHandler $mockHandler = null;

    /**
     * The URL of the request that was sent last. It changes with every redirect.
     */
    private string $requestedUrl = '';

    /**
     * Queue the responses served to the next call of `check()`, one per request.
     * When a check follows more redirects than there are queued items, the last
     * item is served again.
     *
     * An item can also be a Guzzle exception, to fake a failed transfer, or a
     * callable that receives the request and returns a response.
     *
     * @param array<int, ResponseInterface|Throwable|callable> $queue
     */
    public static function fake(array $queue): void
    {
        self::$queue = $queue;
    }

    /**
     * @param array<string, string> $headers Extra request headers. A `User-Agent` entry replaces the whole default user agent, and `$userAgent` is then ignored. `Authorization` and `Cookie` are not sent on when a redirect leads to another origin.
     */
    public static function check(string $url, ?string $userAgent = null, ?int $connectTimeout = null, ?int $timeout = null, ?int $maxRedirects = null, array $headers = []): CheckData
    {
        $checker = new self();

        try {
            $response = $checker->getResponse($url, $userAgent, $connectTimeout, $timeout, $maxRedirects ?? self::DEFAULT_MAX_REDIRECTS, $headers);

            if (!$response instanceof ResponseInterface) {
                return new CheckData(
                    statusCode: 500,
                    reasonPhrase: '',
                    failureKind: FailureKind::Unknown,
                );
            }

            return new CheckData(
                statusCode: $response->getStatusCode(),
                reasonPhrase: $response->getReasonPhrase(),
                headers: $response->getHeaders(),
            );
        } catch (MalformedUriException $malformedUriException) {
            return new CheckData(
                statusCode: 500,
                reasonPhrase: $malformedUriException->getMessage(),
                failureKind: FailureKind::InvalidUrl,
            );
        } catch (GuzzleException $guzzleException) {
            $failureKind = FailureKind::fromThrowable($guzzleException);

            if ($failureKind === FailureKind::Unknown && !self::hasSchemeAndHost($checker->requestedUrl)) {
                $failureKind = FailureKind::InvalidUrl;
            }

            return new CheckData(
                statusCode: 500,
                reasonPhrase: $guzzleException->getMessage(),
                failureKind: $failureKind,
            );
        }
    }

    private static function hasSchemeAndHost(string $url): bool
    {
        $parts = parse_url($url);

        return is_array($parts) && isset($parts['scheme'], $parts['host']);
    }

    private function isFake(): bool
    {
        return $this->mockHandler instanceof MockHandler;
    }

    /**
     * @return array{handler?: HandlerStack}
     */
    private function getConfig(): array
    {
        if (self::$queue === []) {
            return [];
        }

        $this->fakeQueue = self::$queue;
        $this->mockHandler = new MockHandler($this->fakeQueue);

        return ['handler' => HandlerStack::create($this->mockHandler)];
    }

    /**
     * Serve the last queued item again once the fake queue is used up, so a
     * single queued redirect keeps redirecting until `maxRedirects` stops it.
     */
    private function refillFakeQueue(): void
    {
        if (!$this->mockHandler instanceof MockHandler || $this->mockHandler->count() > 0) {
            return;
        }

        $queue = $this->fakeQueue;
        $last = array_pop($queue);

        if ($last === null) {
            return;
        }

        $this->mockHandler->append($last);
    }

    /**
     * @param array<string, string> $headers
     *
     * @throws GuzzleException
     * @throws MalformedUriException
     */
    private function getResponse(string $url, ?string $userAgent, ?int $connectTimeout, ?int $timeout, int $redirectsLeft, array $headers): ?ResponseInterface
    {
        $client = new Client($this->getConfig());

        while (true) {
            $this->requestedUrl = $url;

            $response = $this->request($client, $url, $userAgent, $connectTimeout, $timeout, $headers);

            if (!$response instanceof ResponseInterface) {
                return null;
            }

            if ($redirectsLeft <= 0 || !in_array($response->getStatusCode(), self::REDIRECT_STATUS_CODES, strict: true)) {
                return $response;
            }

            $location = $response->getHeader('Location')[0] ?? '';

            if ($location === '') {
                return $response;
            }

            $target = $this->resolveLocation($url, $location);

            if ($this->isCrossOrigin($url, $target)) {
                $headers = $this->withoutCredentials($headers);
            }

            $url = $target;
            --$redirectsLeft;
        }
    }

    /**
     * A real transfer stops in `on_headers`, before the body is downloaded and
     * before Guzzle acts on the status code. A faked transfer has no headers
     * event: it returns the queued item, so redirects and error status codes
     * are left to this class in both cases.
     *
     * @param array<string, string> $headers
     *
     * @throws GuzzleException
     */
    private function request(Client $client, string $url, ?string $userAgent, ?int $connectTimeout, ?int $timeout, array $headers): ?ResponseInterface
    {
        $response = null;

        $options = [
            'allow_redirects' => false,
            'http_errors' => false,
            'connect_timeout' => $connectTimeout ?? 2,
            'timeout' => $timeout ?? 5,
            'headers' => $this->buildHeaders($userAgent, $headers),
        ];

        if ($this->isFake()) {
            $this->refillFakeQueue();

            return $client->get($url, $options);
        }

        try {
            $client->get($url, [
                ...$options,
                'on_headers' => static function (ResponseInterface $responseWithOnlyHeaders) use (&$response): never {
                    $response = $responseWithOnlyHeaders;
                    throw new BlockResponseBodyDownloadException();
                },
            ]);
        } catch (RequestException $requestException) {
            if (!(object) $requestException->getPrevious() instanceof BlockResponseBodyDownloadException) {
                throw $requestException;
            }
        }

        return $response;
    }

    /**
     * The default user agent, followed by the caller's headers. A caller's
     * header replaces a header of the same name, whatever the case of the name.
     *
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    private function buildHeaders(?string $userAgent, array $headers): array
    {
        $requestHeaders = [
            'User-Agent' => implode(' ', array_filter([
                'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7)',
                'AppleWebKit/537.36 (KHTML, like Gecko)',
                'HeadlessChrome/107.0.5304.87',
                'Safari/537.36',
                $userAgent,
            ])),
        ];

        foreach ($headers as $name => $value) {
            $requestHeaders = $this->withoutHeaders($requestHeaders, [$name]);
            $requestHeaders[$name] = $value;
        }

        return $requestHeaders;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    private function withoutCredentials(array $headers): array
    {
        return $this->withoutHeaders($headers, self::CREDENTIAL_HEADERS);
    }

    /**
     * @param array<string, string> $headers
     * @param array<int, string> $names
     *
     * @return array<string, string>
     */
    private function withoutHeaders(array $headers, array $names): array
    {
        $names = array_map(strtolower(...), $names);

        return array_filter(
            $headers,
            static fn (string $name): bool => !in_array(strtolower($name), $names, strict: true),
            ARRAY_FILTER_USE_KEY,
        );
    }

    private function isCrossOrigin(string $url, string $target): bool
    {
        return UriComparator::isCrossOrigin(new Uri($url), new Uri($target));
    }

    /**
     * Turn a `Location` header into the URL of the next request. An absolute
     * URL is used as it is written. A network-path reference (`//host/path`)
     * or a relative path is resolved against the URL that redirected.
     *
     * @throws InvalidArgumentException
     */
    private function resolveLocation(string $url, string $location): string
    {
        try {
            $target = new Uri($location);

            if (Uri::isAbsolute($target)) {
                return $location;
            }

            return (string) UriResolver::resolve(new Uri($url), $target);
        } catch (\InvalidArgumentException $invalidArgumentException) {
            throw new InvalidArgumentException(sprintf('The redirect target "%s" is not a valid URL.', $location), $invalidArgumentException->getCode(), previous: $invalidArgumentException);
        }
    }

    public function __destruct()
    {
        self::$queue = [];
    }
}
