<?php

declare(strict_types=1);

namespace Entropost;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use Entropost\Exceptions\EntropostException;
use Entropost\Internal\Fields;
use Generator;
use InvalidArgumentException;
use Psr\Http\Client\ClientExceptionInterface;

/**
 * The `emails` resource: sending mail and reading the send log. Reach it as
 * `$client->emails`.
 *
 * Every method throws {@see EntropostException} on an error answer and lets the
 * PSR-18 client's {@see ClientExceptionInterface} through when the request
 * could not be made.
 *
 * @phpstan-type AddressInput string|array{email: string, name?: string}
 * @phpstan-type Attachment array{filename: string, content: string, content_type?: string}
 * @phpstan-type Tag array{name: string, value: string}
 * @phpstan-type SendParams array{
 *     from: AddressInput,
 *     to?: AddressInput|list<AddressInput>,
 *     cc?: AddressInput|list<AddressInput>,
 *     bcc?: AddressInput|list<AddressInput>,
 *     reply_to?: AddressInput,
 *     subject?: string,
 *     text?: string,
 *     html?: string,
 *     attachments?: list<Attachment>,
 *     tags?: list<Tag>,
 *     scheduled_at?: DateTimeInterface|string,
 * }
 * @phpstan-type ListFilters array{
 *     last_event?: string,
 *     key_id?: string,
 *     tag?: Tag,
 *     q?: string,
 *     limit?: int,
 *     cursor?: string,
 * }
 */
final class Emails
{
    private const SEND_FIELDS = ['from', 'to', 'cc', 'bcc', 'reply_to', 'subject', 'text', 'html', 'attachments', 'tags', 'scheduled_at'];

    private const LIST_FILTERS = ['last_event', 'key_id', 'tag', 'q', 'limit', 'cursor'];

    /** Reads `Ada <ada@example.org>` (the name may be quoted). */
    private const NAMED_ADDRESS = '/^(.*?)\s*<([^<>]+)>$/';

    /** @internal Made by {@see Client}. */
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * Sends one email, or schedules it with `scheduled_at`.
     *
     * Addresses are `'ada@example.org'`, `'Ada <ada@example.org>'` or
     * `['email' => ..., 'name' => ...]`; `to`, `cc` and `bcc` take one or a list.
     * An attachment's `content` is the file's raw bytes; it is base64-encoded
     * here. Returns on HTTP 200 and on HTTP 202; a 202 result carries `warning`
     * and must not be sent again.
     *
     * @param SendParams $params
     * @param ?string $idempotencyKey Makes a retry safe: the same key (on the same API key) never
     *                                sends twice. At most 200 characters.
     */
    public function send(array $params, ?string $idempotencyKey = null): SendResult
    {
        return SendResult::fromArray($this->client->request(
            'POST',
            '/v1/transactional/send',
            self::sendBody($params, 'params'),
            self::idempotencyHeader($idempotencyKey),
        ));
    }

    /**
     * Sends 1 to 100 emails in one request. Every email is checked before any is
     * sent (a bad one fails the whole call with a 400 naming its index), and the
     * batch must fit the key's budget; then each is answered on its own, so
     * check {@see BatchItem::ok()} for each.
     *
     * @param list<SendParams> $emails
     * @param ?string $idempotencyKey Email `i` is retried safely as `key:i`. At most 196 characters.
     *
     * @return list<BatchItem> In the order given.
     */
    public function batch(array $emails, ?string $idempotencyKey = null): array
    {
        if (!array_is_list($emails)) {
            throw new InvalidArgumentException('entropost: a batch is a list of emails');
        }
        $body = [];
        foreach ($emails as $index => $params) {
            $body[] = self::sendBody($params, "email {$index}");
        }
        $answer = $this->client->request('POST', '/v1/transactional/send/batch', $body, self::idempotencyHeader($idempotencyKey));

        return array_map(BatchItem::fromArray(...), Fields::list($answer, 'data'));
    }

