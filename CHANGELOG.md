# Changelog

All notable changes to this library are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/).

## [Unreleased]

### Added

- `Webhook::verify` knows `email.received`, the mail that reaches a hosted mailbox: the event's `$data`
  is a `ReceivedEmailData` with its `ReceivedAttachment` list. Before, such a delivery was refused as
  not an event.

### Changed

- `WebhookEvent::$data` is `WebhookEventData|ReceivedEmailData`. Code checked by PHPStan or Psalm tells
  them apart with `instanceof` before it reads a send's own fields.

### Removed

- Automated test suite (PHPUnit), its test-only dev dependencies (`phpunit/phpunit`, `guzzlehttp/guzzle`, `illuminate/config`), and the CI test step.

## [0.1.0] - 2026-11-30

### Added

- Published on Packagist as `entro314labs/entropost`.
- First public release of the client for the Entropost transactional email API:
  send, batch (up to 100), scheduled sends and cancel, read and list the send
  log, verify webhooks.
- Laravel mail transport (`MAIL_MAILER=entropost`).
