<?php

declare(strict_types=1);

namespace Entropost;

use Entropost\Exceptions\WebhookVerificationException;
use JsonException;
use UnexpectedValueException;

/**
 * Verifies webhook deliveries, which Entropost signs with the Standard Webhooks
 * scheme (the one Resend, Svix and Polar use).
 */
final class Webhook
{
    /**
     * Verifies a delivery and returns its event.
     *
     * The signed content is `{webhook-id}.{webhook-timestamp}.{payload}`, signed
     * with HMAC-SHA256 under the base64-decoded secret (after its `whsec_`
     * prefix). `webhook-signature` carries one or more space-separated
     * `v1,<base64>` entries; any one that matches is enough. A timestamp more
     * than `$tolerance` seconds before or after now is refused as a possible
     * replay.
     *
     * ```php
     * $event = Webhook::verify($request->getContent(), $request->headers->all(), $secret);
     * if ($event->type === 'email.bounced') {
     *     markBounced($event->data->recipient);
     * }
     * ```
     *
     * @param string $payload The request body exactly as received; re-encoded JSON will not verify.
     * @param array<string, string|list<string|null>|null> $headers The request headers (names
     *        matched case-insensitively), as PSR-7's `getHeaders()` or Laravel's `headers->all()`
     *        give them, or a plain name => value map.
     * @param string $secret The endpoint's signing secret, `whsec_…`.
     *
     * @throws WebhookVerificationException When the headers are missing, the timestamp is out of
     *                                      range, no signature matches, or the body is not an event.
     */
    public static function verify(string $payload, array $headers, string $secret, int $tolerance = 300): WebhookEvent
    {
        $id = self::header($headers, 'webhook-id');
        $timestamp = self::header($headers, 'webhook-timestamp');
        $signature = self::header($headers, 'webhook-signature');
        if ($id === '' || $timestamp === '' || $signature === '') {
            throw new WebhookVerificationException('missing webhook signature headers');
        }
        if (preg_match('/^[+-]?\d+$/', $timestamp) !== 1) {
            throw new WebhookVerificationException('invalid webhook timestamp');
        }
        if (abs(time() - (int) $timestamp) > $tolerance) {
            throw new WebhookVerificationException('webhook timestamp is outside the accepted tolerance');
        }
        $trimmed = trim($secret);
        $key = base64_decode(str_starts_with($trimmed, 'whsec_') ? substr($trimmed, 6) : $trimmed, true);
        if ($key === false) {
            throw new WebhookVerificationException('the webhook secret is not a whsec_ base64 secret');
        }

        $expected = base64_encode(hash_hmac('sha256', "{$id}.{$timestamp}.{$payload}", $key, true));
        $verified = false;
        foreach (preg_split('/\s+/', $signature, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $entry) {
            [$version, $value] = array_pad(explode(',', $entry, 2), 2, null);
            if ($version === 'v1' && $value !== null && hash_equals($expected, $value)) {
                $verified = true;
                break;
            }
        }
        if (!$verified) {
            throw new WebhookVerificationException('webhook signature verification failed');
        }

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
            if (!is_array($event)) {
                throw new WebhookVerificationException('the webhook body is not an event');
            }

            return WebhookEvent::fromArray($event);
        } catch (JsonException | UnexpectedValueException $e) {
            throw new WebhookVerificationException('the webhook body is not an event: ' . $e->getMessage(), 0, $e);
        }
    }

    /**
     * @param array<string, string|list<string|null>|null> $headers
     */
    private static function header(array $headers, string $name): string
    {
        foreach ($headers as $key => $value) {
            if (strtolower((string) $key) !== $name) {
                continue;
            }
            $first = is_array($value) ? ($value[0] ?? null) : $value;

            return trim($first ?? '');
        }

        return '';
    }
}
