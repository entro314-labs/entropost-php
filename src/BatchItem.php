<?php

declare(strict_types=1);

namespace Entropost;

use Entropost\Internal\Fields;

/**
 * One email's outcome in a batch: its send, or the error the send route would
 * have answered for it (`$errorCode` such as `invalid_request`, and
 * `$errorMessage`). Exactly one of `$result` and `$errorCode` is set.
 */
final class BatchItem
{
    public function __construct(
        public readonly int $index,
        public readonly ?SendResult $result,
        public readonly ?string $errorCode,
        public readonly ?string $errorMessage,
    ) {
    }

    /** Whether the email was taken: sent, scheduled, or accepted with a warning. */
    public function ok(): bool
    {
        return $this->result !== null;
    }

    /**
     * @param array<mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        $index = Fields::int($data, 'index');
        $error = $data['error'] ?? null;
        if (is_array($error)) {
            return new self($index, null, Fields::string($error, 'code'), Fields::string($error, 'message'));
        }

        return new self($index, SendResult::fromArray($data), null, null);
    }
}
