<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;

/**
 * Post::whereAcf() on the acf fixture. The relationship decoy's ID is "1"
 * followed by the target's ID, so a plain substring match would confuse them.
 */
class WhereAcfTest extends IntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $manifest = [];

    protected function setUp(): void
    {
        parent::setUp();

        $fixture = $this->fixture('acf');
        $this->manifest = $fixture->manifest();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function postId(string $slug): int
    {
        $id = $this->manifest['posts'][$slug]['id'] ?? null;
        $this->assertIsInt($id);

        return $id;
    }

    /**
     * @param  Builder<Post>  $query
     * @return list<string>
     */
    private function slugs($query): array
    {
        $slugs = $query->pluck('post_name')->map(fn ($slug): string => (string) $slug)->all();
        sort($slugs);

        return $slugs;
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_contains_matches_target_not_decoy(): void
    {
        $target = $this->postId('pb-acf-target');
        $this->assertSame(39, $target);

        $this->assertSame(['pb-post-featured'], $this->slugs(Post::whereAcf('pb_relationship', 'contains', $target)));
        $this->assertSame(['pb-post-featured'], $this->slugs(Post::whereAcf('pb_relationship', 'contains', (string) $target)));
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_contains_decoy(): void
    {
        $decoy = $this->postId('pb-acf-decoy');
        $this->assertSame('1'.$this->postId('pb-acf-target'), (string) $decoy);

        $this->assertSame(['pb-post-sticky'], $this->slugs(Post::whereAcf('pb_relationship', 'contains', $decoy)));
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_contains_with_model(): void
    {
        $target = Post::query()->where('post_name', 'pb-acf-target')->first();
        $this->assertInstanceOf(Post::class, $target);

        $this->assertSame(
            $this->slugs(Post::whereAcf('pb_relationship', 'contains', $this->postId('pb-acf-target'))),
            $this->slugs(Post::whereAcf('pb_relationship', 'contains', $target))
        );
        $this->assertSame(['pb-post-featured'], $this->slugs(Post::whereAcf('pb_relationship', 'contains', $target)));
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_contains_integer_serialized(): void
    {
        // pb_taxonomy is stored as a:2:{i:0;i:2;i:1;i:3;}: integers, not strings.
        $this->assertContains('pb-post-featured', $this->slugs(Post::whereAcf('pb_taxonomy', 'contains', 2)));
        $this->assertSame([], $this->slugs(Post::whereAcf('pb_taxonomy', 'contains', 22)));
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_equals(): void
    {
        $this->assertSame(['pb-post-featured'], $this->slugs(Post::whereAcf('pb_select', 'green')));
        $this->assertSame(['pb-post-featured'], $this->slugs(Post::whereAcf('pb_select', '=', 'green')));
        $this->assertSame([], $this->slugs(Post::whereAcf('pb_select', 'red')));
        $this->assertSame([], $this->slugs(Post::whereAcf('pb_select', '!=', 'green')));
        $this->assertSame(['pb-post-featured'], $this->slugs(Post::whereAcf('pb_number', '>', 40)));
        $this->assertSame([], $this->slugs(Post::whereAcf('pb_number', '>', 42)));
    }

    /**
     * @group TC-098
     */
    #[Group('TC-098')]
    public function test_bad_operator_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Post::whereAcf('pb_select', 'resembles', 'green');
    }
}
