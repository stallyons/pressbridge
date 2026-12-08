<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\LazyLoadingViolationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Models\HasManyMetaPost;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class EagerMetaTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        for ($id = 1; $id <= 5; $id++) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_title' => "Post $id", 'post_type' => 'post']);
            $this->db()->table('postmeta')->insert([
                ['post_id' => $id, 'meta_key' => 'price', 'meta_value' => (string) ($id * 10)],
                ['post_id' => $id, 'meta_key' => 'color', 'meta_value' => 'red'],
            ]);
        }

        $this->db()->table('postmeta')->insert(['post_id' => 3, 'meta_key' => 'price', 'meta_value' => '99']);
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        Model::handleLazyLoadingViolationUsing(null);
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function startCounting(): void
    {
        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
    }

    private function queries(): int
    {
        return count($this->db()->getQueryLog());
    }

    /**
     * @param  mixed  $query
     * @return array<int, Post>
     */
    private function posts($query): array
    {
        /** @var array<int, Post> $posts */
        $posts = $query->orderBy('ID')->get()->all();

        return $posts;
    }

    private function metaOf(Post $post): MetaCollection
    {
        $meta = $post->meta;
        $this->assertInstanceOf(MetaCollection::class, $meta);

        return $meta;
    }

    public function test_with_meta_keys_loads_in_one_query(): void
    {
        $this->startCounting();
        $posts = $this->posts(Post::withMeta(['price']));
        $this->assertSame(2, $this->queries());

        foreach ($posts as $post) {
            $expected = (string) ($post->ID * 10);
            $this->assertSame($expected, $post->price);
            $this->assertSame($expected, $post->meta->price);
            $this->assertSame($expected, $post->getMeta('price'));
            $this->assertFalse($this->metaOf($post)->isComplete());
            $this->assertSame(['price'], $this->metaOf($post)->loadedKeys());
        }

        $this->assertSame(2, $this->queries());
        $this->assertSame('30', $posts[2]->price);
    }

    public function test_with_meta_string_and_null_forms(): void
    {
        $this->startCounting();
        $posts = $this->posts(Post::withMeta('price'));
        $this->assertSame(2, $this->queries());
        $this->assertSame(['price'], $this->metaOf($posts[0])->loadedKeys());
        $this->assertSame('10', $posts[0]->price);
        $this->assertSame(2, $this->queries());

        $this->startCounting();
        $posts = $this->posts(Post::withMeta());
        $this->assertSame(2, $this->queries());

        foreach ($posts as $post) {
            $this->assertTrue($this->metaOf($post)->isComplete());
            $this->assertNull($this->metaOf($post)->loadedKeys());
            $this->assertSame('red', $post->color);
        }

        $this->assertSame(2, $this->queries());
    }

    public function test_unloaded_key_loads_all_meta_once(): void
    {
        $post = $this->posts(Post::withMeta(['price']))[0];

        $this->startCounting();
        $this->assertSame('red', $post->color);
        $this->assertSame(1, $this->queries());

        $this->assertSame('red', $post->color);
        $this->assertSame('red', $post->meta->color);
        $this->assertNull($post->getMeta('missing'));
        $this->assertSame('10', $post->price);
        $this->assertTrue($this->metaOf($post)->isComplete());
        $this->assertSame(1, $this->queries());
    }

    public function test_held_collection_absorbs_full_rows(): void
    {
        $post = $this->posts(Post::withMeta(['price']))[0];
        $meta = $this->metaOf($post);

        $this->startCounting();
        $this->assertSame('red', $meta->color);
        $this->assertTrue($meta->isComplete());
        $this->assertSame(1, $this->queries());

        $this->assertNull($meta->missing);
        $this->assertFalse(isset($meta->other));
        $this->assertSame(2, $meta->count());
        $this->assertSame(1, $this->queries());
    }

    public function test_prevent_lazy_loading_throws_on_miss(): void
    {
        Model::preventLazyLoading();
        $post = $this->posts(Post::withMeta(['price']))[0];

        $this->assertSame('10', $post->price);

        $this->expectException(LazyLoadingViolationException::class);
        $post->color;
    }

    public function test_violation_handler_that_returns_still_answers(): void
    {
        $reported = [];
        Model::handleLazyLoadingViolationUsing(function (Model $model, string $relation) use (&$reported): void {
            $reported[] = $relation;
        });
        Model::preventLazyLoading();
        $post = $this->posts(Post::withMeta(['price']))[0];

        $this->assertSame('red', $post->color);
        $this->assertSame(['meta'], $reported);
    }

    public function test_with_meta_calls_merge(): void
    {
        $this->startCounting();
        $posts = $this->posts(Post::withMeta(['price'])->withMeta(['color', 'price']));
        $this->assertSame(2, $this->queries());
        $this->assertSame(['price', 'color'], $this->metaOf($posts[0])->loadedKeys());

        foreach ($posts as $post) {
            $this->assertSame((string) ($post->ID * 10), $post->price);
            $this->assertSame('red', $post->color);
        }

        $this->assertSame(2, $this->queries());

        $posts = $this->posts(Post::withMeta(['price'])->withMeta());
        $this->assertTrue($this->metaOf($posts[0])->isComplete());

        $posts = $this->posts(Post::withMeta()->withMeta(['price']));
        $this->assertTrue($this->metaOf($posts[0])->isComplete());
    }

    public function test_plain_with_meta_after_with_meta_is_complete(): void
    {
        $posts = $this->posts(Post::withMeta(['price'])->with('meta'));
        $this->assertTrue($this->metaOf($posts[0])->isComplete());

        $posts = $this->posts(Post::with('meta')->withMeta(['price']));
        $this->assertTrue($this->metaOf($posts[0])->isComplete());
    }

    public function test_write_after_partial_load_rereads(): void
    {
        $post = $this->posts(Post::withMeta(['price']))[0];

        $post->saveMeta('color', 'blue');

        $this->assertSame('blue', $post->color);
        $this->assertSame('10', $post->price);
    }

    public function test_fields_reads_the_same_loaded_meta(): void
    {
        $posts = $this->posts(Post::withMeta(['price']));

        $this->startCounting();

        foreach ($posts as $post) {
            $this->assertSame((string) ($post->ID * 10), $post->fields->price);
            $this->assertSame($post->meta, $post->fields);
        }

        $this->assertSame(0, $this->queries());
    }

    public function test_serialized_partial_post_still_answers(): void
    {
        $post = $this->posts(Post::withMeta(['price']))[1];

        /** @var Post $restored */
        $restored = unserialize(serialize($post));

        $this->startCounting();
        $this->assertSame('20', $restored->price);
        $this->assertSame(0, $this->queries());
        $this->assertSame('red', $restored->color);
        $this->assertSame(1, $this->queries());
    }

    /**
     * @return array<string, array{mixed, string|null}>
     */
    public static function badKeys(): array
    {
        return [
            'empty list' => [[], null],
            'empty key' => [[''], null],
            'zero key' => [['0'], "'0'"],
            'integer key' => [[5], '5'],
            'nested array' => [['price', ['x']], 'array'],
            'empty string' => ['', null],
            'zero string' => ['0', "'0'"],
        ];
    }

    /**
     * @dataProvider badKeys
     */
    #[DataProvider('badKeys')]
    public function test_bad_keys_throw_before_any_query(mixed $keys, ?string $shown): void
    {
        $this->startCounting();

        try {
            Post::withMeta($keys)->get();
            $this->fail('withMeta accepted a bad key.');
        } catch (InvalidArgumentException $e) {
            if ($shown !== null) {
                $this->assertStringContainsString($shown, $e->getMessage());
            }
        }

        $this->assertSame(0, $this->queries());
    }

    public function test_with_meta_uses_the_models_table_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('second');
        $pdo = $connection->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title, post_type) VALUES (1, 'A', 'post'), (2, 'B', 'post')");
        $pdo->exec("INSERT INTO wp_2_postmeta (post_id, meta_key, meta_value) VALUES (1, 'price', '7'), (2, 'price', '8'), (2, 'color', 'blue')");

        $connection->enableQueryLog();
        $posts = $this->posts((new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->withMeta(['price']));

        $log = $connection->getQueryLog();
        $this->assertCount(2, $log);
        $this->assertStringContainsString('wp_2_postmeta', $log[1]['query']);
        $this->assertSame('7', $posts[0]->price);
        $this->assertSame('blue', $posts[1]->color);
    }

    public function test_parent_without_the_keys_gets_a_partial_empty_collection(): void
    {
        $this->db()->table('posts')->insert(['ID' => 6, 'post_title' => 'Post 6', 'post_type' => 'post']);
        $this->db()->table('postmeta')->insert(['post_id' => 6, 'meta_key' => 'color', 'meta_value' => 'red']);

        $post = $this->posts(Post::withMeta(['price']))[5];
        $this->assertSame(6, (int) $post->ID);
        $this->assertFalse($this->metaOf($post)->isComplete());
        $this->assertSame(0, $this->metaOf($post)->count());

        $this->startCounting();
        $this->assertNull($post->price);
        $this->assertSame(0, $this->queries());
        $this->assertSame('red', $post->color);
        $this->assertSame(1, $this->queries());
    }

    public function test_overridden_has_many_meta_still_takes_with_meta(): void
    {
        $this->startCounting();
        /** @var array<int, HasManyMetaPost> $posts */
        $posts = (new HasManyMetaPost)->newQuery()->withMeta(['price'])->orderBy('ID')->get()->all();
        $this->assertSame(2, $this->queries());

        $this->assertInstanceOf(HasManyMetaPost::class, $posts[0]);
        $this->assertTrue($this->metaOf($posts[0])->isComplete());
        $this->assertSame('10', $posts[0]->price);
        $this->assertSame('red', $posts[0]->color);
        $this->assertSame(2, $this->queries());
    }

    public function test_first_row_is_the_lowest_meta_id_on_every_load(): void
    {
        $this->db()->table('postmeta')->insert(['meta_id' => 900, 'post_id' => 1, 'meta_key' => 'dup', 'meta_value' => 'late']);
        $this->db()->table('postmeta')->insert(['meta_id' => 800, 'post_id' => 1, 'meta_key' => 'dup', 'meta_value' => 'early']);

        $this->startCounting();
        $post = $this->posts(Post::withMeta())[0];
        $this->assertSame('early', $post->dup);
        $this->assertStringContainsString('order by "wp_postmeta"."meta_id" asc', $this->db()->getQueryLog()[1]['query']);

        $post = Post::query()->find(1);
        $this->assertInstanceOf(Post::class, $post);
        $this->startCounting();
        $this->assertSame('early', $post->dup);
        $this->assertStringContainsString('order by "wp_postmeta"."meta_id" asc', $this->db()->getQueryLog()[0]['query']);
    }

    public function test_meta_id_order_is_on_reads_only(): void
    {
        $post = Post::query()->find(3);
        $this->assertInstanceOf(Post::class, $post);

        $this->startCounting();
        $this->assertSame(3, $post->meta()->count());
        $this->assertStringNotContainsString('order by', $this->db()->getQueryLog()[0]['query']);

        $this->startCounting();
        $keys = $post->meta()->orderBy('meta_key')->get()->pluck('meta_key')->all();
        $this->assertSame(['color', 'price', 'price'], $keys);
        $this->assertStringContainsString('order by "meta_key" asc, "wp_postmeta"."meta_id" asc', $this->db()->getQueryLog()[0]['query']);

        $this->startCounting();
        $this->assertSame('30', $post->meta()->get()->first()?->meta_value);
        $this->assertStringContainsString('order by "wp_postmeta"."meta_id" asc', $this->db()->getQueryLog()[0]['query']);

        $this->startCounting();
        $this->assertSame(2, $post->deleteMeta('price'));
        $deletes = array_values(array_filter(
            $this->db()->getQueryLog(),
            static fn (array $entry): bool => str_starts_with((string) $entry['query'], 'delete'),
        ));
        $this->assertCount(1, $deletes);
        $this->assertStringNotContainsString('order by', $deletes[0]['query']);
    }

    public function test_lazy_meta_is_still_complete(): void
    {
        $post = Post::query()->find(1);
        $this->assertInstanceOf(Post::class, $post);

        $this->assertTrue($this->metaOf($post)->isComplete());
        $this->assertNull($this->metaOf($post)->loadedKeys());
    }
}
