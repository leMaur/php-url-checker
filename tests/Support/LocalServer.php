<?php

declare(strict_types=1);

namespace Lemaur\UrlChecker\Tests\Support;

use RuntimeException;

/**
 * PHP's built-in web server on a free local port, for the tests that send
 * real requests.
 */
final class LocalServer
{
    private const string IDENTITY = 'php-url-checker test server';

    /**
     * @var resource|null
     */
    private static $process;

    private static int $port = 0;

    public static function start(): void
    {
        if (is_resource(self::$process)) {
            return;
        }

        // Another program can take the free port before the server binds it,
        // so a start that does not answer is tried again on another port.
        for ($attempt = 1; $attempt <= 3; ++$attempt) {
            if (self::startOn(self::freePort())) {
                return;
            }

            self::stop();
        }

        throw new RuntimeException('The local web server could not be started.');
    }

    public static function stop(): void
    {
        if (!is_resource(self::$process)) {
            return;
        }

        proc_terminate(self::$process);
        proc_close(self::$process);

        self::$process = null;
    }

    public static function url(string $path): string
    {
        return 'http://127.0.0.1:'.self::$port.$path;
    }

    private static function startOn(int $port): bool
    {
        $nullDevice = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';

        $process = proc_open(
            [PHP_BINARY, '-d', 'output_buffering=0', '-S', '127.0.0.1:'.$port, dirname(__DIR__).'/Fixtures/server.php'],
            [['file', $nullDevice, 'r'], ['file', $nullDevice, 'w'], ['file', $nullDevice, 'w']],
            $pipes,
        );

        if (!is_resource($process)) {
            return false;
        }

        self::$process = $process;
        self::$port = $port;

        $deadline = hrtime(true) + 10_000_000_000;

        while (hrtime(true) < $deadline) {
            $status = proc_get_status($process);

            if (!$status['running']) {
                return false;
            }

            if (self::answersAsProcess($status['pid'])) {
                return true;
            }

            usleep(50_000);
        }

        return false;
    }

    /**
     * True when the server on the port is the process that was just started,
     * and not another server that took the port first.
     */
    private static function answersAsProcess(int $processId): bool
    {
        $context = stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true]]);

        return @file_get_contents(self::url('/identity'), false, $context) === self::IDENTITY.' '.$processId;
    }

    private static function freePort(): int
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');

        if ($socket === false) {
            throw new RuntimeException('No free local port was found.');
        }

        $name = (string) stream_socket_get_name($socket, false);

        fclose($socket);

        return (int) substr($name, (int) strrpos($name, ':') + 1);
    }
}
