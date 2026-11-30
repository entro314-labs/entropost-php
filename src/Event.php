<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use Entropost\Internal\Fields;

/**
 * One change in a send's fate, such as `email.sent` or `email.bounced`.
 * `$recipient` and `$dsn` are set on the per-recipient events; `$detail` is the
 * mail server's reply, the error, or when a scheduled send goes.
 */
final class Event
{
    public function __construct(
        public readonly string $id,
        public readonly string $emailId,
        public readonly string $type,
        public readonly ?string $recipient,
        public readonly ?string $dsn,
        public readonly ?string $detail,
        public readonly DateTimeImmutable $occurredAt,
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
            emailId: Fields::string($data, 'email_id'),
            type: Fields::string($data, 'type'),
            recipient: Fields::optionalString($data, 'recipient'),
            dsn: Fields::optionalString($data, 'dsn'),
            detail: Fields::optionalString($data, 'detail'),
            occurredAt: Fields::time($data, 'occurred_at'),
        );
    }
}
