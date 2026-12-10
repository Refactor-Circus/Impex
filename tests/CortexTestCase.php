<?php

declare(strict_types=1);

namespace RefactorCircus\Impex\Tests;

use Laravel\Ai\AiServiceProvider;
use RefactorCircus\Cortex\CortexServiceProvider;

/**
 * The package with Cortex 3 installed and loaded, after Keen (the base
 * TestCase's), which Cortex requires. Cortex picks Impex up on its own.
 */
abstract class CortexTestCase extends TestCase
{
    /**
     * @return array<int, class-string>
     */
    protected function getPackageProviders($app): array
    {
        return [
            AiServiceProvider::class,
            ...parent::getPackageProviders($app),
            CortexServiceProvider::class,
        ];
    }

    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('cortex.cache.store', 'array');
    }

    protected function defineDatabaseMigrations(): void
    {
        parent::defineDatabaseMigrations();

        $this->loadMigrationsFrom(dirname(__DIR__).'/vendor/refactor-circus/cortex/database/migrations');
    }
}
