<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuse to bootstrap database traits unless tests target the dedicated
     * MySQL test database. This runs before RefreshDatabase can migrate fresh.
     */
    protected function setUpTraits()
    {
        $this->ensureSafeTestingDatabase();

        return parent::setUpTraits();
    }

    private function ensureSafeTestingDatabase(): void
    {
        $connection = (string) config('database.default');
        $driver = (string) config("database.connections.{$connection}.driver");
        $database = (string) config("database.connections.{$connection}.database");
        $environment = (string) $this->app?->environment();

        if ($environment !== 'testing' || $driver !== 'mysql' || $database !== 'lms_testing') {
            throw new RuntimeException(sprintf(
                'Refusing to run tests: expected APP_ENV=testing with MySQL database [lms_testing], got APP_ENV [%s], driver [%s], database [%s].',
                $environment,
                $driver,
                $database,
            ));
        }
    }
}
