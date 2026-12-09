<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Stallyons\PressBridge\Tests\Support\LaravelGlobals;
use Stallyons\PressBridge\Tests\Support\UsesTestDatabase;
use Stallyons\PressBridge\Tests\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    use UsesTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // A Laravel app booted earlier in this run (a Testbench test) leaves
        // the paginator's static resolvers pointing at its dead container.
        LaravelGlobals::forgetPaginationResolvers();

        $this->requireTestDatabase();
    }
}