    /** Reads one send with its events and deliveries. Needs a full-access key. */
    public function get(string $id): Send
    {
        return Send::fromArray($this->client->request('GET', '/v1/transactional/sends/' . rawurlencode($id)));
    }

    /**
     * Reads one page of the send log, newest first. Needs a full-access key.
     *
     * Filters: `last_event` (an event type, or `none`), `key_id`, `tag`
     * (`['name' => ..., 'value' => ...]`), `q` (subject, From or any recipient),
     * `limit` (1 to 100; the server's default is 50) and `cursor` (the
     * `nextCursor` of the page before).
     *
     * @param ListFilters $filters
     */
    public function list(array $filters = []): SendPage
    {
        $query = [];
        foreach ($filters as $name => $value) {
            if (!in_array($name, self::LIST_FILTERS, true)) {
                throw new InvalidArgumentException(sprintf('entropost: unknown list filter "%s"', $name));
            }
            $query[$name] = match ($name) {
                'tag' => self::tagFilter($value),
                'limit' => is_int($value) ? (string) $value : throw new InvalidArgumentException('entropost: limit must be an integer'),
                default => is_string($value) ? $value : throw new InvalidArgumentException(sprintf('entropost: %s must be a string', $name)),
            };
        }
        $search = http_build_query($query, '', '&', PHP_QUERY_RFC3986);

        return SendPage::fromArray($this->client->request('GET', '/v1/transactional/sends' . ($search === '' ? '' : '?' . $search)));
    }

    /**
     * Yields every send that matches `$filters`, following `nextCursor` page by
     * page.
     *
     * ```php
     * foreach ($entropost->emails->iterate(['last_event' => 'email.bounced']) as $send) {
     *     echo $send->id, ' ', implode(', ', $send->to), PHP_EOL;
     * }
     * ```
     *
     * @param ListFilters $filters
     *
     * @return Generator<int, Send, mixed, void>
     */
    public function iterate(array $filters = []): Generator
    {
        while (true) {
            $page = $this->list($filters);
            foreach ($page->sends as $send) {
                yield $send;
            }
            if ($page->nextCursor === null) {
                return;
            }
            $filters['cursor'] = $page->nextCursor;
        }
    }

    /**
     * Cancels a send that is still scheduled and returns it, now `canceled`.
     * Needs a full-access key. Throws {@see EntropostException} with status 409
     * once the send is no longer scheduled.
     */
    public function cancel(string $id): Send
    {
        return Send::fromArray($this->client->request('POST', '/v1/transactional/sends/' . rawurlencode($id) . '/cancel'));
    }

    /**
     * Builds the wire body of one send, leaving unset fields out: the server
     * refuses unknown fields, so a misspelled one is refused here first.
     *
     * @param mixed $params
     *
     * @return array<string, mixed>
     */
    private static function sendBody(mixed $params, string $what): array
    {
        if (!is_array($params)) {
            throw new InvalidArgumentException("entropost: {$what} must be an array");
        }
        foreach (array_keys($params) as $field) {
            if (!in_array($field, self::SEND_FIELDS, true)) {
                throw new InvalidArgumentException(sprintf('entropost: %s has an unknown field "%s"', $what, $field));
            }
        }
        if (!isset($params['from'])) {
            throw new InvalidArgumentException("entropost: {$what} needs a from address");
        }

        $body = ['from' => self::address($params['from'], 'from')];
        foreach (['to', 'cc', 'bcc'] as $field) {
            if (isset($params[$field])) {
                $body[$field] = self::addresses($params[$field], $field);
            }
        }
        if (isset($params['reply_to'])) {
            $body['reply_to'] = self::address($params['reply_to'], 'reply_to');
        }
        foreach (['subject', 'text', 'html'] as $field) {
            if (isset($params[$field])) {
                $body[$field] = is_string($params[$field])
                    ? $params[$field]
                    : throw new InvalidArgumentException("entropost: {$field} must be a string");
            }
        }
        if (isset($params['attachments'])) {
            $body['attachments'] = array_map(self::attachment(...), self::listOf($params['attachments'], 'attachments'));
        }
        if (isset($params['tags'])) {
            $body['tags'] = array_map(self::tag(...), self::listOf($params['tags'], 'tags'));
        }
        if (isset($params['scheduled_at'])) {
            $body['scheduled_at'] = self::time($params['scheduled_at']);
        }

        return $body;
    }

