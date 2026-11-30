<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use Entropost\Internal\Fields;

/**
 * The answer to a send: one email of `emails->send()` or of a batch.
 */
final class SendResult
{
    /**
     * @param string $status `sent` when the mail server took the message, `scheduled` with
     *                       `scheduled_at`. On an accepted-but-unconfirmed answer (HTTP 202) it is
     *                       `sent` (an earlier attempt with the same idempotency key already went
     *                       out), `processing`, `scheduled` or `uncertain`, and `$warning` says which.
     * @param ?string $warning Set on an HTTP 202 answer. Do not send again: the message may already
     *                         be on its way.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $status,
        public readonly string $subject,
        public readonly ?string $error,
        public readonly ?string $warning,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?DateTimeImmutable $sentAt,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        return new self(
            id: Fields::string($data, 'id'),
            status: Fields::string($data, 'status'),
            subject: Fields::string($data, 'subject'),
            error: Fields::optionalString($data, 'error'),
            warning: Fields::optionalString($data, 'warning'),
            createdAt: Fields::time($data, 'created_at'),
            sentAt: Fields::optionalTime($data, 'sent_at'),
        );
    }
}
