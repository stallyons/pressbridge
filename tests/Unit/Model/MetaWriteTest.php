<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class MetaWriteTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        $this->db()->table('posts')->insert(['ID' => 1, 'post_title' => 'A post', 'post_type' => 'post']);
        $this->db()->table('postmeta')->insert([
            ['post_id' => 1, 'meta_key' => 'subtitle', 'meta_value' => 'Hello'],
            ['post_id' => 1, 'meta_key' => 'pb_array', 'meta_value' => serialize(['size' => 'large'])],
            ['post_id' => 1, 'meta_key' => 'pb_multi', 'meta_value' => 'first'],
            ['post_id' => 1, 'meta_key' => 'pb_multi', 'meta_value' => 'second'],
        ]);
    }

    protected function tearDown(): void
    {
        PostMeta::flushEventListeners();
        PostMeta::unsetEventDispatcher();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function post(): Post
    {
        $post = Post::query()->find(1);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    /**
     * @return list<mixed>
     */
    private function stored(string $key): array
    {
        return $this->db()->table('postmeta')->where('post_id', 1)->where('meta_key', $key)
            ->orderBy('meta_id')->pluck('meta_value')->all();
    }

    public function test_save_meta_updates_every_row_with_the_key(): void
    {
        $this->assertTrue($this->post()->saveMeta('pb_multi', 'x'));

        $this->assertSame(['x', 'x'], $this->stored('pb_multi'));
    }

    public function test_save_meta_inserts_when_missing(): void
    {
        $this->assertTrue($this->post()->saveMeta('new', ['a' => 1]));

        $this->assertSame(['a:1:{s:1:"a";i:1;}'], $this->stored('new'));
    }

    public function test_save_meta_with_an_array_of_pairs(): void
    {
        $this->assertTrue($this->post()->saveMeta(['k1' => 'v1', 'k2' => 2]));

        $this->assertSame(['v1'], $this->stored('k1'));
        $this->assertSame(['2'], $this->stored('k2'));
    }

    public function test_create_meta_always_inserts(): void
    {
        $post = $this->post();

        $created = $post->createMeta('pb_multi', 'third');

        $this->assertInstanceOf(PostMeta::class, $created);
        $this->assertSame(['first', 'second', 'third'], $this->stored('pb_multi'));

        $many = $post->createMeta(['a' => 1, 'b' => 2]);

        $this->assertInstanceOf(Collection::class, $many);
        $this->assertCount(2, $many);
        $this->assertSame(['1'], $this->stored('a'));
    }

    public function test_delete_meta_by_key_and_by_value(): void
    {
        $post = $this->post();

        $this->assertSame(1, $post->deleteMeta('pb_multi', 'second'));
        $this->assertSame(['first'], $this->stored('pb_multi'));
        $this->assertSame(1, $post->deleteMeta('pb_multi'));
        $this->assertSame([], $this->stored('pb_multi'));
        $this->assertSame(0, $post->deleteMeta('pb_multi'));
        $this->assertSame(1, $post->deleteMeta('pb_array', ['size' => 'large']));
        $this->assertSame([], $this->stored('pb_array'));
    }

    public function test_delete_meta_with_an_empty_value_deletes_every_row_with_the_key(): void
    {
        $post = $this->post();

        $this->assertSame(2, $post->deleteMeta('pb_multi', ''));
        $this->assertSame([], $this->stored('pb_multi'));
        $this->assertSame(1, $post->deleteMeta('subtitle', false));
        $this->assertSame([], $this->stored('subtitle'));
    }

    /**
     * @return array<string, array{string, array<int|string, mixed>}>
     */
    public static function invalidWrites(): array
    {
        $closure = fn () => 1;

        return [
            'saveMeta: closure after a valid pair' => ['saveMeta', [['a' => 1, 'b' => $closure]]],
            'createMeta: closure after a valid pair' => ['createMeta', [['a' => 1, 'b' => $closure]]],
            'saveMeta: list keys' => ['saveMeta', [['a', 'b']]],
            'createMeta: list keys' => ['createMeta', [['a', 'b']]],
            'saveMeta: empty key after a valid pair' => ['saveMeta', [['a' => 1, '' => 2]]],
            'createMeta: empty key after a valid pair' => ['createMeta', [['a' => 1, '' => 2]]],
            'saveMeta: empty key' => ['saveMeta', ['', 'x']],
            'createMeta: empty key' => ['createMeta', ['', 'x']],
            'saveMeta: "0" key' => ['saveMeta', ['0', 'x']],
            'createMeta: closure' => ['createMeta', ['a', $closure]],
            'deleteMeta: empty key' => ['deleteMeta', ['']],
        ];
    }

    /**
     * @dataProvider invalidWrites
     *
     * @param  array<int|string, mixed>  $arguments
     */
    #[DataProvider('invalidWrites')]
    public function test_invalid_writes_throw_before_any_query(string $method, array $arguments): void
    {
        $before = $this->db()->table('postmeta')->orderBy('meta_id')->get()->map(fn ($row) => (array) $row)->all();
        $queries = 0;
        $this->db()->listen(function () use (&$queries): void {
            $queries++;
        });

        try {
            $this->post()->{$method}(...$arguments);
            $this->fail($method.' should throw');
        } catch (InvalidArgumentException) {
            // expected
        }

        $this->assertSame(1, $queries, 'only the post itself was loaded');
        $after = $this->db()->table('postmeta')->orderBy('meta_id')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertSame($before, $after);
    }

    public function test_numeric_keys_can_be_written_one_at_a_time(): void
    {
        $post = $this->post();

        $this->assertTrue($post->saveMeta('5', 'five'));
        $post->createMeta('6', 'six');

        $this->assertSame(['five'], $this->stored('5'));
        $this->assertSame(['six'], $this->stored('6'));
    }

    public function test_writes_refresh_loaded_meta(): void
    {
        $post = $this->post();
        $this->assertSame('Hello', $post->meta->subtitle);

        $post->saveMeta('subtitle', 'New');

        $this->assertSame('New', $post->meta->subtitle);
        $this->assertSame('New', $post->subtitle);

        $post->createMeta('extra', 'e');
        $this->assertSame('e', $post->fields->extra);

        $post->deleteMeta('extra');
        $this->assertNull($post->meta->extra);
    }

    public function test_writes_on_unsaved_models_throw(): void
    {
        foreach (['saveMeta', 'createMeta', 'deleteMeta'] as $method) {
            try {
                (new Post)->{$method}('a', 'b');
                $this->fail($method.' should throw');
            } catch (LogicException $e) {
                $this->assertSame('Save the model before writing its meta.', $e->getMessage());
            }
        }
    }

    public function test_meta_events_fire_on_save(): void
    {
        PostMeta::setEventDispatcher(new Dispatcher);
        $count = 0;
        PostMeta::saved(function () use (&$count): void {
            $count++;
        });

        $this->post()->saveMeta('pb_multi', 'x');

        $this->assertSame(2, $count);
    }

    public function test_save_meta_returns_false_when_an_insert_is_cancelled(): void
    {
        PostMeta::setEventDispatcher(new Dispatcher);
        PostMeta::creating(static fn (): bool => false);

        $this->assertFalse($this->post()->saveMeta('pb_new', 'x'));
        $this->assertSame(0, $this->db()->table('postmeta')->where('meta_key', 'pb_new')->count());
    }

    public function test_create_meta_throws_when_an_insert_is_cancelled(): void
    {
        PostMeta::setEventDispatcher(new Dispatcher);
        PostMeta::creating(static fn (): bool => false);

        $this->expectException(RuntimeException::class);

        $this->post()->createMeta('pb_new', 'x');
    }

    public function test_create_meta_with_pairs_throws_when_an_insert_is_cancelled(): void
    {
        PostMeta::setEventDispatcher(new Dispatcher);
        PostMeta::creating(static fn (PostMeta $meta): bool => $meta->meta_key !== 'pb_second');

        $this->expectException(RuntimeException::class);

        $this->post()->createMeta(['pb_first' => 'a', 'pb_second' => 'b']);
    }
}
