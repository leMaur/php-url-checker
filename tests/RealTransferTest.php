<?php

declare(strict_types=1);

use Lemaur\UrlChecker\Enums\FailureKind;
use Lemaur\UrlChecker\Tests\Support\LocalServer;
use Lemaur\UrlChecker\UrlChecker;

/*
 * These tests send real requests to a web server on this machine. Nothing is
 * faked, so they cover the transfer itself. The server answers 405 to every
 * method but GET.
 */

beforeAll(function (): void {
    LocalServer::start();
});

afterAll(function (): void {
    LocalServer::stop();
});

it('returns the answer of a server', function (string $path, int $statusCode, string $reasonPhrase): void {
    expect(UrlChecker::check(LocalServer::url($path)))
        ->statusCode->toBe($statusCode)
        ->reasonPhrase->toBe($reasonPhrase)
        ->failureKind->toBeNull();
})->with([
    'ok' => ['/ok', 200, 'OK'],
    'no content' => ['/no-content', 204, 'No Content'],
    'forbidden' => ['/forbidden', 403, 'Forbidden'],
    'not found' => ['/missing', 404, 'Not Found'],
    'internal server error' => ['/error', 500, 'Internal Server Error'],
]);

it('follows the redirect of a server', function (string $path): void {
    expect(UrlChecker::check(LocalServer::url($path)))
        ->statusCode->toBe(200)
        ->failureKind->toBeNull();
})->with([
    'moved permanently, absolute path' => ['/moved'],
    'found, relative path' => ['/nested/relative'],
    'see other' => ['/see-other'],
]);

it('follows a chain of redirects up to the maximum', function (?int $maxRedirects, int $statusCode): void {
    // /chain/3 answers 302, /chain/2 answers 307, /chain/1 answers 308, /ok answers 200.
    expect(UrlChecker::check(LocalServer::url('/chain/3'), maxRedirects: $maxRedirects))
        ->statusCode->toBe($statusCode)
        ->failureKind->toBeNull();
})->with([
    'no redirects' => [0, 302],
    'one redirect' => [1, 307],
    'two redirects' => [2, 308],
    'three redirects' => [3, 200],
    'default' => [null, 200],
]);

it('sends the user agent and the extra headers to a server', function (string $path): void {
    $response = UrlChecker::check(
        LocalServer::url($path),
        userAgent: 'MyApp/1.0',
        headers: ['Accept-Language' => 'en-GB,en;q=0.9'],
    );

    expect($response->statusCode)->toBe(200)
        ->and($response->headers['X-Seen-User-Agent'] ?? [])->toBe(['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/107.0.5304.87 Safari/537.36 MyApp/1.0'])
        ->and($response->headers['X-Seen-Accept-Language'] ?? [])->toBe(['en-GB,en;q=0.9']);
})->with([
    'direct' => ['/headers'],
    'after a redirect' => ['/to-headers'],
]);

it('does not wait for the response body', function (): void {
    // The server needs ten seconds to send the whole body.
    $start = hrtime(true);

    $response = UrlChecker::check(LocalServer::url('/slow-body'), timeout: 30);

    expect($response->statusCode)->toBe(200)
        ->and((hrtime(true) - $start) / 1_000_000_000)->toBeLessThan(5.0);
});

it('applies the timeout argument', function (int $timeout, int $statusCode, ?FailureKind $failureKind): void {
    // The server answers after one and a half seconds.
    expect(UrlChecker::check(LocalServer::url('/slow-headers'), timeout: $timeout))
        ->statusCode->toBe($statusCode)
        ->failureKind->toBe($failureKind);
})->with([
    'shorter than the answer' => [1, 500, FailureKind::Timeout],
    'longer than the answer' => [10, 200, null],
]);
