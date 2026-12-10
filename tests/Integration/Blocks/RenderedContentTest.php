<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Blocks;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Content\Pipeline;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;

/**
 * $post->rendered_content on the content fixture, reusable block included.
 */
class RenderedContentTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Pipeline::useSteps(null);
        Blocks::forgetRenderers();

        Database::reset();
        Database::connect($this->connectionParams($this->fixture('content')));
    }

    protected function tearDown(): void
    {
        Pipeline::useSteps(null);
        Blocks::forgetRenderers();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_rendered_content_from_the_database(): void
    {
        $post = Post::query()->where('post_name', 'pb-blocks')->first();
        $this->assertInstanceOf(Post::class, $post);

        $html = (string) $post->rendered_content;

        $this->assertStringContainsString('<div class="pb-reused">HTML from the reusable block.</div>', $html);
        $this->assertStringNotContainsString('<!-- wp:', $html);
        $this->assertSame(self::recordedOutput('reusable-block-post'), $html);
    }

    private static function recordedOutput(string $name): string
    {
        $path = dirname(__DIR__, 2).'/fixtures/content/content.json';
        /** @var array{samples: list<array{name: string, input: string, output: string}>} $golden */
        $golden = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        foreach ($golden['samples'] as $sample) {
            if ($sample['name'] === $name) {
                return $sample['output'];
            }
        }

        self::fail("No content sample {$name}");
    }
}
