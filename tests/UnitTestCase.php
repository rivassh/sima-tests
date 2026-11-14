<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

/**
 * Base test case for unit tests that don't need a database.
 */
abstract class UnitTestCase extends BaseTestCase
{
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite.database', ':memory:');
        $app['config']->set('database.connections.sqlite.driver', 'sqlite');
        $app['config']->set('cache.default', 'array');
        $app['config']->set('cache.stores.array.driver', 'array');
        $app['config']->set('queue.default', 'sync');

        $default = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$default}.database");

        if ($default !== 'sqlite' || $database !== ':memory:') {
            throw new \RuntimeException(sprintf(
                'Refusing to run tests: pinned to sqlite :memory:, but got %s / %s.',
                $default,
                $database
            ));
        }

        return $app;
    }
}