<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Exceptions\ConnectionNotConfigured;
use Stallyons\PressBridge\Tests\Support\Models\PinnedConnectionPost;
use Stallyons\PressBridge\Tests\Support\Models\SiteTwoPost;
use Stallyons\PressBridge\Tests\Support\Models\TestPost;
use Stallyons\PressBridge\Tests\TestCase;

class ConnectionTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);

        $pdo = $this->capsule->getConnection('wordpress')->getPdo();
        $pdo->exec('CREATE TABLE wp_posts (ID INTEGER PRIMARY KEY, post_title TEXT, post_parent INTEGER)');
        $pdo->exec('CREATE TABLE wp_2_posts (ID INTEGER PRIMARY KEY, post_title TEXT, post_parent INTEGER)');
        $pdo->exec("INSERT INTO wp_posts (ID, post_title, post_parent) VALUES (1, 'base', 0)");
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title, post_parent) VALUES (1, 'site two', 0)");
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    public function test_models_use_the_wordpress_connection_by_default(): void
    {
        $this->assertSame('wordpress', (new TestPost)->getConnectionName());
        $this->assertSame('base', TestPost::query()->value('post_title'));
    }

    public function test_a_model_connection_property_wins(): void
    {
        $this->assertSame('pinned', (new PinnedConnectionPost)->getConnectionName());
    }

    /**
     * @group TC-005
     */
    #[Group('TC-005')]
    public function test_missing_connection_fails_on_first_query_with_a_clear_message(): void
    {
        $post = new PinnedConnectionPost;

        try {
            $post->newQuery()->first();
            $this->fail('Expected ConnectionNotConfigured.');
        } catch (ConnectionNotConfigured $e) {
            $this->assertInstanceOf(InvalidArgumentException::class, $e);
            $this->assertSame(
                'PressBridge connection [pinned] is not defined in config/database.php. Set pressbridge.connection or the model\'s $connection.',
                $e->getMessage()
            );
            $this->assertSame('pinned', $e->connection());
            $this->assertInstanceOf(InvalidArgumentException::class, $e->getPrevious());
        }
    }

    public function test_related_models_follow_the_parent_connection(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'pinned');
        $post = (new TestPost)->setConnection('second');

        $this->assertSame('second', $post->parentPost()->getRelated()->getConnectionName());
        $this->assertSame('pinned', $post->pinnedPost()->getRelated()->getConnectionName());
    }

    public function test_table_prefix_defaults_to_the_connection_prefix(): void
    {
        $this->assertSame('wp_', (new TestPost)->getTablePrefix());
    }

    public function test_a_model_prefix_reads_other_tables_without_changing_the_connection(): void
    {
        $this->assertSame('site two', SiteTwoPost::query()->value('post_title'));
        $this->assertSame('site two', (new TestPost)->setTablePrefix('wp_2_')->newQuery()->value('post_title'));

        $this->assertSame('base', TestPost::query()->value('post_title'));
        $this->assertSame('wp_', $this->capsule->getConnection('wordpress')->getTablePrefix());
        $this->assertStringContainsString('"wp_posts"', TestPost::query()->toSql());
    }

    public function test_loaded_models_keep_their_prefix(): void
    {
        $post = SiteTwoPost::query()->firstOrFail();

        $this->assertSame('wp_2_', $post->getTablePrefix());
        $this->assertSame('site two', $post->fresh()?->post_title);

        $post->post_title = 'renamed';
        $post->save();

        $this->assertSame('renamed', $this->capsule->getConnection('wordpress')->table('2_posts')->value('post_title'));
        $this->assertSame('base', TestPost::query()->value('post_title'));
    }

    public function test_prefixed_writes_take_part_in_the_connection_transaction(): void
    {
        $connection = $this->capsule->getConnection('wordpress');

        try {
            $connection->transaction(function (): void {
                $post = SiteTwoPost::query()->findOrFail(1);
                $post->post_title = 'inside';
                $post->saveOrFail();

                throw new \RuntimeException('roll back');
            });
        } catch (\RuntimeException $e) {
            $this->assertSame('roll back', $e->getMessage());
        }

        $this->assertSame('site two', SiteTwoPost::query()->value('post_title'));
        $this->assertSame($connection, (new SiteTwoPost)->getConnection());
    }

    public function test_prefixed_queries_respect_pretend(): void
    {
        $queries = $this->capsule->getConnection('wordpress')->pretend(function (): void {
            SiteTwoPost::query()->delete();
        });

        $this->assertStringContainsString('"wp_2_posts"', $queries[0]['query']);
        $this->assertSame(1, SiteTwoPost::query()->count());
    }

    public function test_connect_again_with_the_same_name_replaces_the_connection(): void
    {
        $this->assertSame('base', TestPost::query()->value('post_title'));

        Database::connect(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'other_']);

        $this->assertSame('other_', $this->capsule->getConnection('wordpress')->getTablePrefix());
    }

    public function test_reset_forgets_the_eloquent_resolver(): void
    {
        Database::reset();

        $this->assertNull(TestPost::getConnectionResolver());
    }

    public function test_connect_fills_defaults_and_keeps_overrides(): void
    {
        $capsule = Database::connect(['database' => 'wp', 'prefix' => 'xyz_'], 'shop');
        $config = $capsule->getConnection('shop')->getConfig();

        $this->assertSame('mysql', $config['driver']);
        $this->assertSame('127.0.0.1', $config['host']);
        $this->assertSame('utf8mb4', $config['charset']);
        $this->assertSame('utf8mb4_unicode_ci', $config['collation']);
        $this->assertSame('xyz_', $config['prefix']);
        $this->assertSame('wp', $config['database']);
    }

    public function test_connect_adds_later_connections_to_the_same_capsule(): void
    {
        $second = Database::connect(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_'], 'second');

        $this->assertSame($this->capsule, $second);
        $this->assertSame('base', TestPost::query()->value('post_title'));
        $this->assertSame('wordpress', $this->capsule->getDatabaseManager()->getDefaultConnection());
    }
}
