<?php

declare(strict_types=1);

namespace Entropost\Tests;

use Entropost\Exceptions\WebhookVerificationException;
use Entropost\Webhook;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class WebhookTest extends TestCase
{
    private const SECRET = 'whsec_MfKQ9r8GKYqrTwjUPD8ILPZIo2LaLaSw';

    private const ID = 'msg_0196a1b2-0000-7000-8000-0000000000e1';

    private const PAYLOAD = '{"type":"email.bounced","created_at":"2026-11-25T08:41:12Z","data":{'
        . '"email_id":"0196a1b2-0000-7000-8000-000000000001","from":"receipts@example.com",'
        . '"to":["ada@example.org"],"cc":[],"bcc":[],"subject":"Your receipt","key_name":"Billing",'
        . '"created_at":"2026-11-25T08:41:10Z","tags":[{"name":"category","value":"receipt"}],'
        . '"recipient":"ada@example.org","dsn":"5.1.1","detail":"550 5.1.1 user unknown"}}';

    /**
     * Signs as server/internal/standardwebhooks Sign does: "v1," and the base64
     * HMAC-SHA256 of "{id}.{timestamp}.{payload}" under the decoded secret.
     */
    private static function sign(string $secret, string $id, string $timestamp, string $payload): string
    {
        $key = base64_decode(substr($secret, strlen('whsec_')), true);
        self::assertIsString($key);

        return 'v1,' . base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$payload}", $key, true));
    }

    /**
     * @return array<string, string>
     */
    private static function headers(string $timestamp, string $signature): array
    {
        return ['webhook-id' => self::ID, 'webhook-timestamp' => $timestamp, 'webhook-signature' => $signature];
    }

    public function testTheSigningMatchesTheStandardWebhooksVector(): void
    {
        // The test vector the Standard Webhooks libraries share.
        $signature = self::sign(self::SECRET, 'msg_p5jXN8AQM9LWM0D4loKWxJek', '1614265330', '{"test": 2432232314}');
        self::assertSame('v1,g0hM9SsE+OTPJTGt/tmIKtSyZlE3uFJELVlNIOLJ1OE=', $signature);

        // The signature passes; only the body, which is not an event, is refused.
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('the webhook body is not an event');
        Webhook::verify('{"test": 2432232314}', [
            'webhook-id' => 'msg_p5jXN8AQM9LWM0D4loKWxJek',
            'webhook-timestamp' => '1614265330',
            'webhook-signature' => $signature,
        ], self::SECRET, PHP_INT_MAX);
    }

    public function testAValidDeliveryReturnsItsEvent(): void
    {
        $timestamp = (string) time();

        $event = Webhook::verify(self::PAYLOAD, self::headers($timestamp, self::sign(self::SECRET, self::ID, $timestamp, self::PAYLOAD)), self::SECRET);

        self::assertSame('email.bounced', $event->type);
        self::assertSame('2026-11-25T08:41:12+00:00', $event->createdAt->format(DATE_ATOM));
        self::assertSame('0196a1b2-0000-7000-8000-000000000001', $event->data->emailId);
        self::assertSame(['ada@example.org'], $event->data->to);
        self::assertSame('Billing', $event->data->keyName);
        self::assertSame([['name' => 'category', 'value' => 'receipt']], $event->data->tags);
        self::assertSame('ada@example.org', $event->data->recipient);
        self::assertSame('5.1.1', $event->data->dsn);
        self::assertSame('550 5.1.1 user unknown', $event->data->detail);
        self::assertNull($event->data->scheduledAt);
    }

    public function testAnyMatchingEntryOfSeveralVerifies(): void
    {
        $timestamp = (string) time();
        $good = self::sign(self::SECRET, self::ID, $timestamp, self::PAYLOAD);
        $rotated = self::sign('whsec_' . base64_encode('the previous secret'), self::ID, $timestamp, self::PAYLOAD);

        // PSR-7 style: names in any case, values as lists.
        $event = Webhook::verify(self::PAYLOAD, [
            'Webhook-Id' => [self::ID],
            'WEBHOOK-TIMESTAMP' => [$timestamp],
            'webhook-signature' => ["v2,abc {$rotated}  {$good}"],
        ], self::SECRET);

        self::assertSame('email.bounced', $event->type);
    }

    public function testATamperedBodyIsRefused(): void
    {
        $timestamp = (string) time();
        $signature = self::sign(self::SECRET, self::ID, $timestamp, self::PAYLOAD);

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('webhook signature verification failed');

        Webhook::verify(str_replace('5.1.1', '2.0.0', self::PAYLOAD), self::headers($timestamp, $signature), self::SECRET);
    }

    public function testAnotherSecretIsRefused(): void
    {
        $timestamp = (string) time();
        $signature = self::sign('whsec_' . base64_encode('another secret'), self::ID, $timestamp, self::PAYLOAD);

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('webhook signature verification failed');

        Webhook::verify(self::PAYLOAD, self::headers($timestamp, $signature), self::SECRET);
    }

    public function testAChangedIdIsRefused(): void
    {
        $timestamp = (string) time();
        $headers = self::headers($timestamp, self::sign(self::SECRET, self::ID, $timestamp, self::PAYLOAD));
        $headers['webhook-id'] = 'msg_other';

        $this->expectException(WebhookVerificationException::class);

        Webhook::verify(self::PAYLOAD, $headers, self::SECRET);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function outsideTheTolerance(): array
    {
        return ['too old' => [-301], 'too far ahead' => [301]];
    }

    #[DataProvider('outsideTheTolerance')]
    public function testATimestampOutsideTheToleranceIsRefused(int $offset): void
    {
        $timestamp = (string) (time() + $offset);
        $signature = self::sign(self::SECRET, self::ID, $timestamp, self::PAYLOAD);

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('outside the accepted tolerance');

        Webhook::verify(self::PAYLOAD, self::headers($timestamp, $signature), self::SECRET);
    }

    public function testTheToleranceIsConfigurable(): void
    {
        $timestamp = (string) (time() - 600);
        $signature = self::sign(self::SECRET, self::ID, $timestamp, self::PAYLOAD);

        $event = Webhook::verify(self::PAYLOAD, self::headers($timestamp, $signature), self::SECRET, 900);

        self::assertSame('email.bounced', $event->type);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function signatureHeaders(): array
    {
        return ['id' => ['webhook-id'], 'timestamp' => ['webhook-timestamp'], 'signature' => ['webhook-signature']];
    }

    #[DataProvider('signatureHeaders')]
    public function testAMissingHeaderIsRefused(string $missing): void
    {
        $timestamp = (string) time();
        $headers = self::headers($timestamp, self::sign(self::SECRET, self::ID, $timestamp, self::PAYLOAD));
        unset($headers[$missing]);

        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('missing webhook signature headers');

        Webhook::verify(self::PAYLOAD, $headers, self::SECRET);
    }

    public function testATimestampThatIsNotANumberIsRefused(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('invalid webhook timestamp');

        Webhook::verify(self::PAYLOAD, self::headers('2026-11-25T08:41:12Z', 'v1,x'), self::SECRET);
    }

    public function testASecretThatIsNotBase64IsRefused(): void
    {
        $this->expectException(WebhookVerificationException::class);
        $this->expectExceptionMessage('not a whsec_ base64 secret');

        Webhook::verify(self::PAYLOAD, self::headers((string) time(), 'v1,x'), 'whsec_not*base64');
    }
}
