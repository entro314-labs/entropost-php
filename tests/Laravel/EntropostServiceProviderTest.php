<?php

declare(strict_types=1);

namespace Entropost\Tests\Laravel;

use Entropost\Laravel\EntropostServiceProvider;
use Entropost\Laravel\EntropostTransport;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository as RepositoryContract;
use Illuminate\Mail\MailManager;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class EntropostServiceProviderTest extends TestCase
{
    /**
     * @param array<string, mixed> $services
     */
    private static function mailManager(array $services): MailManager
    {
        $app = new Container();
        $app->instance('config', new Repository(['services' => $services]));
        $app->alias('config', RepositoryContract::class);
        // @phpstan-ignore argument.type (a bare container stands in for the application)
        $app->singleton('mail.manager', static fn (Container $app): MailManager => new MailManager($app));

        // @phpstan-ignore argument.type (a bare container stands in for the application)
        (new EntropostServiceProvider($app))->boot();

        $manager = $app->make('mail.manager');
        self::assertInstanceOf(MailManager::class, $manager);

        return $manager;
    }

    public function testTheEntropostMailerUsesTheTransport(): void
    {
        $transport = self::mailManager(['entropost' => ['key' => 'eptx_test', 'base_url' => 'https://api.test']])
            ->createSymfonyTransport(['transport' => 'entropost']);

        self::assertInstanceOf(EntropostTransport::class, $transport);
    }

    public function testTheMailerNeedsAKey(): void
    {
        $manager = self::mailManager([]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('services.entropost.key');

        $manager->createSymfonyTransport(['transport' => 'entropost']);
    }

    public function testLaravelDiscoversTheProvider(): void
    {
        $composer = json_decode((string) file_get_contents(__DIR__ . '/../../composer.json'), true, 512, JSON_THROW_ON_ERROR);

        self::assertIsArray($composer);
        self::assertIsArray($composer['extra'] ?? null);
        self::assertIsArray($composer['extra']['laravel'] ?? null);
        self::assertSame([EntropostServiceProvider::class], $composer['extra']['laravel']['providers'] ?? null);
    }
}
