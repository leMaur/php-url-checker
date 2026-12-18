<?php

declare(strict_types=1);

namespace Lemaur\UrlChecker\Enums;

use GuzzleHttp\Exception\ConnectTimeoutException;
use GuzzleHttp\Exception\NetworkTimeoutException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Exception\InvalidArgumentException;
use Throwable;

/**
 * Why a check ended without an HTTP response.
 */
enum FailureKind: string
{
    /** The host name does not resolve. */
    case DnsResolution = 'dns_resolution';

    /** The connection could not be opened, or it was dropped. */
    case ConnectionFailed = 'connection_failed';

    /** No answer arrived within the connect timeout or the total timeout. */
    case Timeout = 'timeout';

    /** The TLS handshake or the certificate verification failed. */
    case Tls = 'tls';

    /** The URL, or a redirect target, is not a valid absolute URL. */
    case InvalidUrl = 'invalid_url';

    /** The transfer failed for a reason that is not one of the above. */
    case Unknown = 'unknown';

    /**
     * cURL error numbers, grouped by the kind of failure they describe. Error 5
     * (the name of a proxy does not resolve) is a connection failure: it says
     * nothing about the host of the checked URL.
     *
     * @see https://curl.se/libcurl/c/libcurl-errors.html
     */
    private const array CURL_ERRORS = [
        self::DnsResolution->value => [6],
        self::Timeout->value => [28],
        self::ConnectionFailed->value => [5, 7, 52, 55, 56],
        self::Tls->value => [35, 51, 53, 54, 58, 59, 60, 64, 66, 77, 80, 82, 83, 90, 91, 98, 101],
        self::InvalidUrl->value => [1, 3],
    ];

    /**
     * Timeout exceptions that exist from Guzzle 8 on. A `::class` constant is
     * only a string, so this file also loads with Guzzle 7.
     */
    private const array TIMEOUT_EXCEPTIONS = [
        ConnectTimeoutException::class,
        NetworkTimeoutException::class,
        ResponseTimeoutException::class,
    ];

    /**
     * @internal
     */
    public static function fromThrowable(Throwable $throwable): self
    {
        foreach (self::TIMEOUT_EXCEPTIONS as $timeoutException) {
            if ($throwable instanceof $timeoutException) {
                return self::Timeout;
            }
        }

        $curlError = self::curlErrorNumber($throwable->getMessage());

        if ($curlError !== null) {
            foreach (self::CURL_ERRORS as $kind => $numbers) {
                if (in_array($curlError, $numbers, strict: true)) {
                    return self::from($kind);
                }
            }

            return self::Unknown;
        }

        return match (true) {
            $throwable instanceof ConnectException => self::ConnectionFailed,
            $throwable instanceof InvalidArgumentException => self::InvalidUrl,
            default => self::Unknown,
        };
    }

    /**
     * Guzzle starts the message of a failed cURL transfer with the error number.
     */
    private static function curlErrorNumber(string $message): ?int
    {
        if (preg_match('/^cURL error (\d+):/', $message, $matches) !== 1) {
            return null;
        }

        return (int) $matches[1];
    }
}
