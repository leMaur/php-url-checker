<?php

declare(strict_types=1);

/*
 * Router of the local web server that the real transfer tests talk to.
 * Started by Lemaur\UrlChecker\Tests\Support\LocalServer.
 */

$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);

    return;
}

switch ($path) {
    case '/identity':
        // The process id tells the test which server answered.
        echo 'php-url-checker test server '.getmypid();

        break;

    case '/ok':
        echo 'ok';

        break;

    case '/no-content':
        http_response_code(204);

        break;

    case '/forbidden':
        http_response_code(403);
        echo 'forbidden';

        break;

    case '/error':
        http_response_code(500);
        echo 'error';

        break;

    case '/moved':
        header('Location: /ok', true, 301);

        break;

    case '/nested/relative':
        // Resolves to /nested/target. /target does not exist.
        header('Location: target', true, 302);

        break;

    case '/nested/target':
        echo 'target';

        break;

    case '/see-other':
        header('Location: /ok', true, 303);

        break;

    case '/chain/3':
        header('Location: /chain/2', true, 302);

        break;

    case '/chain/2':
        header('Location: /chain/1', true, 307);

        break;

    case '/chain/1':
        header('Location: /ok', true, 308);

        break;

    case '/to-headers':
        header('Location: /headers', true, 307);

        break;

    case '/headers':
        header('X-Seen-User-Agent: '.($_SERVER['HTTP_USER_AGENT'] ?? ''));
        header('X-Seen-Accept-Language: '.($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));

        break;

    case '/slow-headers':
        usleep(1_500_000);
        echo 'late';

        break;

    case '/slow-body':
        // The headers and a first chunk leave at once. The rest of the body
        // takes ten seconds, unless the client closes the connection.
        while (ob_get_level() > 0) {
            ob_end_flush();
        }

        header('Content-Type: text/plain');
        echo 'first chunk';
        flush();

        for ($i = 0; $i < 100; ++$i) {
            usleep(100_000);
            echo str_repeat('.', 1024);
            flush();

            if (connection_aborted() === 1) {
                exit;
            }
        }

        break;

    default:
        http_response_code(404);
        echo 'not found';
}
