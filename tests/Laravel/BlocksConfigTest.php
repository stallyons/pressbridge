<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\Unit\Blocks\Fixtures\NotARenderer;
use Stallyons\PressBridge\Tests\Unit\Blocks\Fixtures\WrapRenderer;

/**
 * Block renderers from Laravel's config, and the debug log lines rendering writes.
 */
class BlocksConfigTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Blocks::forgetRenderers();
    }

    protected function tearDown(): void
    {
        Blocks::forgetRenderers();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_unknown_dynamic_block_logs_once_per_render(): void
    {
        Log::spy();

        $html = "<!-- wp:latest-posts {\"postsToShow\":3} /-->\n<!-- wp:core/latest-posts /-->";

        $this->assertSame("\n", Blocks::render($html));
        Log::shouldHaveReceived('debug')->with('PressBridge: no renderer for block core/latest-posts')->once();

        // A new render call logs again.
        $this->assertSame('', Blocks::render('<!-- wp:core/latest-posts /-->'));
        Log::shouldHaveReceived('debug')->with('PressBridge: no renderer for block core/latest-posts')->twice();
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_config_renderers(): void
    {
        $paragraph = "<!-- wp:paragraph -->\n<p>Saved.</p>\n<!-- /wp:paragraph -->";
        config(['pressbridge.blocks.renderers' => [
            'core/paragraph' => WrapRenderer::class,
            'core/latest-posts' => fn (): string => '<ul>latest</ul>',
        ]]);

        $this->assertSame('<section><p>Saved.</p></section>', Blocks::render($paragraph));
        $this->assertSame('<ul>latest</ul>', Blocks::render('<!-- wp:latest-posts /-->'));

        // A container binding decides the instance.
        $this->app->instance(WrapRenderer::class, new WrapRenderer('aside'));
        $this->assertSame('<aside><p>Saved.</p></aside>', Blocks::render($paragraph));

        // Runtime registration wins for the same name.
        Blocks::registerRenderer('core/paragraph', fn (): string => 'runtime');
        $this->assertSame('runtime', Blocks::render($paragraph));
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_bad_config_renderer_throws(): void
    {
        config(['pressbridge.blocks.renderers' => ['core/paragraph' => NotARenderer::class]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('core/paragraph');

        Blocks::render("<!-- wp:paragraph -->\n<p>Saved.</p>\n<!-- /wp:paragraph -->");
    }

    /**
     * A plain function name in the config is refused, as at runtime.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_function_name_config_renderer_throws(): void
    {
        config(['pressbridge.blocks.renderers' => ['core/paragraph' => 'strtoupper']]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown renderer for block "core/paragraph", "strtoupper"');

        Blocks::render("<!-- wp:paragraph -->\n<p>Saved.</p>\n<!-- /wp:paragraph -->");
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_synced_pattern_overrides_log_one_line(): void
    {
        Log::spy();
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($capsule->getConnection('wordpress')->getPdo());
        $capsule->getConnection('wordpress')->table('posts')->insert([
            'ID' => 7,
            'post_type' => 'wp_block',
            'post_content' => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Original</h2>\n<!-- /wp:heading -->",
        ]);

        $html = '<!-- wp:block {"ref":7,"content":{"Heading":{"content":"Overridden"}}} /-->';

        $original = "\n<h2 class=\"wp-block-heading\">Original</h2>\n";
        $this->assertSame($original."\n".$original, Blocks::render($html."\n".$html, new Post));
        Log::shouldHaveReceived('debug')->with('PressBridge: synced pattern overrides are not applied for block core/block (ref 7)')->once();
    }
}
