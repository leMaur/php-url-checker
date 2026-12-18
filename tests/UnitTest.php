<?php

declare(strict_types=1);

use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\InvalidArgumentException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\RequestException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Lemaur\UrlChecker\Enums\FailureKind;
use Lemaur\UrlChecker\UrlChecker;
use Psr\Http\Message\RequestInterface;

it('returns status code and reason phrase', function ($statusCode, $reasonPhrase): void {
    UrlChecker::fake([new Response($statusCode)]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe($statusCode)
        ->reasonPhrase->toBe($reasonPhrase);
})->with([
    'status code 200' => [200, 'OK'],
    'status code 201' => [201, 'Created'],
    'status code 202' => [202, 'Accepted'],
    'status code 204' => [204, 'No Content'],
    'status code 400' => [400, 'Bad Request'],
    'status code 401' => [401, 'Unauthorized'],
    'status code 403' => [403, 'Forbidden'],
    'status code 404' => [404, 'Not Found'],
    'status code 405' => [405, 'Method Not Allowed'],
    'status code 500' => [500, 'Internal Server Error'],
    'status code 502' => [502, 'Bad Gateway'],
    'status code 503' => [503, 'Service Unavailable'],
]);

it('returns the response headers', function (): void {
    UrlChecker::fake([new Response(200, ['X-Checked' => 'yes'])]);

    expect(UrlChecker::check('https://foo.bar')->headers)
        ->toBe(['X-Checked' => ['yes']]);
});

it('stops following redirects after the maximum number of hops', function (int $statusCode): void {
    // In fake mode every hop re-serves the same queued response, so a redirect
    // status code recurses indefinitely unless the maxRedirects guard stops it.
    UrlChecker::fake([new Response($statusCode, ['Location' => 'https://foo.bar/loop'])]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe($statusCode);
})->with([
    'moved permanently 301' => [301],
    'found 302' => [302],
    'temporary redirect 307' => [307],
    'permanent redirect 308' => [308],
]);

it('does not follow redirects when maxRedirects is zero', function (): void {
    UrlChecker::fake([new Response(301, ['Location' => 'https://foo.bar/elsewhere'])]);

    expect(UrlChecker::check('https://foo.bar', maxRedirects: 0))
        ->statusCode->toBe(301);
});

it('sends one request more than the number of redirects it may follow', function (?int $maxRedirects, int $expectedRequests): void {
    $requests = 0;

    UrlChecker::fake([
        static function () use (&$requests): Response {
            ++$requests;

            return new Response(302, ['Location' => 'https://foo.bar/loop']);
        },
    ]);

    expect(UrlChecker::check('https://foo.bar', maxRedirects: $maxRedirects))
        ->statusCode->toBe(302);

    expect($requests)->toBe($expectedRequests);
})->with([
    'no redirects' => [0, 1],
    'two redirects' => [2, 3],
    'default' => [null, UrlChecker::DEFAULT_MAX_REDIRECTS + 1],
]);

it('follows a redirect', function (int $statusCode): void {
    UrlChecker::fake([
        new Response($statusCode, ['Location' => 'https://foo.bar/elsewhere']),
        new Response(200),
    ]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe(200);
})->with([
    'moved permanently 301' => [301],
    'found 302' => [302],
    'see other 303' => [303],
    'temporary redirect 307' => [307],
    'permanent redirect 308' => [308],
]);

it('resolves the redirect target against the url that redirected', function (string $url, string $location, string $expected): void {
    $requested = null;

    UrlChecker::fake([
        new Response(302, ['Location' => $location]),
        static function (RequestInterface $request) use (&$requested): Response {
            $requested = (string) $request->getUri();

            return new Response(200);
        },
    ]);

    expect(UrlChecker::check($url))
        ->statusCode->toBe(200)
        ->failureKind->toBeNull();

    expect($requested)->toBe($expected);
})->with([
    'absolute url' => ['https://foo.bar/a/b', 'https://baz.qux/c', 'https://baz.qux/c'],
    'absolute url, used as it is written' => ['https://foo.bar/a/b', 'https://baz.qux/c/../d', 'https://baz.qux/c/../d'],
    'absolute path' => ['https://foo.bar/a/b', '/c', 'https://foo.bar/c'],
    'relative path' => ['https://foo.bar/a/b', 'c', 'https://foo.bar/a/c'],
    'parent path' => ['https://foo.bar/a/b/c', '../d', 'https://foo.bar/a/d'],
    'network-path reference' => ['https://foo.bar/a/b', '//baz.qux/c', 'https://baz.qux/c'],
    'query only' => ['https://foo.bar/a/b', '?page=2', 'https://foo.bar/a/b?page=2'],
]);

it('resolves a relative redirect target against the previous hop', function (): void {
    $requested = null;

    UrlChecker::fake([
        new Response(302, ['Location' => '/different/c']),
        new Response(302, ['Location' => 'next']),
        static function (RequestInterface $request) use (&$requested): Response {
            $requested = (string) $request->getUri();

            return new Response(200);
        },
    ]);

    UrlChecker::check('https://foo.bar/a/b');

    expect($requested)->toBe('https://foo.bar/different/next');
});

it('returns the redirect response when it has no location', function (array $headers): void {
    $requests = 0;

    UrlChecker::fake([
        static function () use (&$requests, $headers): Response {
            ++$requests;

            return new Response(302, $headers);
        },
    ]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe(302)
        ->failureKind->toBeNull();

    expect($requests)->toBe(1);
})->with([
    'no location header' => [[]],
    'empty location header' => [['Location' => '']],
]);

it('reports an invalid redirect target', function (): void {
    UrlChecker::fake([
        new Response(302, ['Location' => 'http://']),
        new Response(200),
    ]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe(500)
        ->reasonPhrase->toBe('The redirect target "http://" is not a valid URL.')
        ->failureKind->toBe(FailureKind::InvalidUrl);
});

it('reports an invalid url when a redirect target has no host', function (): void {
    UrlChecker::fake([
        new Response(302, ['Location' => 'mailto:someone@foo.bar']),
        new RequestException('URI must include a scheme and host.', new Request('GET', 'mailto:someone@foo.bar')),
    ]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe(500)
        ->failureKind->toBe(FailureKind::InvalidUrl);
});

it('reports why a check ended without a response', function (Throwable $failure, FailureKind $expected): void {
    UrlChecker::fake([$failure]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe(500)
        ->reasonPhrase->toBe($failure->getMessage())
        ->failureKind->toBe($expected);
})->with([
    'host does not resolve' => [
        new ConnectException('cURL error 6: Could not resolve host: foo.bar (see https://curl.se/libcurl/c/libcurl-errors.html)', new Request('GET', 'https://foo.bar')),
        FailureKind::DnsResolution,
    ],
    'connection refused' => [
        new ConnectException('cURL error 7: Failed to connect to foo.bar port 443 (see https://curl.se/libcurl/c/libcurl-errors.html)', new Request('GET', 'https://foo.bar')),
        FailureKind::ConnectionFailed,
    ],
    'timeout' => [
        new ConnectException('cURL error 28: Operation timed out after 5001 milliseconds with 0 bytes received (see https://curl.se/libcurl/c/libcurl-errors.html)', new Request('GET', 'https://foo.bar')),
        FailureKind::Timeout,
    ],
    'certificate problem' => [
        new ConnectException('cURL error 60: SSL certificate problem: certificate has expired (see https://curl.se/libcurl/c/libcurl-errors.html)', new Request('GET', 'https://foo.bar')),
        FailureKind::Tls,
    ],
    'malformed url' => [
        new ConnectException('cURL error 3: URL rejected: Malformed input to a URL function (see https://curl.se/libcurl/c/libcurl-errors.html)', new Request('GET', 'https://foo.bar')),
        FailureKind::InvalidUrl,
    ],
    'curl error outside the known groups' => [
        new ConnectException('cURL error 18: Transferred a partial file (see https://curl.se/libcurl/c/libcurl-errors.html)', new Request('GET', 'https://foo.bar')),
        FailureKind::Unknown,
    ],
    'curl error number that is not at the start of the message' => [
        new RequestException('Unexpected value: cURL error 28: timed out', new Request('GET', 'https://foo.bar')),
        FailureKind::Unknown,
    ],
    'connection failure without a curl error number' => [
        new ConnectException('Connection refused for URI https://foo.bar', new Request('GET', 'https://foo.bar')),
        FailureKind::ConnectionFailed,
    ],
    'invalid argument' => [
        new InvalidArgumentException('URI must include a scheme and host.'),
        FailureKind::InvalidUrl,
    ],
]);

it('reports a timeout for the timeout exceptions of guzzle 8', function (string $exception, string $message): void {
    UrlChecker::fake([new $exception($message, new Request('GET', 'https://foo.bar'))]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe(500)
        ->failureKind->toBe(FailureKind::Timeout);
})->with([
    'connect timeout' => [ConnectTimeoutException::class, 'The connection was not opened in time.'],
    'connect timeout with another curl error number' => [ConnectTimeoutException::class, 'cURL error 7: Failed to connect to foo.bar port 443'],
    'network timeout' => [NetworkTimeoutException::class, 'The transfer did not end in time.'],
])->skip(fn (): bool => !class_exists(ConnectTimeoutException::class), 'These exceptions exist from Guzzle 8 on.');

it('reports a timeout for the response timeout exception of guzzle 8', function (): void {
    UrlChecker::fake([
        new ResponseTimeoutException('The response did not arrive in time.', new Request('GET', 'https://foo.bar'), new Response(200)),
    ]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe(500)
        ->failureKind->toBe(FailureKind::Timeout);
})->skip(fn (): bool => !class_exists(ResponseTimeoutException::class), 'This exception exists from Guzzle 8 on.');

it('reports an invalid url when the url has no scheme and host', function (string $url, Throwable $failure, FailureKind $expected): void {
    UrlChecker::fake([$failure]);

    expect(UrlChecker::check($url))
        ->statusCode->toBe(500)
        ->failureKind->toBe($expected);
})->with([
    'no scheme and host' => ['not a url', new RequestException('URI must include a scheme and host.', new Request('GET', 'https://foo.bar')), FailureKind::InvalidUrl],
    'path only' => ['/a/b', new RequestException('URI must include a scheme and host.', new Request('GET', 'https://foo.bar')), FailureKind::InvalidUrl],
    'absolute url' => ['https://foo.bar', new RequestException('URI must include a scheme and host.', new Request('GET', 'https://foo.bar')), FailureKind::Unknown],
    'another failure kind is kept' => ['not a url', new ConnectException('cURL error 28: Operation timed out', new Request('GET', 'https://foo.bar')), FailureKind::Timeout],
]);

it('reports an invalid url without sending a request', function (string $url): void {
    // Not faked: Guzzle refuses these strings before it opens a connection.
    expect(UrlChecker::check($url))
        ->statusCode->toBe(500)
        ->failureKind->toBe(FailureKind::InvalidUrl);
})->with([
    'no scheme and host' => ['not a url'],
    'scheme without a host' => ['http://'],
]);

it('reports no failure kind when a server answers', function (int $statusCode): void {
    UrlChecker::fake([new Response($statusCode)]);

    expect(UrlChecker::check('https://foo.bar'))
        ->statusCode->toBe($statusCode)
        ->failureKind->toBeNull();
})->with([
    'ok' => [200],
    'forbidden' => [403],
    'not found' => [404],
    'internal server error' => [500],
]);

it('serves the faked items in order and then repeats the last one', function (): void {
    $served = [];

    UrlChecker::fake([
        static function () use (&$served): Response {
            $served[] = 'first';

            return new Response(302, ['Location' => '/a']);
        },
        static function () use (&$served): Response {
            $served[] = 'second';

            return new Response(307, ['Location' => '/b']);
        },
    ]);

    expect(UrlChecker::check('https://foo.bar', maxRedirects: 3))
        ->statusCode->toBe(307);

    expect($served)->toBe(['first', 'second', 'second', 'second']);
});

it('sends the default user agent', function (?string $argument, string $expected): void {
    $userAgent = null;

    UrlChecker::fake([
        static function (RequestInterface $request) use (&$userAgent): Response {
            $userAgent = $request->getHeader('User-Agent');

            return new Response(200);
        },
    ]);

    UrlChecker::check('https://foo.bar', userAgent: $argument);

    expect($userAgent)->toBe([$expected]);
})->with([
    'without the user agent argument' => [null, 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/107.0.5304.87 Safari/537.36'],
    'with the user agent argument at the end' => ['MyApp/1.0', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/107.0.5304.87 Safari/537.36 MyApp/1.0'],
]);

it('sends extra request headers', function (): void {
    $headers = [];

    UrlChecker::fake([
        static function (RequestInterface $request) use (&$headers): Response {
            $headers = [
                'Accept-Language' => $request->getHeaderLine('Accept-Language'),
                'User-Agent' => $request->getHeaderLine('User-Agent'),
            ];

            return new Response(200);
        },
    ]);

    UrlChecker::check('https://foo.bar', userAgent: 'MyApp/1.0', headers: ['Accept-Language' => 'en-GB,en;q=0.9']);

    expect($headers['Accept-Language'])->toBe('en-GB,en;q=0.9')
        ->and($headers['User-Agent'])->toEndWith(' MyApp/1.0');
});

it('replaces the whole user agent with a user agent header', function (string $name): void {
    $userAgent = null;

    UrlChecker::fake([
        static function (RequestInterface $request) use (&$userAgent): Response {
            $userAgent = $request->getHeader('User-Agent');

            return new Response(200);
        },
    ]);

    UrlChecker::check('https://foo.bar', userAgent: 'MyApp/1.0', headers: [$name => 'MyCrawler/2.0']);

    expect($userAgent)->toBe(['MyCrawler/2.0']);
})->with([
    'canonical case' => ['User-Agent'],
    'lower case' => ['user-agent'],
]);

it('sends a header once when its name is given twice in different case', function (): void {
    $accept = null;

    UrlChecker::fake([
        static function (RequestInterface $request) use (&$accept): Response {
            $accept = $request->getHeader('Accept');

            return new Response(200);
        },
    ]);

    UrlChecker::check('https://foo.bar', headers: ['Accept' => 'text/html', 'accept' => 'application/json']);

    expect($accept)->toBe(['application/json']);
});

it('sends the extra request headers again after a redirect', function (): void {
    $acceptLanguage = null;

    UrlChecker::fake([
        new Response(301, ['Location' => '/elsewhere']),
        static function (RequestInterface $request) use (&$acceptLanguage): Response {
            $acceptLanguage = $request->getHeaderLine('Accept-Language');

            return new Response(200);
        },
    ]);

    UrlChecker::check('https://foo.bar', headers: ['Accept-Language' => 'en-GB']);

    expect($acceptLanguage)->toBe('en-GB');
});

it('sends credentials on only when a redirect stays on the same origin', function (string $location, bool $credentialsSent): void {
    $headers = [];

    UrlChecker::fake([
        new Response(302, ['Location' => $location]),
        static function (RequestInterface $request) use (&$headers): Response {
            $headers = [
                'Authorization' => $request->hasHeader('Authorization'),
                'Cookie' => $request->hasHeader('Cookie'),
                'Accept-Language' => $request->getHeaderLine('Accept-Language'),
            ];

            return new Response(200);
        },
    ]);

    UrlChecker::check('https://foo.bar/a', headers: [
        'authorization' => 'Bearer secret',
        'Cookie' => 'session=secret',
        'Accept-Language' => 'en-GB',
    ]);

    expect($headers)->toBe([
        'Authorization' => $credentialsSent,
        'Cookie' => $credentialsSent,
        'Accept-Language' => 'en-GB',
    ]);
})->with([
    'same origin, relative' => ['/b', true],
    'same origin, absolute' => ['https://foo.bar/b', true],
    'another host' => ['https://baz.qux/b', false],
    'another host, network-path reference' => ['//baz.qux/b', false],
    'from https to http' => ['http://foo.bar/b', false],
    'another port' => ['https://foo.bar:8443/b', false],
]);

it('does not send credentials back to the first origin after a cross-origin redirect', function (): void {
    $authorization = null;

    UrlChecker::fake([
        new Response(302, ['Location' => 'https://baz.qux/b']),
        new Response(302, ['Location' => 'https://foo.bar/c']),
        static function (RequestInterface $request) use (&$authorization): Response {
            $authorization = $request->hasHeader('Authorization');

            return new Response(200);
        },
    ]);

    UrlChecker::check('https://foo.bar/a', headers: ['Authorization' => 'Bearer secret']);

    expect($authorization)->toBeFalse();
});
