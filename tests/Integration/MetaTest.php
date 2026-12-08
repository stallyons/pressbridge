<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\UserMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;

class MetaTest extends IntegrationTestCase
{
    private Fixture $wp;

    private string $prefix;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wp = $this->fixture('7.1');
        $this->prefix = $this->wp->prefix();
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($this->wp));
        Capsule::connection('wordpress')->beginTransaction();
    }

    protected function tearDown(): void
    {
        if (Capsule::connection('wordpress')->transactionLevel() > 0) {
            Capsule::connection('wordpress')->rollBack();
        }

        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function featured(): Post
    {
        $id = Capsule::connection('wordpress')->table('posts')->where('post_name', 'pb-post-featured')->value('ID');
        $post = Post::query()->find($id);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    /**
     * @return list<mixed>
     */
    private function stored(Post $post, string $key): array
    {
        return Capsule::connection('wordpress')->table('postmeta')
            ->where('post_id', $post->getKey())->where('meta_key', $key)
            ->orderBy('meta_id')->pluck('meta_value')->all();
    }

    public function test_reads_seeded_meta(): void
    {
        $post = $this->featured();

        $this->assertSame('pb post meta value', $post->meta->pb_scalar);
        $this->assertSame(['size' => 'large', 'flags' => [1, 2, 3]], $post->meta->pb_array);
        $this->assertSame('first', $post->meta->pb_multi);
        $this->assertSame('first', $post->pb_multi);

        $userId = Capsule::connection('wordpress')->table('users')->where('user_login', 'editor1')->value('ID');
        $meta = UserMeta::query()->where('user_id', $userId)->where('meta_key', 'pb_array')->firstOrFail();

        $this->assertSame(['colour' => 'blue', 'tags' => ['one', 'two']], $meta->value);
    }

    /**
     * @group TC-029
     */
    #[Group('TC-029')]
    public function test_save_meta_stores_what_wordpress_stores(): void
    {
        $post = $this->featured();

        $post->saveMeta('pb_new', ['size' => 'large', 'flags' => [1, 2, 3]]);

        $this->assertSame($this->stored($post, 'pb_array'), $this->stored($post, 'pb_new'));

        $post->saveMeta('pb_scalar', 'changed');
        $this->assertSame(['changed'], $this->stored($post, 'pb_scalar'));

        $post->createMeta('pb_multi', 'third');
        $this->assertSame('third', $this->stored($post, 'pb_multi')[2] ?? null);
    }

    /**
     * @group TC-030
     */
    #[Group('TC-030')]
    public function test_delete_meta_by_value(): void
    {
        $post = $this->featured();

        $this->assertSame(1, $post->deleteMeta('pb_multi', 'second'));
        $this->assertSame(['first'], $this->stored($post, 'pb_multi'));
    }
}
