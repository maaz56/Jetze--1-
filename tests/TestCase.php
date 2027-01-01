<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        // Read the env directly: the application is not booted yet, so config() is unavailable.
        $connection = env('DB_CONNECTION', 'mysql');

        if ($connection !== 'sqlite') {
            throw new \RuntimeException(
                "CRITICAL SAFETY INTERCEPT: Database connection is '{$connection}'. " .
                "Tests are strictly forbidden from running on MySQL to protect real data."
            );
        }

        parent::setUp();
    }
}
