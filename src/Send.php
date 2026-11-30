<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use Entropost\Internal\Fields;

/**
 * One send as the send log keeps it.
 *
 * `$status` is the send's own state: `scheduled`, `canceled`, `processing`,
 * `sent`, `failed` (with `$error`) or `uncertain`. `$lastEvent` is the type of
 * its latest event, or `''` before the first. `$events` (oldest first) and
 * `$deliveries` are filled by `emails->get()` only; a listed or cancelled send
 * has none.
 */
final class Send
{
    /**
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<string> $bcc
     * @param list<array{name: string, value: string}> $tags
     * @param list<Event> $events
     * @param list<Delivery> $deliveries
     */
    public function __construct(
        public readonly string $id,
        public readonly string $domainId,
        public readonly ?string $apiKeyId,
        public readonly string $keyName,
        public readonly string $from,
        public readonly array $to,
        public readonly array $cc,
        public readonly array $bcc,
        public readonly string $subject,
        public readonly string $status,
        public readonly ?string $error,
        public readonly DateTimeImmutable $createdAt,
        public readonly ?DateTimeImmutable $sentAt,
        public readonly ?DateTimeImmutable $scheduledAt,
        public readonly array $tags,
        public readonly string $lastEvent,
        public readonly array $events,
        public readonly array $deliveries,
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
            domainId: Fields::string($data, 'domain_id'),
            apiKeyId: Fields::optionalString($data, 'api_key_id'),
            keyName: Fields::string($data, 'key_name'),
            from: Fields::string($data, 'from'),
            to: Fields::strings($data, 'to'),
            cc: Fields::strings($data, 'cc'),
            bcc: Fields::strings($data, 'bcc'),
            subject: Fields::string($data, 'subject'),
            status: Fields::string($data, 'status'),
            error: Fields::optionalString($data, 'error'),
            createdAt: Fields::time($data, 'created_at'),
            sentAt: Fields::optionalTime($data, 'sent_at'),
            scheduledAt: Fields::optionalTime($data, 'scheduled_at'),
            tags: Fields::tags($data, 'tags'),
            lastEvent: Fields::optionalString($data, 'last_event') ?? '',
            events: array_map(Event::fromArray(...), Fields::list($data, 'events')),
            deliveries: array_map(Delivery::fromArray(...), Fields::list($data, 'deliveries')),
        );
    }
}
