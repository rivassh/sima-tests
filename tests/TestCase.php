<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends BaseTestCase
{
    use RefreshDatabase;

    /**
     * The base URL for testing.
     */
    protected string $baseUrl = 'http://localhost';

    /**
     * Setup the test environment.
     *
     * @return void
     */
    protected function setUp(): void
    {
        parent::setUp();

        // Ensure migrations are run
        $this->artisan('migrate:fresh', ['--force' => true]);
    }

    /**
     * Boot the testing helper.
     */
    protected function bootTestingHelper(): void
    {
        // Register testing helpers if needed
    }
}