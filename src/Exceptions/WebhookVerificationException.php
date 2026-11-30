<?php

declare(strict_types=1);

namespace Entropost\Exceptions;

use RuntimeException;

/**
 * A webhook delivery that failed verification: missing headers, a timestamp
 * outside the tolerance, no matching signature, or a body that is not an event.
 * Answer it with a 4xx and do not act on it.
 */
final class WebhookVerificationException extends RuntimeException
{
}
