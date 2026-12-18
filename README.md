# Check the URL HTTP response status code and reason phrase.

[![Latest Version on Packagist](https://img.shields.io/packagist/v/lemaur/php-url-checker.svg?style=flat-square)](https://packagist.org/packages/lemaur/php-url-checker)
[![Total Downloads](https://img.shields.io/packagist/dt/lemaur/php-url-checker.svg?style=flat-square)](https://packagist.org/packages/lemaur/php-url-checker)
[![License](https://img.shields.io/packagist/l/lemaur/php-url-checker.svg?style=flat-square&color=yellow)](https://github.com/leMaur/php-url-checker/blob/main/LICENSE.md)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/lemaur/php-url-checker/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/leMaur/php-url-checker/actions/workflows/run-tests.yml)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/lemaur/php-url-checker/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/leMaur/php-url-checker/actions/workflows/fix-php-code-style-issues.yml)
[![GitHub Sponsors](https://img.shields.io/github/sponsors/lemaur?style=flat-square&color=ea4aaa)](https://github.com/sponsors/leMaur)
[![Trees](https://img.shields.io/badge/dynamic/json?color=yellowgreen&style=flat-square&label=Trees&query=%24.total&url=https%3A%2F%2Fpublic.offset.earth%2Fusers%2Flemaur%2Ftrees)](https://ecologi.com/lemaur?r=6012e849de97da001ddfd6c9)

This package for PHP provide a class to check the URL HTTP response without downloading the HTTP content in response.

This reduces the bandwidth and the response time.

## Support Me

Hey folks,

Do you like this package? Do you find it useful and it fits well in your project?

I am glad to help you, and I would be so grateful if you considered supporting my work.

You can even choose 😃:
* You can [sponsor me 😎](https://github.com/sponsors/leMaur) with a monthly subscription.
* You can [buy me a coffee ☕ or a pizza 🍕](https://github.com/sponsors/leMaur?frequency=one-time&sponsor=leMaur) just for this package.
* You can [plant trees 🌴](https://ecologi.com/lemaur?r=6012e849de97da001ddfd6c9). By using this link we will both receive 30 trees for free and the planet (and me) will thank you. 
* You can "Star ⭐" this repository (it's free 😉).

## Installation

You can install the package via composer:

```bash
composer require lemaur/php-url-checker
```

## Usage

The class `Lemaur\UrlChecker\UrlChecker` provides a static method `check` where accepts the URL to check as first parameter
and the user agent string as a second parameter.  

Redirects (`301`, `302`, `303`, `307`, `308`) are followed automatically, up to `maxRedirects` hops
(default `5`). Set `maxRedirects: 0` to return the redirect response without following it.
A relative `Location` header is resolved against the URL that redirected. An absolute one is requested as it is written.
A redirect response with no `Location` header, or an empty one, is returned as it is.

Here you can see how to use it 👇

```php
use Lemaur\UrlChecker\UrlChecker;

$response = UrlChecker::check(
    url: 'https://google.com', 
    userAgent: 'MyApp/1.0 (UrlChecker)',
    connectTimeout: 5,
    timeout: 10,
    maxRedirects: 5,
    headers: ['Accept-Language' => 'en-GB,en;q=0.9'],
);
// \Lemaur\UrlChecker\DataTransferObject\CheckData

$response->statusCode;
// (int) 200

$response->reasonPhrase;
// (string) 'OK'

$response->headers;
// (array) ['Date' => ['Sun, 24 Mar 2024 09:06:08 GMT']]

$response->failureKind;
// null
```

### Request headers

The `userAgent` argument is added at the end of the default user agent.
Use `headers` to send extra request headers. A `User-Agent` entry in `headers` replaces the whole
default user agent, and the `userAgent` argument is then ignored.

```php
UrlChecker::check(
    url: 'https://google.com',
    headers: ['User-Agent' => 'MyApp/1.0 (UrlChecker)'],
);
```

Header names are matched without regard to case: when a name is given twice, the last one is sent.
The headers are sent again after a redirect, with one exception: `Authorization` and `Cookie`
are not sent on when a redirect leads to another origin (another scheme, host or port).

### Checks that end without a response

When the last request gets no answer, `statusCode` is `500`, `reasonPhrase` holds the error message and
`failureKind` says what went wrong. This is also the case when a redirect leads to a host that does not answer,
and when the URL, or the target of a redirect, is not a valid absolute URL.
When the check ends with the answer of a server, `failureKind` is `null`, whatever the status code.

```php
use Lemaur\UrlChecker\Enums\FailureKind;

$response = UrlChecker::check('https://this-host-does-not-exist.example');

$response->statusCode;
// (int) 500

$response->failureKind;
// FailureKind::DnsResolution
```

| `FailureKind` | Meaning |
|---|---|
| `DnsResolution` | The host name does not resolve. |
| `ConnectionFailed` | The connection could not be opened, or it was dropped. |
| `Timeout` | No answer arrived within `connectTimeout` or `timeout`. |
| `Tls` | The TLS handshake or the certificate verification failed. |
| `InvalidUrl` | The URL, or a redirect target, is not a valid absolute URL. |
| `Unknown` | The transfer failed for another reason. |

`DnsResolution`, `Tls` and, with Guzzle 7, `Timeout` are read from the error number of cURL.
Without the cURL extension those failures are reported as `ConnectionFailed` or `Unknown`.

That class also provides another method to help you write unit tests.

It mocks the response to prevents any external network call. It accepts an array of `GuzzleHttp\Psr7\Response`.
```php
UrlChecker::fake([
    new \GuzzleHttp\Psr7\Response(200),
]);

$response = UrlChecker::check('https://dummy-url.com');

$response->statusCode;
// (int) 200
```

The queue is served to the next call of `check()`, one item per request, so you can fake a redirect chain.
When a check follows more redirects than there are queued items, the last item is served again.
An item can also be a Guzzle exception, to fake a failed transfer.
```php
UrlChecker::fake([
    new \GuzzleHttp\Psr7\Response(302, ['Location' => '/new-path']),
    new \GuzzleHttp\Psr7\Response(200),
]);

UrlChecker::check('https://dummy-url.com')->statusCode;
// (int) 200

UrlChecker::fake([
    new \GuzzleHttp\Exception\ConnectException(
        'cURL error 6: Could not resolve host: dummy-url.com',
        new \GuzzleHttp\Psr7\Request('GET', 'https://dummy-url.com'),
    ),
]);

UrlChecker::check('https://dummy-url.com')->failureKind;
// FailureKind::DnsResolution
```

## Testing

```bash
composer test
```

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information what has changed recently.

## Security Vulnerability

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## Credits

This package has been inspired by [Chris White](https://github.com/cwhite92)'s [blog post](https://chriswhite.is/coding/inspecting-http-response-headers-without-downloading-body-with-guzzle/). 

- [Maurizio](https://github.com/lemaur)
- [Chris White](https://github.com/cwhite92)
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
