<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use Entropost\Internal\Fields;

/**
 * The body of a webhook delivery: an event (`$type`, such as `email.bounced`)
 * about one send, or `email.received`, about mail that reached a hosted
 * mailbox, whose `$data` is a `ReceivedEmailData`.
 */
final class WebhookEvent
{
    public function __construct(
        public readonly string $type,
        public readonly DateTimeImmutable $createdAt,
        public readonly WebhookEventData|ReceivedEmailData $data,
    ) {
    }

    /**
     * @param array<mixed> $data
     *
     * @internal
     */
    public static function fromArray(array $data): self
    {
        $type = Fields::string($data, 'type');
        $subject = Fields::object($data, 'data');

        return new self(
            $type,
            Fields::time($data, 'created_at'),
            $type === 'email.received'
                ? ReceivedEmailData::fromArray($subject)
                : WebhookEventData::fromArray($subject),
        );
    }
}
