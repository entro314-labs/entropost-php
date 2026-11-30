<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use Entropost\Internal\Fields;

/**
 * What the mail server's log last reported for one recipient: `$status` is
 * `delivered`, `deferred` or `bounced`.
 */
final class Delivery
{
    public function __construct(
        public readonly string $recipient,
        public readonly string $status,
        public readonly string $dsn,
        public readonly string $reason,
        public readonly DateTimeImmutable $reportedAt,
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
            recipient: Fields::string($data, 'recipient'),
            status: Fields::string($data, 'status'),
            dsn: Fields::string($data, 'dsn'),
            reason: Fields::string($data, 'reason'),
            reportedAt: Fields::time($data, 'reported_at'),
        );
    }
}
