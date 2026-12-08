<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\CommentMeta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Meta\TermMeta;
use Stallyons\PressBridge\Model\Meta\UserMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class MetaReadTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        $this->db()->table('posts')->insert(['ID' => 1, 'post_title' => 'Column title', 'post_type' => 'post']);
        $this->db()->table('postmeta')->insert([
            ['post_id' => 1, 'meta_key' => 'subtitle', 'meta_value' => 'Hello'],
            ['post_id' => 1, 'meta_key' => 'pb_array', 'meta_value' => serialize(['size' => 'large'])],
            ['post_id' => 1, 'meta_key' => 'pb_multi', 'meta_value' => 'first'],
            ['post_id' => 1, 'meta_key' => 'pb_multi', 'meta_value' => 'second'],
        ]);
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function db(string $name = 'wordpress'): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection($name);

        return $connection;
    }

    private function post(): Post
    {
        $post = Post::query()->find(1);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    /**
     * @group TC-028
     */
    #[Group('TC-028')]
    public function test_meta_reads_three_ways(): void
    {
        $post = $this->post();

        $this->assertSame('Hello', $post->meta->subtitle);
        $this->assertSame('Hello', $post->fields->subtitle);
        $this->assertSame('Hello', $post->subtitle);
        $this->assertSame('Hello', $post->getMeta('subtitle'));
    }

    public function test_first_row_wins_for_repeated_keys(): void
    {
        $post = $this->post();

        $this->assertSame('first', $post->meta->pb_multi);
        $this->assertSame('first', $post->getMeta('pb_multi'));
        $this->assertSame(['size' => 'large'], $post->meta->pb_array);
    }

    public function test_missing_meta_reads_null(): void
    {
        $post = $this->post();

        $this->assertNull($post->nope);
        $this->assertNull($post->getMeta('nope'));
        $this->assertFalse(isset($post->nope));
        $this->assertTrue(isset($post->subtitle));
        $this->assertFalse(isset($post->meta->nope));
        $this->assertTrue(isset($post->meta->subtitle));
    }

    public function test_magic_meta_never_shadows_columns_aliases_or_relations(): void
    {
        $this->db()->table('postmeta')->insert([
            ['post_id' => 1, 'meta_key' => 'post_title', 'meta_value' => 'meta post_title'],
            ['post_id' => 1, 'meta_key' => 'title', 'meta_value' => 'meta title'],
            ['post_id' => 1, 'meta_key' => 'children', 'meta_value' => 'meta children'],
            ['post_id' => 1, 'meta_key' => 'meta', 'meta_value' => 'meta meta'],
        ]);
        $post = $this->post();

        $this->assertSame('Column title', $post->post_title);
        $this->assertSame('Column title', $post->title);
        $this->assertInstanceOf(Collection::class, $post->children);
        $this->assertInstanceOf(MetaCollection::class, $post->meta);
        $this->assertSame('meta title', $post->meta->title);
        $this->assertTrue(isset($post->post_title));
        $this->assertTrue(isset($post->title));
        $this->assertTrue(isset($post->children));
        $this->assertSame('Column title', $post->getAttribute('title'));
    }

    public function test_unsaved_post_has_no_meta_fallback(): void
    {
        $post = new Post;

        $this->assertNull($post->subtitle);
        $this->assertFalse(isset($post->subtitle));
        $this->assertFalse($post->relationLoaded('meta'));
    }

    public function test_strict_mode_still_reads_meta(): void
    {
        if (! method_exists(Model::class, 'preventAccessingMissingAttributes')) {
            $this->markTestSkipped('Strict attribute mode needs illuminate/database 9.35 or later.');
        }

        Post::preventAccessingMissingAttributes(true);

        try {
            $post = $this->post();
            $this->assertSame('Hello', $post->subtitle);

            $this->expectException(MissingAttributeException::class);
            $post->nope;
        } finally {
            Post::preventAccessingMissingAttributes(false);
        }
    }

    public function test_meta_models_use_their_tables(): void
    {
        $this->db()->table('termmeta')->insert(['term_id' => 1, 'meta_key' => 'colour', 'meta_value' => 'red']);
        $this->db()->table('usermeta')->insert(['user_id' => 1, 'meta_key' => 'nickname', 'meta_value' => serialize(['nick'])]);
        $this->db()->table('commentmeta')->insert(['comment_id' => 1, 'meta_key' => 'rating', 'meta_value' => '5']);

        $this->assertSame('red', TermMeta::query()->where('term_id', 1)->firstOrFail()->value);
        $user = UserMeta::query()->where('user_id', 1)->firstOrFail();
        $this->assertSame(['nick'], $user->value);
        $this->assertSame('umeta_id', $user->getKeyName());
        $this->assertSame('5', CommentMeta::query()->where('comment_id', 1)->firstOrFail()->value);

        $post = PostMeta::query()->firstOrFail()->post;
        $this->assertInstanceOf(Post::class, $post);
        $this->assertSame(1, (int) $post->ID);
    }

    public function test_meta_value_is_appended(): void
    {
        $array = PostMeta::query()->firstOrFail()->toArray();

        $this->assertArrayHasKey('value', $array);
        $this->assertSame('Hello', $array['value']);
    }

    public function test_null_meta_value_reads_null(): void
    {
        $this->db()->table('postmeta')->insert(['post_id' => 1, 'meta_key' => 'pb_null', 'meta_value' => null]);

        $this->assertNull(PostMeta::query()->where('meta_key', 'pb_null')->firstOrFail()->value);
    }

    public function test_meta_keeps_the_posts_table_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $pdo = $this->db('second')->getPdo();
        WordPressSchema::create($pdo, 'wp_');
        WordPressSchema::create($pdo, 'wp_2_');
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title) VALUES (1, 'Site two')");
        $pdo->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (1, 'subtitle', 'wrong site')");
        $pdo->exec("INSERT INTO wp_2_postmeta (post_id, meta_key, meta_value) VALUES (1, 'subtitle', 'Site two subtitle')");

        $post = (new Post)->setConnection('second')->setTablePrefix('wp_2_')->newQuery()->findOrFail(1);

        $this->assertSame('Site two subtitle', $post->meta->subtitle);
        $this->assertSame('Site two subtitle', $post->subtitle);
    }
}
