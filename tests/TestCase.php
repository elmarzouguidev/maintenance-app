<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * The framework's application, refusing to run on any database but a "_testing" one.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $this->ensureTestingDatabase($app);

        return $app;
    }

    /**
     * RefreshDatabase drops every table: the suite must never boot against a non-testing database.
     */
    protected function ensureTestingDatabase(Application $app): void
    {
        $connection = $app['config']->get('database.default');
        $database = (string) $app['config']->get("database.connections.{$connection}.database");

        if (! str_ends_with($database, '_testing')) {
            throw new RuntimeException(
                "Tests must run on a database whose name ends with \"_testing\"; the [{$connection}] connection points to [{$database}]. Check phpunit.xml and .env.testing."
            );
        }
    }
}
