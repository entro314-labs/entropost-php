<?php

declare(strict_types=1);

namespace Entropost\Laravel;

use Entropost\Entropost;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Mail\MailManager;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;

/**
 * Registers the `entropost` mail transport. Laravel discovers this provider
 * from the package's composer.json.
 *
 * The transport reads `services.entropost.key` (the API key, usually
 * `env('ENTROPOST_API_KEY')`) and, optionally, `services.entropost.base_url`.
 */
final class EntropostServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->callAfterResolving('mail.manager', function (MailManager $manager): void {
            $manager->extend('entropost', function (): EntropostTransport {
                $config = $this->app->make(Repository::class);
                $key = $config->get('services.entropost.key');
                if (!is_string($key) || trim($key) === '') {
                    throw new InvalidArgumentException('The entropost mailer needs services.entropost.key (ENTROPOST_API_KEY).');
                }
                $baseUrl = $config->get('services.entropost.base_url');
                if ($baseUrl !== null && !is_string($baseUrl)) {
                    throw new InvalidArgumentException('services.entropost.base_url must be a string.');
                }

                return new EntropostTransport(Entropost::client($key, $baseUrl === '' ? null : $baseUrl));
            });
        });
    }
}
