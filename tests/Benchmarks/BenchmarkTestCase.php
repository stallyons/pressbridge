<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Benchmarks;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\LaravelGlobals;
use Stallyons\PressBridge\Tests\Support\UsesTestDatabase;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;

/**
 * Budgets for queries and hashing, measured on the integration databases.
 * Opt-in: skipped unless PRESSBRIDGE_BENCHMARKS=1, so the default run never
 * depends on timings.
 */
abstract class BenchmarkTestCase extends TestCase
{
    use UsesTestDatabase;

    private bool $connected = false;

    protected function setUp(): void
    {
        parent::setUp();

        if (getenv('PRESSBRIDGE_BENCHMARKS') !== '1') {
            $this->markTestSkipped('Benchmarks run only with PRESSBRIDGE_BENCHMARKS=1.');
        }

        $this->requireTestDatabase();

        // A Laravel app booted earlier in this run (a Testbench test) leaves
        // the paginator's static resolvers pointing at its dead container.
        LaravelGlobals::forgetPaginationResolvers();
    }

    protected function tearDown(): void
    {
        if ($this->connected) {
            while ($this->db()->transactionLevel() > 0) {
                $this->db()->rollBack();
            }

            OrderStorage::reset();
            Post::clearRegisteredPostTypes();
            Database::reset();
            $this->connected = false;
        }

        parent::tearDown();
    }

    /**
     * Loads a fixture and connects the models to it.
     */
    protected function connectTo(string $label): void
    {
        $fixture = $this->fixture($label);
        OrderStorage::reset();
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
    }

    protected function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    /**
     * The number of queries a piece of work runs.
     */
    protected function countQueries(callable $work): int
    {
        $db = $this->db();
        $db->flushQueryLog();
        $db->enableQueryLog();

        try {
            $work();

            return count($db->getQueryLog());
        } finally {
            $db->disableQueryLog();
            $db->flushQueryLog();
        }
    }
}
