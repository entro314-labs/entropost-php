<?php

declare(strict_types=1);

namespace Entropost\Tests;

use DateTimeImmutable;
use DateTimeZone;
use Entropost\Client;
use Entropost\Entropost;
use Entropost\Exceptions\EntropostException;
use Entropost\Send;
use Entropost\Tests\Support\MockHttpClient;
use GuzzleHttp\Psr7\Response;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EmailsTest extends TestCase
{
    private const SENT = [
        'id' => '0196a1b2-0000-7000-8000-000000000001',
        'status' => 'sent',
        'subject' => 'Your receipt',
        'created_at' => '2026-11-25T08:41:10.123456789Z',
        'sent_at' => '2026-11-25T08:41:11Z',
    ];

    private const SEND = [
        'id' => '0196a1b2-0000-7000-8000-000000000001',
        'domain_id' => '0196a1b2-0000-7000-8000-0000000000d0',
        'api_key_id' => '0196a1b2-0000-7000-8000-0000000000k0',
        'key_name' => 'Billing',
        'from' => 'receipts@example.com',
        'to' => ['ada@example.org'],
        'cc' => [],
        'bcc' => [],
        'subject' => 'Your receipt',
        'status' => 'sent',
        'created_at' => '2026-11-25T08:41:10Z',
        'sent_at' => '2026-11-25T08:41:11Z',
        'tags' => [['name' => 'category', 'value' => 'receipt']],
        'last_event' => 'email.delivered',
    ];

    private MockHttpClient $http;

    private Client $client;

    protected function setUp(): void
    {
        $this->http = new MockHttpClient();
        $this->client = Entropost::client('eptx_test', 'https://api.test/', $this->http);
    }

    private function answer(MockHttpClient $http): Client
    {
        $this->http = $http;

        return Entropost::client('eptx_test', 'https://api.test/', $http);
    }

    public function testSendMapsEveryFieldToTheContract(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(200, self::SENT)));

        $result = $client->emails->send([
            'from' => 'Example Receipts <receipts@example.com>',
            'to' => ['"Lovelace, Ada" <ada@example.org>', ['email' => 'bob@example.org']],
            'cc' => 'carol@example.org',
            'bcc' => ['email' => 'audit@example.com', 'name' => ''],
            'reply_to' => ['email' => 'help@example.com', 'name' => 'Help'],
            'subject' => 'Your receipt',
            'text' => 'Thank you for your order.',
            'html' => '<p>Thank you for your order.</p>',
            'attachments' => [
                ['filename' => 'receipt.pdf', 'content' => "%PDF-1.7\x00\xff", 'content_type' => 'application/pdf'],
                ['filename' => 'notes.txt', 'content' => 'hi'],
            ],
            'tags' => [['name' => 'category', 'value' => 'receipt']],
            'scheduled_at' => new DateTimeImmutable('2026-11-26 11:00:00', new DateTimeZone('Europe/Athens')),
        ], 'order-1042');

        $request = $this->http->last();
        self::assertSame('POST', $request->getMethod());
        self::assertSame('https://api.test/v1/transactional/send', (string) $request->getUri());
        self::assertSame('Bearer eptx_test', $request->getHeaderLine('Authorization'));
        self::assertSame('application/json', $request->getHeaderLine('Content-Type'));
        self::assertSame('application/json', $request->getHeaderLine('Accept'));
        self::assertSame('order-1042', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame([
            'from' => ['email' => 'receipts@example.com', 'name' => 'Example Receipts'],
            'to' => [['email' => 'ada@example.org', 'name' => 'Lovelace, Ada'], ['email' => 'bob@example.org']],
            'cc' => [['email' => 'carol@example.org']],
            'bcc' => [['email' => 'audit@example.com']],
            'reply_to' => ['email' => 'help@example.com', 'name' => 'Help'],
            'subject' => 'Your receipt',
            'text' => 'Thank you for your order.',
            'html' => '<p>Thank you for your order.</p>',
            'attachments' => [
                ['filename' => 'receipt.pdf', 'content_base64' => base64_encode("%PDF-1.7\x00\xff"), 'content_type' => 'application/pdf'],
                ['filename' => 'notes.txt', 'content_base64' => 'aGk='],
            ],
            'tags' => [['name' => 'category', 'value' => 'receipt']],
            'scheduled_at' => '2026-11-26T09:00:00Z',
        ], $this->http->lastBody());

        self::assertSame(self::SENT['id'], $result->id);
        self::assertSame('sent', $result->status);
        self::assertNull($result->warning);
        self::assertNull($result->error);
        self::assertSame('2026-11-25T08:41:10.123456+00:00', $result->createdAt->format('Y-m-d\TH:i:s.uP'));
        self::assertSame('2026-11-25T08:41:11+00:00', $result->sentAt?->format(DATE_ATOM));
    }

    public function testSendLeavesUnsetFieldsOutAndTakesAStringSchedule(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(200, ['status' => 'scheduled', 'sent_at' => null] + self::SENT)));

        $result = $client->emails->send([
            'from' => 'receipts@example.com',
            'to' => 'ada@example.org',
            'text' => 'Hi',
            'scheduled_at' => '2026-11-26T09:00:00+02:00',
        ]);

        self::assertSame([
            'from' => ['email' => 'receipts@example.com'],
            'to' => [['email' => 'ada@example.org']],
            'text' => 'Hi',
            'scheduled_at' => '2026-11-26T09:00:00+02:00',
        ], $this->http->lastBody());
        self::assertFalse($this->http->last()->hasHeader('Idempotency-Key'));
        self::assertSame('scheduled', $result->status);
        self::assertNull($result->sentAt);
    }

    public function testSendReturnsAnAcceptedAnswerWithItsWarning(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(202, [
            'status' => 'uncertain',
            'warning' => 'the mail server took the message and the connection dropped; it may be delivered',
            'sent_at' => null,
        ] + self::SENT)));

        $result = $client->emails->send(['from' => 'receipts@example.com', 'to' => 'ada@example.org', 'text' => 'Hi'], 'order-1042');

        self::assertSame('uncertain', $result->status);
        self::assertSame('the mail server took the message and the connection dropped; it may be delivered', $result->warning);
    }

    public function testSendRefusesAnUnknownFieldBeforeAnyRequest(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown field "replyTo"');

        try {
            $this->client->emails->send(['from' => 'a@example.com', 'to' => 'b@example.org', 'text' => 'x', 'replyTo' => 'c@example.com']);
        } finally {
            self::assertSame([], $this->http->requests);
        }
    }

    public function testBatchAnswersEachEmailOnItsOwn(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(200, ['data' => [
            ['index' => 0] + self::SENT,
            ['index' => 1, 'error' => ['code' => 'invalid_request', 'message' => 'the mail server refused the recipient']],
            ['index' => 2, 'status' => 'processing', 'warning' => 'still in progress', 'sent_at' => null] + self::SENT,
        ]])));

        $items = $client->emails->batch([
            ['from' => 'receipts@example.com', 'to' => 'ada@example.org', 'subject' => 'One', 'text' => '1'],
            ['from' => 'receipts@example.com', 'to' => 'nobody@example.invalid', 'subject' => 'Two', 'text' => '2'],
            ['from' => 'receipts@example.com', 'to' => 'bob@example.org', 'subject' => 'Three', 'text' => '3', 'tags' => [['name' => 'n', 'value' => '3']]],
        ], 'import-77');

        $request = $this->http->last();
        self::assertSame('https://api.test/v1/transactional/send/batch', (string) $request->getUri());
        self::assertSame('import-77', $request->getHeaderLine('Idempotency-Key'));
        $body = $this->http->lastBody();
        self::assertIsArray($body);
        self::assertTrue(array_is_list($body));
        self::assertCount(3, $body);
        self::assertSame(['from' => ['email' => 'receipts@example.com'], 'to' => [['email' => 'nobody@example.invalid']], 'subject' => 'Two', 'text' => '2'], $body[1]);

        self::assertCount(3, $items);
        self::assertTrue($items[0]->ok());
        self::assertSame(0, $items[0]->index);
        self::assertSame(self::SENT['id'], $items[0]->result?->id);
        self::assertFalse($items[1]->ok());
        self::assertSame(1, $items[1]->index);
        self::assertNull($items[1]->result);
        self::assertSame('invalid_request', $items[1]->errorCode);
        self::assertSame('the mail server refused the recipient', $items[1]->errorMessage);
        self::assertTrue($items[2]->ok());
        self::assertSame('processing', $items[2]->result?->status);
        self::assertSame('still in progress', $items[2]->result->warning);
    }

    public function testBatchNamesTheBadEmail(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('email 1 needs a from address');

        // @phpstan-ignore argument.type (the missing from is the point)
        $this->client->emails->batch([['from' => 'a@example.com', 'to' => 'b@example.org', 'text' => 'x'], ['to' => 'b@example.org', 'text' => 'x']]);
    }

    public function testGetReadsTheSendWithItsTimeline(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(200, self::SEND + [
            'events' => [
                ['id' => 'e1', 'email_id' => self::SEND['id'], 'type' => 'email.sent', 'occurred_at' => '2026-11-25T08:41:11Z'],
                ['id' => 'e2', 'email_id' => self::SEND['id'], 'type' => 'email.delivered', 'recipient' => 'ada@example.org', 'dsn' => '2.0.0', 'detail' => '250 2.0.0 OK', 'occurred_at' => '2026-11-25T08:41:13Z'],
            ],
            'deliveries' => [
                ['recipient' => 'ada@example.org', 'status' => 'delivered', 'dsn' => '2.0.0', 'reason' => '250 2.0.0 OK', 'reported_at' => '2026-11-25T08:41:13Z'],
            ],
        ])));

        $send = $client->emails->get('0196a1b2/x');

        self::assertSame('GET', $this->http->last()->getMethod());
        self::assertSame('https://api.test/v1/transactional/sends/0196a1b2%2Fx', (string) $this->http->last()->getUri());
        self::assertSame('', $this->http->last()->getHeaderLine('Content-Type'));
        self::assertSame(self::SEND['id'], $send->id);
        self::assertSame('Billing', $send->keyName);
        self::assertSame(['ada@example.org'], $send->to);
        self::assertSame([['name' => 'category', 'value' => 'receipt']], $send->tags);
        self::assertSame('email.delivered', $send->lastEvent);
        self::assertNull($send->scheduledAt);
        self::assertCount(2, $send->events);
        self::assertSame('email.sent', $send->events[0]->type);
        self::assertNull($send->events[0]->recipient);
        self::assertSame('ada@example.org', $send->events[1]->recipient);
        self::assertSame('2.0.0', $send->events[1]->dsn);
        self::assertCount(1, $send->deliveries);
        self::assertSame('delivered', $send->deliveries[0]->status);
        self::assertSame('250 2.0.0 OK', $send->deliveries[0]->reason);
    }

    public function testListSendsTheFiltersAndReadsTheCursor(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(200, ['sends' => [self::SEND], 'next_cursor' => 'c2'])));

        $page = $client->emails->list([
            'last_event' => 'email.bounced',
            'key_id' => 'k1',
            'tag' => ['name' => 'category', 'value' => 'receipt'],
            'q' => 'ada lovelace',
            'limit' => 50,
            'cursor' => 'c1',
        ]);

        self::assertSame(
            'https://api.test/v1/transactional/sends?last_event=email.bounced&key_id=k1&tag=category%3Areceipt&q=ada%20lovelace&limit=50&cursor=c1',
            (string) $this->http->last()->getUri(),
        );
        self::assertCount(1, $page->sends);
        self::assertSame([], $page->sends[0]->events);
        self::assertSame('c2', $page->nextCursor);
    }

    public function testListWithoutFiltersHasNoQuery(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(200, ['sends' => []])));

        $page = $client->emails->list();

        self::assertSame('https://api.test/v1/transactional/sends', (string) $this->http->last()->getUri());
        self::assertSame([], $page->sends);
        self::assertNull($page->nextCursor);
    }

    public function testListRefusesAnUnknownFilter(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('unknown list filter "status"');

        $this->client->emails->list(['status' => 'sent']);
    }

    public function testIterateFollowsTheCursorPageByPage(): void
    {
        $client = $this->answer(new MockHttpClient(
            MockHttpClient::json(200, ['sends' => [['id' => 's1'] + self::SEND, ['id' => 's2'] + self::SEND], 'next_cursor' => 'c2']),
            MockHttpClient::json(200, ['sends' => [['id' => 's3'] + self::SEND], 'next_cursor' => '']),
        ));

        $sends = iterator_to_array($client->emails->iterate(['last_event' => 'email.bounced', 'limit' => 2]));

        self::assertSame(['s1', 's2', 's3'], array_map(static fn (Send $send): string => $send->id, $sends));
        self::assertCount(2, $this->http->requests);
        self::assertSame('last_event=email.bounced&limit=2', $this->http->requests[0]->getUri()->getQuery());
        self::assertSame('last_event=email.bounced&limit=2&cursor=c2', $this->http->requests[1]->getUri()->getQuery());
    }

    public function testCancelReturnsTheCanceledSend(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(200, [
            'status' => 'canceled',
            'sent_at' => null,
            'scheduled_at' => '2026-11-26T09:00:00Z',
            'last_event' => 'email.canceled',
        ] + self::SEND)));

        $send = $client->emails->cancel(self::SEND['id']);

        self::assertSame('POST', $this->http->last()->getMethod());
        self::assertSame('https://api.test/v1/transactional/sends/' . self::SEND['id'] . '/cancel', (string) $this->http->last()->getUri());
        self::assertSame('', (string) $this->http->last()->getBody());
        self::assertSame('canceled', $send->status);
        self::assertSame('email.canceled', $send->lastEvent);
        self::assertSame('2026-11-26T09:00:00+00:00', $send->scheduledAt?->format(DATE_ATOM));
    }

    public function testCancelOnceNoLongerScheduledIsAConflict(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(409, ['error' => [
            'code' => 'conflict',
            'message' => 'only a send that is still scheduled can be canceled',
        ]])));

        try {
            $client->emails->cancel(self::SEND['id']);
            self::fail('cancel returned');
        } catch (EntropostException $e) {
            self::assertSame(409, $e->status);
            self::assertSame('conflict', $e->errorCode);
            self::assertSame('only a send that is still scheduled can be canceled', $e->getMessage());
            self::assertNull($e->retryAfter);
        }
    }

    public function testRateLimitCarriesRetryAfter(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(429, ['error' => [
            'code' => 'rate_limited',
            'message' => 'rate limit exceeded for this API key',
        ]], ['Retry-After' => '17'])));

        try {
            $client->emails->send(['from' => 'a@example.com', 'to' => 'b@example.org', 'text' => 'x']);
            self::fail('send returned');
        } catch (EntropostException $e) {
            self::assertSame(429, $e->status);
            self::assertSame('rate_limited', $e->errorCode);
            self::assertSame(17, $e->retryAfter);
        }
    }

    public function testRetryAfterAsAnHttpDate(): void
    {
        $at = gmdate('D, d M Y H:i:s \G\M\T', time() + 120);
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(429, ['error' => ['code' => 'rate_limited', 'message' => 'x']], ['Retry-After' => $at])));

        try {
            $client->emails->send(['from' => 'a@example.com', 'to' => 'b@example.org', 'text' => 'x']);
            self::fail('send returned');
        } catch (EntropostException $e) {
            self::assertNotNull($e->retryAfter);
            self::assertGreaterThanOrEqual(118, $e->retryAfter);
            self::assertLessThanOrEqual(120, $e->retryAfter);
        }
    }

    public function testAnErrorAnswerThatIsNotJsonKeepsItsText(): void
    {
        $client = $this->answer(new MockHttpClient(new Response(502, [], "Bad Gateway\n")));

        try {
            $client->emails->get('x');
            self::fail('get returned');
        } catch (EntropostException $e) {
            self::assertSame(502, $e->status);
            self::assertSame('unknown_error', $e->errorCode);
            self::assertSame('Bad Gateway', $e->getMessage());
        }
    }

    public function testASendingOnlyKeyIsForbiddenFromReading(): void
    {
        $client = $this->answer(new MockHttpClient(MockHttpClient::json(403, ['error' => ['code' => 'forbidden', 'message' => 'this API key can only send']])));

        $this->expectException(EntropostException::class);
        $this->expectExceptionCode(403);

        $client->emails->list();
    }

    public function testAnApiKeyIsRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Entropost::client(' ', null, $this->http);
    }

    public function testTheDefaultBaseUrl(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(200, ['sends' => []]));

        Entropost::client('eptx_test', null, $http)->emails->list();

        self::assertSame('https://api.entropost.com/v1/transactional/sends', (string) $http->last()->getUri());
    }
}
