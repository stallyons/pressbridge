<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit;

use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Tests\TestCase;

class DatabaseResetTest extends TestCase
{
    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    public function test_reset_closes_every_connection_it_made(): void
    {
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');

        $first = $capsule->getConnection('wordpress');
        $second = $capsule->getConnection('second');
        $first->getPdo();
        $second->getPdo();
        $this->assertNotNull($first->getRawPdo());
        $this->assertNotNull($second->getRawPdo());

        Database::reset();

        $this->assertNull($first->getRawPdo());
        $this->assertNull($second->getRawPdo());
    }

    public function test_connect_works_again_after_reset(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        Database::reset();

        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);

        $this->assertSame(1, (int) $capsule->getConnection('wordpress')->selectOne('select 1 as one')->one);
    }
}
