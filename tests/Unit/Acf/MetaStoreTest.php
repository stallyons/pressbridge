<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use PDO;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Store\MetaStore;
use Stallyons\PressBridge\Acf\Store\ValueStore;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The meta value store behind the ACF reader, and a reader built over another store.
 */
class MetaStoreTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $this->pdo = $capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($this->pdo);
        $this->pdo->exec("INSERT INTO wp_posts (ID, post_title, post_type, post_status) VALUES (1, 'Store', 'post', 'publish')");
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        Acf::forgetFieldGroups();
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_meta_store_reads_raw_values(): void
    {
        $this->meta(['pbp_x' => 'a:1:{i:0;s:1:"5";}']);

        $store = new MetaStore($this->post());

        $this->assertSame(['5'], $store->raw('pbp_x'));
        $this->assertNull($store->raw('pbp_absent'));
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_reference_names_lists_acf_fields_only(): void
    {
        $this->meta([
            '_a' => 'field_a',
            'a' => '1',
            '_b' => 'not-a-key',
            '_c_layout_meta' => 'a:0:{}',
        ]);

        $store = new MetaStore($this->post());

        $this->assertSame(['a'], self::names($store));
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_size_counts_rows(): void
    {
        $this->meta(['a' => '1', '_a' => 'field_a', 'b' => '2', '_b' => 'field_b']);

        $this->assertSame(4, (new MetaStore($this->post()))->size());
    }

    /**
     * A partial withMeta() load is completed before the rows are listed or counted.
     *
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_partial_with_meta_completes_before_reading_rows(): void
    {
        $this->meta([
            'pbp_team' => '2',
            '_pbp_team' => 'field_pbp_team',
            'pbp_title' => 'Hello',
            '_pbp_title' => 'field_pbp_title',
            'pbp_count' => '7',
            '_pbp_count' => 'field_pbp_count',
        ]);

        $post = Post::withMeta(['pbp_team'])->find(1);
        $this->assertInstanceOf(Post::class, $post);

        $store = new MetaStore($post);
        $names = self::names($store);

        $this->assertContains('pbp_team', $names);
        $this->assertSame(['pbp_team', 'pbp_title', 'pbp_count'], $names);
        $this->assertSame(6, $store->size());
    }

    /**
     * A group read after withMeta() listed all of its keys runs no query,
     * as in 2.0: nothing counts the rows of the store unless a count
     * needs capping beyond what is loaded. With lazy loading prevented it
     * doesn't throw.
     *
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_group_read_after_a_full_with_meta_list_runs_no_query(): void
    {
        $this->groupMeta();

        foreach ([false, true] as $prevent) {
            Model::preventLazyLoading($prevent);
            $post = Post::withMeta(['pbp_hero', '_pbp_hero', 'pbp_hero_title', '_pbp_hero_title'])->find(1);
            $this->assertInstanceOf(Post::class, $post);
            $connection = $this->connection();
            $connection->flushQueryLog();
            $connection->enableQueryLog();

            $hero = $post->acf->pbp_hero;

            $this->assertSame('Hi', $hero->title);
            $this->assertSame([], $connection->getQueryLog(), $prevent ? 'lazy loading prevented' : 'lazy loading allowed');
            $connection->disableQueryLog();
        }
    }

    /**
     * A repeater read after withMeta() listed all of its keys runs no
     * query either: its count is within the rows loaded.
     *
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_repeater_read_after_a_full_with_meta_list_runs_no_query(): void
    {
        $this->groupMeta();
        Model::preventLazyLoading();
        $post = Post::withMeta(['pbp_list', '_pbp_list', 'pbp_list_0_t', '_pbp_list_0_t', 'pbp_list_1_t', '_pbp_list_1_t'])->find(1);
        $this->assertInstanceOf(Post::class, $post);
        $connection = $this->connection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $list = $post->acf->pbp_list;

        $this->assertInstanceOf(Collection::class, $list);
        $this->assertSame(['A', 'B'], $list->pluck('t')->all());
        $this->assertSame([], $connection->getQueryLog());
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_reader_uses_given_store(): void
    {
        $store = new class implements ValueStore
        {
            public function raw(string $name): mixed
            {
                return ['t' => 'x', '_t' => 'field_t'][$name] ?? null;
            }

            public function referenceNames(): iterable
            {
                return ['t'];
            }

            public function size(): int
            {
                return 2;
            }

            public function knownSize(): int
            {
                return 2;
            }
        };

        $reader = new AdvancedCustomFields(new Post, $store);

        $this->assertSame($store, $reader->store());
        $this->assertSame('x', $reader->t);
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_reader_defaults_to_a_meta_store(): void
    {
        $this->assertInstanceOf(MetaStore::class, (new AdvancedCustomFields(new Post))->store());
    }

    /**
     * A group pbp_hero (title) and a repeater pbp_list (t) with two rows,
     * their definitions registered in code.
     */
    private function groupMeta(): void
    {
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::registerFieldGroup(['key' => 'group_pbp_store', 'fields' => [
            ['key' => 'field_pbp_hero', 'name' => 'pbp_hero', 'type' => 'group', 'sub_fields' => [
                ['key' => 'field_pbp_hero_title', 'name' => 'title', 'type' => 'text'],
            ]],
            ['key' => 'field_pbp_list', 'name' => 'pbp_list', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_pbp_list_t', 'name' => 't', 'type' => 'text'],
            ]],
        ]]);
        $this->meta([
            'pbp_hero' => '', '_pbp_hero' => 'field_pbp_hero',
            'pbp_hero_title' => 'Hi', '_pbp_hero_title' => 'field_pbp_hero_title',
            'pbp_list' => '2', '_pbp_list' => 'field_pbp_list',
            'pbp_list_0_t' => 'A', '_pbp_list_0_t' => 'field_pbp_list_t',
            'pbp_list_1_t' => 'B', '_pbp_list_1_t' => 'field_pbp_list_t',
            'pbp_other' => 'x', '_pbp_other' => 'field_pbp_other',
        ]);
    }

    private function connection(): Connection
    {
        $connection = (new Post)->getConnection();
        $this->assertInstanceOf(Connection::class, $connection);

        return $connection;
    }

    /**
     * @param  array<string, string>  $rows
     */
    private function meta(array $rows): void
    {
        $insert = $this->pdo->prepare('INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (1, ?, ?)');

        foreach ($rows as $key => $value) {
            $insert->execute([$key, $value]);
        }
    }

    private function post(): Post
    {
        $post = Post::find(1);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    /**
     * @return list<string>
     */
    private static function names(ValueStore $store): array
    {
        $names = [];

        foreach ($store->referenceNames() as $name) {
            $names[] = $name;
        }

        return $names;
    }
}
