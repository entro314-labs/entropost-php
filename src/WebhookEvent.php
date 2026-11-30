<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use Entropost\Internal\Fields;

/**
 * The body of a webhook delivery: an event (`$type`, such as `email.bounced`)
 * about one send.
 */
final class WebhookEvent
{
    public function __construct(
        public readonly string $type,
        public readonly DateTimeImmutable $createdAt,
        public readonly WebhookEventData $data,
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
            Fields::string($data, 'type'),
            Fields::time($data, 'created_at'),
            WebhookEventData::fromArray(Fields::object($data, 'data')),
        );
    }
}
