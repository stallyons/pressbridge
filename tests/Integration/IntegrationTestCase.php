<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Stallyons\PressBridge\Tests\Support\UsesTestDatabase;
use Stallyons\PressBridge\Tests\TestCase;

abstract class IntegrationTestCase extends TestCase
{
    use UsesTestDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireTestDatabase();
    }
}
