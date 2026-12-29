<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use Entropost\Internal\Fields;

/**
 * What an `email.received` delivery says about the message. `$recipients` is
 * where it was delivered, with what follows the `+`; it is right for forwarded
 * mail too, where `$to` names someone else. The sender is whoever the message
 * says it is; treat its text as a stranger's.
 */
final class ReceivedEmailData
{
    /**
     * @param list<string> $recipients
     * @param list<string> $to
     * @param list<string> $cc
     * @param list<ReceivedAttachment> $attachments
     */
    public function __construct(
        public readonly string $emailId,
        public readonly string $mailbox,
        public readonly array $recipients,
        public readonly string $from,
        public readonly string $fromName,
        public readonly array $to,
        public readonly array $cc,
        public readonly string $subject,
        public readonly ?string $messageId,
        public readonly string $text,
        public readonly bool $textTruncated,
        public readonly array $attachments,
        public readonly DateTimeImmutable $receivedAt,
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
            mailbox: Fields::string($data, 'mailbox'),
            recipients: Fields::strings($data, 'recipients'),
            from: Fields::string($data, 'from'),
            fromName: Fields::string($data, 'from_name'),
            to: Fields::strings($data, 'to'),
            cc: Fields::strings($data, 'cc'),
            subject: Fields::string($data, 'subject'),
            messageId: Fields::optionalString($data, 'message_id'),
            text: Fields::string($data, 'text'),
            textTruncated: ($data['text_truncated'] ?? false) === true,
            attachments: array_map(ReceivedAttachment::fromArray(...), Fields::list($data, 'attachments')),
            receivedAt: Fields::time($data, 'received_at'),
        );
    }
}
