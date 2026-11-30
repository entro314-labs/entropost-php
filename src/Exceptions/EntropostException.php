<?php

declare(strict_types=1);

namespace Entropost\Exceptions;

use RuntimeException;

/**
 * An error answer from the API.
 *
 * `$status` is the HTTP status; `$errorCode` the API's code (`invalid_request`,
 * `invalid_json`, `unauthenticated`, `forbidden`, `not_found`, `conflict`,
 * `payload_too_large`, `rate_limited`, `internal_error`, or `unknown_error`
 * when the answer carried none; the server may add codes); `$retryAfter` the
 * seconds the server asked to wait, which every 429 carries.
 */
final class EntropostException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $status,
        public readonly string $errorCode,
        public readonly ?int $retryAfter = null,
    ) {
        parent::__construct($message, $status);
    }
}