    /**
     * @return array{email: string, name?: string}
     */
    private static function address(mixed $input, string $field): array
    {
        if (is_string($input)) {
            $input = trim($input);
            if (preg_match(self::NAMED_ADDRESS, $input, $match) !== 1) {
                return ['email' => $input];
            }
            $name = trim($match[1]);
            if (strlen($name) >= 2 && str_starts_with($name, '"') && str_ends_with($name, '"')) {
                $name = substr($name, 1, -1);
            }
            $email = trim($match[2]);

            return $name === '' ? ['email' => $email] : ['email' => $email, 'name' => $name];
        }
        if (is_array($input) && is_string($input['email'] ?? null)) {
            $name = $input['name'] ?? null;
            if ($name !== null && !is_string($name)) {
                throw new InvalidArgumentException("entropost: {$field} name must be a string");
            }

            return $name === null || $name === ''
                ? ['email' => $input['email']]
                : ['email' => $input['email'], 'name' => $name];
        }

        throw new InvalidArgumentException("entropost: {$field} must be an address string or ['email' => ..., 'name' => ...]");
    }

    /**
     * @return list<array{email: string, name?: string}>
     */
    private static function addresses(mixed $input, string $field): array
    {
        if (is_string($input) || (is_array($input) && array_key_exists('email', $input))) {
            return [self::address($input, $field)];
        }

        return array_map(fn (mixed $one): array => self::address($one, $field), self::listOf($input, $field));
    }

    /**
     * @return array{filename: string, content_base64: string, content_type?: string}
     */
    private static function attachment(mixed $input): array
    {
        if (!is_array($input) || !is_string($input['filename'] ?? null) || !is_string($input['content'] ?? null)) {
            throw new InvalidArgumentException("entropost: an attachment is ['filename' => string, 'content' => string, 'content_type' => ?string]");
        }
        $wire = ['filename' => $input['filename'], 'content_base64' => base64_encode($input['content'])];
        $contentType = $input['content_type'] ?? null;
        if (is_string($contentType) && $contentType !== '') {
            $wire['content_type'] = $contentType;
        }

        return $wire;
    }

    /**
     * @return array{name: string, value: string}
     */
    private static function tag(mixed $input): array
    {
        if (!is_array($input) || !is_string($input['name'] ?? null) || !is_string($input['value'] ?? null)) {
            throw new InvalidArgumentException("entropost: a tag is ['name' => string, 'value' => string]");
        }

        return ['name' => $input['name'], 'value' => $input['value']];
    }

    /** The `tag` filter, `name:value` on the wire. */
    private static function tagFilter(mixed $input): string
    {
        $tag = self::tag($input);

        return $tag['name'] . ':' . $tag['value'];
    }

    /** RFC 3339 in UTC for a DateTimeInterface; a string is passed as given. */
    private static function time(mixed $input): string
    {
        if ($input instanceof DateTimeInterface) {
            return DateTimeImmutable::createFromInterface($input)
                ->setTimezone(new DateTimeZone('UTC'))
                ->format('Y-m-d\TH:i:s\Z');
        }
        if (is_string($input)) {
            return $input;
        }

        throw new InvalidArgumentException('entropost: scheduled_at must be a DateTimeInterface or an RFC 3339 string');
    }

    /**
     * @return list<mixed>
     */
    private static function listOf(mixed $input, string $field): array
    {
        if (!is_array($input) || !array_is_list($input)) {
            throw new InvalidArgumentException("entropost: {$field} must be a list");
        }

        return $input;
    }

    /**
     * @return array<string, string>
     */
    private static function idempotencyHeader(?string $idempotencyKey): array
    {
        return $idempotencyKey === null ? [] : ['Idempotency-Key' => $idempotencyKey];
    }
}
