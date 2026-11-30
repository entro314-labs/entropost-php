<?php

declare(strict_types=1);

namespace Entropost\Tests\Laravel;

use Entropost\Entropost;
use Entropost\Exceptions\EntropostException;
use Entropost\Laravel\EntropostTransport;
use Entropost\Tests\Support\MockHttpClient;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

final class EntropostTransportTest extends TestCase
{
    private const SENT = [
        'id' => '0196a1b2-0000-7000-8000-000000000001',
        'status' => 'sent',
        'subject' => 'Your receipt',
        'created_at' => '2026-11-25T08:41:10Z',
        'sent_at' => '2026-11-25T08:41:11Z',
    ];

    private static function transport(MockHttpClient $http): EntropostTransport
    {
        return new EntropostTransport(Entropost::client('eptx_test', 'https://api.test', $http));
    }

    public function testAnEmailIsMappedToTheSend(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(200, self::SENT));
        $email = (new Email())
            ->from(new Address('receipts@example.com', 'Example Receipts'))
            ->to(new Address('ada@example.org', 'Ada Lovelace'), 'bob@example.org')
            ->cc('carol@example.org')
            ->bcc('audit@example.com')
            ->replyTo('help@example.com')
            ->subject('Your receipt')
            ->text('Thank you for your order.')
            ->html('<p>Thank you for your order.</p>')
            ->attach("%PDF-1.7\x00\xff", 'receipt.pdf', 'application/pdf');
        $email->getHeaders()
            ->addTextHeader(EntropostTransport::IDEMPOTENCY_HEADER, 'order-1042')
            ->addTextHeader(EntropostTransport::TAGS_HEADER, 'category:receipt, plan:pro');

        $sent = self::transport($http)->send($email);

        $request = $http->last();
        self::assertSame('https://api.test/v1/transactional/send', (string) $request->getUri());
        self::assertSame('order-1042', $request->getHeaderLine('Idempotency-Key'));
        self::assertSame([
            'from' => ['email' => 'receipts@example.com', 'name' => 'Example Receipts'],
            'to' => [['email' => 'ada@example.org', 'name' => 'Ada Lovelace'], ['email' => 'bob@example.org']],
            'cc' => [['email' => 'carol@example.org']],
            'bcc' => [['email' => 'audit@example.com']],
            'reply_to' => ['email' => 'help@example.com'],
            'subject' => 'Your receipt',
            'text' => 'Thank you for your order.',
            'html' => '<p>Thank you for your order.</p>',
            'attachments' => [
                ['filename' => 'receipt.pdf', 'content_base64' => base64_encode("%PDF-1.7\x00\xff"), 'content_type' => 'application/pdf'],
            ],
            'tags' => [['name' => 'category', 'value' => 'receipt'], ['name' => 'plan', 'value' => 'pro']],
        ], $http->lastBody());
        self::assertNotNull($sent);
        self::assertSame(self::SENT['id'], $sent->getMessageId());
        self::assertSame('entropost', (string) self::transport($http));
    }

    public function testAMinimalEmailSendsOnlyWhatItHas(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(200, self::SENT));
        $email = (new Email())->from('receipts@example.com')->to('ada@example.org')->text('Hi');

        self::transport($http)->send($email);

        self::assertSame([
            'from' => ['email' => 'receipts@example.com'],
            'to' => [['email' => 'ada@example.org']],
            'text' => 'Hi',
        ], $http->lastBody());
        self::assertFalse($http->last()->hasHeader('Idempotency-Key'));
    }

    public function testAnAcceptedAnswerIsNotAnErrorAndItsWarningIsLogged(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(202, ['status' => 'processing', 'warning' => 'still in progress', 'sent_at' => null] + self::SENT));
        $email = (new Email())->from('receipts@example.com')->to('ada@example.org')->text('Hi');

        $sent = self::transport($http)->send($email);

        self::assertNotNull($sent);
        self::assertSame(self::SENT['id'], $sent->getMessageId());
        self::assertStringContainsString('still in progress', $sent->getDebug());
    }

    public function testAnApiErrorBecomesATransportException(): void
    {
        $http = new MockHttpClient(MockHttpClient::json(429, ['error' => ['code' => 'rate_limited', 'message' => 'rate limit exceeded for this API key']], ['Retry-After' => '30']));
        $email = (new Email())->from('receipts@example.com')->to('ada@example.org')->text('Hi');

        try {
            self::transport($http)->send($email);
            self::fail('send returned');
        } catch (TransportException $e) {
            self::assertSame('Entropost: rate limit exceeded for this API key', $e->getMessage());
            $previous = $e->getPrevious();
            self::assertInstanceOf(EntropostException::class, $previous);
            self::assertSame(30, $previous->retryAfter);
        }
    }

    public function testAnInlineAttachmentIsRefused(): void
    {
        $http = new MockHttpClient();
        $email = (new Email())->from('receipts@example.com')->to('ada@example.org')->html('<img src="cid:logo">')->embed('PNG', 'logo', 'image/png');

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('inline attachments');

        try {
            self::transport($http)->send($email);
        } finally {
            self::assertSame([], $http->requests);
        }
    }

    public function testAMalformedTagsHeaderIsRefused(): void
    {
        $email = (new Email())->from('receipts@example.com')->to('ada@example.org')->text('Hi');
        $email->getHeaders()->addTextHeader(EntropostTransport::TAGS_HEADER, 'receipt');

        $this->expectException(TransportException::class);
        $this->expectExceptionMessage('name:value');

        self::transport(new MockHttpClient())->send($email);
    }
}
