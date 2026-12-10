<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Blocks;

use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;

/**
 * Reusable blocks (core/block references) resolve on the content fixture.
 */
class ReusableBlocksTest extends IntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $manifest = [];

    protected function setUp(): void
    {
        parent::setUp();
        Blocks::forgetRenderers();

        $fixture = $this->fixture('content');
        $this->manifest = $fixture->manifest();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
    }

    protected function tearDown(): void
    {
        Blocks::forgetRenderers();
        Database::reset();
        parent::tearDown();
    }

    private function post(string $slug): Post
    {
        $id = $this->manifest['content']['post_ids'][$slug] ?? null;
        $this->assertIsInt($id);
        $post = Post::query()->find($id);
        $this->assertInstanceOf(Post::class, $post);
        $this->assertSame($slug, $post->post_name);

        return $post;
    }

    /**
     * WordPress's render of the pb-blocks post (do_blocks, then wpautop,
     * which leaves block content alone) is what Blocks::render() gives.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_reusable_block_resolves(): void
    {
        $post = $this->post('pb-blocks');
        $sample = self::contentSample('reusable-block-post');
        $this->assertSame($sample['input'], $post->post_content);

        $html = Blocks::render($post->post_content, $post);

        $this->assertStringNotContainsString('wp:block', $html);
        $this->assertStringContainsString("\n<h2 class=\"wp-block-heading\">Heading from the reusable block</h2>\n\n\n\n<div class=\"pb-reused\">HTML from the reusable block.</div>\n", $html);
        $this->assertSame($sample['output'], $html);
    }

    /**
     * The reusable block that refers to itself renders once, as WordPress
     * shows the pb-cycle post.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_reusable_cycle_renders_empty(): void
    {
        $post = $this->post('pb-cycle');
        $sample = self::contentSample('cycle-post');
        $this->assertSame($sample['input'], $post->post_content);

        $this->assertSame($sample['output'], Blocks::render($post->post_content, $post));
        $this->assertSame(1, substr_count($sample['output'], 'pb-cycle-block'));
    }

    /**
     * Rendering the self-referring wp_block post itself: its own ID counts as
     * being rendered, so the reference inside renders nothing.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_rendering_a_reusable_block_post_skips_its_own_reference(): void
    {
        $block = $this->post('pb-reusable-cycle');

        $this->assertSame(
            "\n<div class=\"pb-cycle-block\">HTML from the block that includes itself.</div>\n\n\n",
            Blocks::render($block->post_content, $block)
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function reusableStates(): array
    {
        return [
            'draft' => ['draft'],
            'private' => ['private'],
            'trash' => ['trash'],
            'password' => ['password'],
        ];
    }

    /**
     * A reusable block that is not published, or has a password, renders
     * nothing, as WordPress shows it to a visitor.
     *
     * @group TC-083
     *
     * @dataProvider reusableStates
     */
    #[Group('TC-083')]
    #[DataProvider('reusableStates')]
    public function test_reusable_block_in_another_state_renders_as_recorded(string $state): void
    {
        $id = $this->manifest['content']['post_ids']['pb-reusable-'.$state] ?? null;
        $this->assertIsInt($id);
        $sample = self::contentSample('reusable-'.$state.'-post');
        $this->assertStringContainsString('<!-- wp:block {"ref":'.$id.'} /-->', $sample['input']);

        $source = Post::query()->find($id);
        $this->assertInstanceOf(Post::class, $source);
        $this->assertStringContainsString('pb-reused-'.$state, (string) $source->post_content);

        $this->assertSame($sample['output'], Blocks::render($sample['input'], $this->post('pb-blocks')));
        $this->assertStringNotContainsString('pb-reused-'.$state, Blocks::render($sample['input']));
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_missing_reusable_renders_empty(): void
    {
        $this->assertSame('', Blocks::render('<!-- wp:block {"ref":999999} /-->'));
        $this->assertSame('', Blocks::render('<!-- wp:block {"ref":999999} /-->', $this->post('pb-blocks')));
    }

    /**
     * A reference to a post that is not a reusable block renders nothing.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_reference_to_another_post_type_renders_empty(): void
    {
        $id = $this->manifest['content']['post_ids']['pb-classic'];

        $this->assertSame('', Blocks::render('<!-- wp:block {"ref":'.$id.'} /-->'));
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_reusable_block_uses_the_post_prefix(): void
    {
        /** @var Connection $connection */
        $connection = Post::resolveConnection('wordpress');
        $post = (new Post)->setTablePrefix('wp_2_');

        $queries = $connection->pretend(function () use ($post): void {
            Blocks::render('<!-- wp:block {"ref":37} /-->', $post);
        });

        $this->assertCount(1, $queries);
        $this->assertStringContainsString('`wp_2_posts`', $queries[0]['query']);
        $this->assertStringContainsString('post_type', $queries[0]['query']);
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_each_reusable_block_is_loaded_once_per_render(): void
    {
        $ref = $this->manifest['content']['reusable_block_id'];
        $html = implode("\n", array_fill(0, 3, '<!-- wp:block {"ref":'.$ref.'} /-->'));

        $queries = $this->reusableQueries(function () use ($html): void {
            $this->assertStringContainsString('Heading from the reusable block', Blocks::render($html));
        });

        $this->assertSame(1, $queries);
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_a_missing_reusable_block_is_looked_up_once_per_render(): void
    {
        $html = implode("\n", array_fill(0, 3, '<!-- wp:block {"ref":999999} /-->'));

        $queries = $this->reusableQueries(function () use ($html): void {
            $this->assertSame("\n\n", Blocks::render($html));
        });

        $this->assertSame(1, $queries);
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_each_render_loads_reusable_blocks_again(): void
    {
        $html = '<!-- wp:block {"ref":'.$this->manifest['content']['reusable_block_id'].'} /-->';

        $queries = $this->reusableQueries(function () use ($html): void {
            Blocks::render($html);
            Blocks::render($html);
        });

        $this->assertSame(2, $queries);
    }

    /**
     * The wp_block lookups run while $callback runs.
     */
    private function reusableQueries(callable $callback): int
    {
        /** @var Connection $connection */
        $connection = Post::resolveConnection('wordpress');
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        try {
            $callback();
        } finally {
            $connection->disableQueryLog();
        }

        $lookups = array_filter($connection->getQueryLog(), fn (array $query): bool => str_contains($query['query'], 'post_type'));
        $connection->flushQueryLog();

        return count($lookups);
    }

    /**
     * @return array{name: string, input: string, output: string}
     */
    private static function contentSample(string $name): array
    {
        $path = dirname(__DIR__, 2).'/fixtures/content/content.json';
        /** @var array{samples: list<array{name: string, input: string, output: string}>} $golden */
        $golden = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        foreach ($golden['samples'] as $sample) {
            if ($sample['name'] === $name) {
                return $sample;
            }
        }

        self::fail("No content sample {$name}");
    }
}
