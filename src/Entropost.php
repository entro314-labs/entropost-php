<?php

declare(strict_types=1);

namespace Entropost;

use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use Psr\Http\Client\ClientInterface;

/**
 * Entry point of the SDK.
 *
 * ```php
 * $entropost = Entropost::client(getenv('ENTROPOST_API_KEY'));
 * $sent = $entropost->emails->send([
 *     'from' => 'Example <receipts@example.com>',
 *     'to' => 'ada@example.org',
 *     'subject' => 'Your receipt',
 *     'text' => 'Thanks for your order.',
 * ]);
 * ```
 */
final class Entropost
{
    /** The API's address when no base URL is given. */
    public const DEFAULT_BASE_URL = 'https://api.entropost.com';

    /**
     * Makes a client that authenticates with `$apiKey`, a transactional API key
     * (`eptx_…`) from the dashboard. The PSR-18 client and the PSR-17 factories
     * are discovered from what is installed (Guzzle, Symfony HttpClient, …)
     * unless `$http` is given.
     *
     * @param ?string $baseUrl The API's address, e.g. for a self-hosted server; defaults to
     *                         {@see self::DEFAULT_BASE_URL}.
     */
    public static function client(string $apiKey, ?string $baseUrl = null, ?ClientInterface $http = null): Client
    {
        return new Client(
            $apiKey,
            $baseUrl ?? self::DEFAULT_BASE_URL,
            $http ?? Psr18ClientDiscovery::find(),
            Psr17FactoryDiscovery::findRequestFactory(),
            Psr17FactoryDiscovery::findStreamFactory(),
        );
    }
}
