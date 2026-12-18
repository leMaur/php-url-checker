<?php

declare(strict_types=1);

namespace Lemaur\UrlChecker\DataTransferObject;

use Lemaur\UrlChecker\Enums\FailureKind;

final class CheckData
{
    public function __construct(
        public int $statusCode,
        public string $reasonPhrase,
        /**
         * @var string[][]
         */
        public array $headers = [],
        /**
         * Set when the check ended without an HTTP response, or with a redirect
         * to a target that is not a valid URL (the status code is then 500).
         * Null when the check ended with the answer of a server, whatever its
         * status code.
         */
        public ?FailureKind $failureKind = null,
    ) {
    }
}
