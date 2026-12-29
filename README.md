# Entropost PHP SDK

A client for the Entropost transactional email API, with a Laravel mail transport. PHP 8.2 or
newer.

```sh
composer require entro314labs/entropost
```

Requests go through any PSR-18 HTTP client, found with `php-http/discovery`. If the project has
none yet, install one, for example `guzzlehttp/guzzle`, or `symfony/http-client` with `nyholm/psr7`.

## Send

```php
use Entropost\Entropost;
use Entropost\Exceptions\EntropostException;

$entropost = Entropost::client(getenv('ENTROPOST_API_KEY')); // eptx_…
// Entropost::client($key, 'https://api.example.com', $psr18Client) for a self-hosted server or your own client

try {
    $sent = $entropost->emails->send([
        'from' => 'Example <receipts@example.com>',
        'to' => ['Ada <ada@example.org>', ['email' => 'bob@example.org', 'name' => 'Bob']],
        'reply_to' => 'help@example.com',
        'subject' => 'Your receipt',
        'text' => 'Thanks for your order.',
        'html' => '<p>Thanks for your order.</p>',
        'attachments' => [
            ['filename' => 'receipt.pdf', 'content' => file_get_contents($pdfPath), 'content_type' => 'application/pdf'],
        ],
        'tags' => [['name' => 'category', 'value' => 'receipt']],
    ], idempotencyKey: 'receipt-' . $orderId);
} catch (EntropostException $e) {
    // $e->status (HTTP), $e->errorCode ('rate_limited', 'invalid_request', …), $e->getMessage()
    // $e->retryAfter: seconds to wait, on every 429
    throw $e;
}

if ($sent->warning !== null) {
    // HTTP 202: accepted, but not confirmed as sent. Do not send again.
    error_log("send {$sent->id} is {$sent->status}: {$sent->warning}");
}
```

Addresses are `'ada@example.org'`, `'Ada <ada@example.org>'` or `['email' => …, 'name' => …]`;
`to`, `cc` and `bcc` take one or a list. An attachment's `content` is the file's raw bytes; the SDK
base64-encodes it. A field the API does not know is refused before any request is made.

### Schedule and cancel

```php
$scheduled = $entropost->emails->send([
    // …
    'scheduled_at' => new DateTimeImmutable('+1 day'), // or an RFC 3339 string; at most 30 days ahead
]);
// $scheduled->status === 'scheduled'

$entropost->emails->cancel($scheduled->id); // full-access key; 409 once it is no longer scheduled
```

### Batch

Up to 100 emails in one request. Every email is checked before any is sent; then each is answered
on its own.

```php
$items = $entropost->emails->batch([$first, $second], idempotencyKey: 'import-77');
foreach ($items as $item) {
    if ($item->ok()) {
        echo $item->index, ': ', $item->result->id, PHP_EOL;
    } else {
        echo $item->index, ': ', $item->errorCode, ' ', $item->errorMessage, PHP_EOL;
    }
}
```

## Read sends (full-access keys)

```php
$send = $entropost->emails->get($sent->id); // with ->events and ->deliveries

$page = $entropost->emails->list([
    'last_event' => 'email.bounced', // or 'none'
    'tag' => ['name' => 'category', 'value' => 'receipt'],
    'q' => 'ada@example.org',
    'limit' => 100,
]);
// $page->sends, $page->nextCursor (pass as 'cursor' for the next page)

foreach ($entropost->emails->iterate(['key_id' => $keyId]) as $send) {
    echo $send->id, ' ', $send->lastEvent, PHP_EOL;
}
```

A sending-only key gets an `EntropostException` with status 403 and code `forbidden` here.

## Verify webhooks

Pass the raw request body, the request headers and the endpoint's `whsec_…` secret. Deliveries
whose timestamp is more than five minutes from now (the fourth argument, in seconds) are refused.

```php
use Entropost\Exceptions\WebhookVerificationException;
use Entropost\ReceivedEmailData;
use Entropost\Webhook;

try {
    $event = Webhook::verify($request->getContent(), $request->headers->all(), env('ENTROPOST_WEBHOOK_SECRET'));
} catch (WebhookVerificationException) {
    abort(400, 'invalid signature');
}

if ($event->type === 'email.bounced') {
    // $event->data->recipient, $event->data->dsn, $event->data->detail, $event->data->tags
}
if ($event->data instanceof ReceivedEmailData) { // 'email.received': mail that reached your mailbox
    // $event->data->recipients, $event->data->from, $event->data->text, $event->data->attachments
}
```

Headers may be a PSR-7 `getHeaders()` array, Laravel's `$request->headers->all()`, or a plain
name => value map; names are matched case-insensitively. Delivery is at least once: `webhook-id`
is the same on every retry, so use it to drop repeats.

## Laravel

The package registers an `entropost` mailer transport; Laravel discovers the service provider.

`.env`:

```dotenv
MAIL_MAILER=entropost
ENTROPOST_API_KEY=eptx_...
MAIL_FROM_ADDRESS=receipts@example.com
```

`config/services.php`:

```php
'entropost' => [
    'key' => env('ENTROPOST_API_KEY'),
    // 'base_url' => env('ENTROPOST_BASE_URL'), // for a self-hosted server
],
```

`config/mail.php`, under `mailers`:

```php
'entropost' => [
    'transport' => 'entropost',
],
```

From (exactly one), To, Cc, Bcc, Reply-To (at most one), the subject, the bodies and attachments
are sent. Two headers set options instead of being sent:

```php
public function headers(): Headers
{
    return new Headers(text: [
        'X-Entropost-Idempotency-Key' => 'receipt-' . $this->order->id,
        'X-Entropost-Tags' => 'category:receipt, plan:pro',
    ]);
}
```

The API takes no other headers, so other custom headers are not carried. Inline (embedded)
attachments are refused, since the API has no Content-ID for them. After sending, the message id is
the Entropost send id. An API error is thrown as Symfony's `TransportException`, whose
`getPrevious()` is the `EntropostException`; an HTTP 202 warning is written to the sent message's
debug log.

The transport is a plain Symfony Mailer transport (`Entropost\Laravel\EntropostTransport`), so it
also works outside Laravel with `symfony/mailer` installed:

```php
$mailer = new Symfony\Component\Mailer\Mailer(new Entropost\Laravel\EntropostTransport($entropost));
```

## Development

PHP and Composer through Docker:

```sh
docker run --rm -v "$PWD":/app -w /app composer:2 composer install
docker run --rm -v "$PWD":/app -w /app composer:2 vendor/bin/phpstan analyse
```

## License

MIT
