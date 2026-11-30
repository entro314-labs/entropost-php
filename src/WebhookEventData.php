<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use Entropost\Internal\Fields;

/**
 * What a webhook delivery says about the send. `$recipient` and `$dsn` are set
 * on per-recipient events; `$detail` is the mail server's reply, or the error a
 * failed or uncertain send met; `$scheduledAt` is set for a scheduled send.
 */
final class WebhookEventData
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     * @param list<array{name: string, value: string}> $tags
     */
    public function __construct(
        public readonly string $emailId,
        public readonly string $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $bcc,
        public readonly string $subject,
        public readonly string $keyName,
        public readonly array $tags,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?DateTimeImmutable $scheduledAt,
        public readonly ?string $recipient,
        public readonly ?string $dsn,
        public readonly ?string $detail,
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
            emailId: Fields::string($data, 'email_id'),
            from: Fields::string($data, 'from'),
            to: Fields::strings($data, 'to'),
            cc: Fields::strings($data, 'cc'),
            bcc: Fields::strings($data, 'bcc'),
            subject: Fields::string($data, 'subject'),
            keyName: Fields::string($data, 'key_name'),
            tags: Fields::tags($data, 'tags'),
            createdAt: Fields::time($data, 'created_at'),
            scheduledAt: Fields::optionalTime($data, 'scheduled_at'),
            recipient: Fields::optionalString($data, 'recipient'),
            dsn: Fields::optionalString($data, 'dsn'),
            detail: Fields::optionalString($data, 'detail'),
        );
    }
}
