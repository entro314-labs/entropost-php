<?php

declare(strict_types=1);

namespace Entropost\Laravel;

use Entropost\Client;
use Entropost\Exceptions\EntropostException;
use Psr\Http\Client\ClientExceptionInterface;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Message;
use Symfony\Component\Mime\MessageConverter;

/**
 * A Symfony Mailer transport that sends through the Entropost API: Laravel's
 * `entropost` mailer, or any Symfony Mailer.
 *
 * From (exactly one), To, Cc, Bcc, Reply-To (at most one), the subject, the
 * text and HTML bodies and attachments are mapped to the send. Two headers are
 * read rather than sent: `X-Entropost-Idempotency-Key` becomes the request's
 * `Idempotency-Key`, and `X-Entropost-Tags` (`name:value, name:value`) the
 * send's tags. The API takes no other headers, so any other custom header is
 * not carried. Inline (embedded) attachments are refused: the API has no
 * Content-ID for them.
 *
 * After a send the message's id is the Entropost send id. An HTTP 202 answer
 * (accepted, not confirmed) is not an error; its warning is appended to the
 * sent message's debug log.
 */
final class EntropostTransport extends AbstractTransport
{
    public const IDEMPOTENCY_HEADER = 'X-Entropost-Idempotency-Key';

    public const TAGS_HEADER = 'X-Entropost-Tags';

    public function __construct(private readonly Client $client)
    {
        parent::__construct();
    }

    public function __toString(): string
    {
        return 'entropost';
    }

    protected function doSend(SentMessage $message): void
    {
        $original = $message->getOriginalMessage();
        if (!$original instanceof Message) {
            throw new TransportException('Entropost sends structured messages, not raw MIME.');
        }
        $email = MessageConverter::toEmail($original);

        $from = $email->getFrom();
        if (count($from) !== 1) {
            throw new TransportException('Entropost sends from exactly one From address.');
        }
        $params = ['from' => self::address($from[0])];
        foreach (['to' => $email->getTo(), 'cc' => $email->getCc(), 'bcc' => $email->getBcc()] as $field => $addresses) {
            if ($addresses !== []) {
                $params[$field] = array_map(self::address(...), array_values($addresses));
            }
        }
        $replyTo = $email->getReplyTo();
        if (count($replyTo) > 1) {
            throw new TransportException('Entropost takes at most one Reply-To address.');
        }
        if ($replyTo !== []) {
            $params['reply_to'] = self::address($replyTo[0]);
        }
        if ($email->getSubject() !== null) {
            $params['subject'] = $email->getSubject();
        }
        $text = self::body($email->getTextBody());
        if ($text !== null) {
            $params['text'] = $text;
        }
        $html = self::body($email->getHtmlBody());
        if ($html !== null) {
            $params['html'] = $html;
        }
        $attachments = [];
        foreach ($email->getAttachments() as $part) {
            if ($part->getDisposition() === 'inline') {
                throw new TransportException(sprintf('Entropost does not take inline attachments ("%s"); attach the file instead.', $part->getFilename() ?? ''));
            }
            $attachments[] = [
                'filename' => $part->getFilename() ?? '',
                'content' => $part->getBody(),
                'content_type' => $part->getContentType(),
            ];
        }
        if ($attachments !== []) {
            $params['attachments'] = $attachments;
        }

        $headers = $email->getHeaders();
        $tags = $headers->get(self::TAGS_HEADER)?->getBodyAsString();
        if ($tags !== null) {
            $params['tags'] = self::tags($tags);
        }
        $idempotencyKey = $headers->get(self::IDEMPOTENCY_HEADER)?->getBodyAsString();

        try {
            $result = $this->client->emails->send($params, $idempotencyKey);
        } catch (EntropostException | ClientExceptionInterface $e) {
            throw new TransportException('Entropost: ' . $e->getMessage(), 0, $e);
        }
        $message->setMessageId($result->id);
        if ($result->warning !== null) {
            $message->appendDebug(sprintf("Entropost accepted send %s as %s: %s\n", $result->id, $result->status, $result->warning));
        }
    }

    /**
     * @return array{email: string, name?: string}
     */
    private static function address(Address $address): array
    {
        return $address->getName() === ''
            ? ['email' => $address->getAddress()]
            : ['email' => $address->getAddress(), 'name' => $address->getName()];
    }

    /**
     * @param resource|string|null $body
     */
    private static function body(mixed $body): ?string
    {
        if ($body === null || is_string($body)) {
            return $body;
        }
        $contents = stream_get_contents($body, -1, 0);
        if ($contents === false) {
            throw new TransportException('Entropost: could not read the message body.');
        }

        return $contents;
    }

    /**
     * Reads `X-Entropost-Tags`: comma-separated `name:value` pairs.
     *
     * @return list<array{name: string, value: string}>
     */
    private static function tags(string $header): array
    {
        $tags = [];
        foreach (explode(',', $header) as $pair) {
            $parts = explode(':', trim($pair), 2);
            if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
                throw new TransportException(sprintf('Entropost: %s is "name:value, name:value", not "%s".', self::TAGS_HEADER, $header));
            }
            $tags[] = ['name' => trim($parts[0]), 'value' => trim($parts[1])];
        }

        return $tags;
    }
}
