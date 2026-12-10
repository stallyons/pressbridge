<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Blocks;

use Illuminate\Container\Container;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\BlockParser;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Blocks\RenderContext;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tests\Unit\Blocks\Fixtures\NotARenderer;
use Stallyons\PressBridge\Tests\Unit\Blocks\Fixtures\WrapRenderer;

/**
 * Blocks::render() applies the render rules: registered renderers, reusable
 * blocks, freeform HTML, dynamic blocks and static blocks.
 */
class BlocksTest extends TestCase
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
     *
     * @dataProvider renderSamples
     */
    #[Group('TC-083')]
    #[DataProvider('renderSamples')]
    public function test_static_blocks_match_wordpress(string $input, string $output): void
    {
        $this->assertSame($output, Blocks::render($input));
        $this->assertSame($output, Blocks::render(BlockParser::parse($input)));
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_registered_renderer_wins(): void
    {
        $paragraph = "<!-- wp:paragraph -->\n<p>Saved.</p>\n<!-- /wp:paragraph -->";

        Blocks::registerRenderer('core/paragraph', fn (Block $block, RenderContext $context): string => 'X');
        $this->assertSame('X', Blocks::render($paragraph));

        // The exact name beats the namespace wildcard, whatever the order.
        Blocks::registerRenderer('core/*', fn (): string => 'namespace');
        $this->assertSame('X', Blocks::render($paragraph));
        $this->assertSame('namespace', Blocks::render("<!-- wp:heading -->\n<h2>T</h2>\n<!-- /wp:heading -->"));

        // A class string is resolved through the container.
        Blocks::forgetRenderers();
        Blocks::registerRenderer('core/paragraph', WrapRenderer::class);
        $this->assertSame('<section><p>Saved.</p></section>', Blocks::render($paragraph));

        $previous = Container::getInstance();
        $container = new Container;
        $container->instance(WrapRenderer::class, new WrapRenderer('aside'));
        Container::setInstance($container);

        try {
            $this->assertSame('<aside><p>Saved.</p></aside>', Blocks::render($paragraph));
        } finally {
            Container::setInstance($previous);
        }
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_class_not_implementing_the_interface_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('core/paragraph');

        Blocks::registerRenderer('core/paragraph', NotARenderer::class);
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_namespace_renderer_for_acf_blocks(): void
    {
        $sample = self::goldenBlock('acf-block');
        $received = null;

        Blocks::registerRenderer('acf/*', function (Block $block) use (&$received): string {
            $received = $block;

            return '<blockquote>'.$block->attrs['data']['pb_quote'].'</blockquote>';
        });

        $this->assertSame('<blockquote>A short placeholder quote.</blockquote>', Blocks::render($sample['input']));
        $this->assertInstanceOf(Block::class, $received);
        $this->assertSame('acf/pb-testimonial', $received->name);
        $this->assertSame($sample['output'][0]['attrs']['data'], $received->attrs['data']);
    }

    /**
     * Without Laravel's log facade, a dynamic block still renders nothing.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_unknown_dynamic_block_renders_empty(): void
    {
        $this->assertSame('', Blocks::render('<!-- wp:core/latest-posts /-->'));
        $this->assertSame("\n", Blocks::render("<!-- wp:latest-posts {\"postsToShow\":3} /-->\n<!-- wp:core/latest-posts /-->"));
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_synced_pattern_overrides_render_the_original(): void
    {
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($capsule->getConnection('wordpress')->getPdo());
        $capsule->getConnection('wordpress')->table('posts')->insert([
            'ID' => 7,
            'post_type' => 'wp_block',
            'post_status' => 'publish',
            'post_content' => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Original</h2>\n<!-- /wp:heading -->",
        ]);

        $html = '<!-- wp:block {"ref":7,"content":{"Heading":{"content":"Overridden"}}} /-->';

        $this->assertSame("\n<h2 class=\"wp-block-heading\">Original</h2>\n", Blocks::render($html, new Post));
    }

    /**
     * A plain function name is refused: only "Class::method" strings,
     * closures, invokable objects and BlockRenderer classes are renderers.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_function_name_renderer_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"strtoupper"');

        Blocks::registerRenderer('core/paragraph', 'strtoupper');
    }

    /**
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_static_method_string_renderer_is_accepted(): void
    {
        Blocks::registerRenderer('core/paragraph', WrapRenderer::class.'::shout');

        $this->assertSame('SHOUT', Blocks::render("<!-- wp:paragraph -->\n<p>Saved.</p>\n<!-- /wp:paragraph -->"));
    }

    /**
     * Blocks nested deeper than 512 levels render their saved HTML: no
     * renderer runs for them, and any depth renders quickly.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_deep_nesting_is_capped(): void
    {
        $calls = 0;
        Blocks::registerRenderer('core/group', function (Block $block, RenderContext $context) use (&$calls): string {
            $calls++;

            return $context->renderInner($block);
        });

        $depth = 1000;
        $content = str_repeat('<!-- wp:group --><div>', $depth).'Innermost text'.str_repeat('</div><!-- /wp:group -->', $depth);

        $start = microtime(true);
        $html = Blocks::render($content);
        $elapsed = microtime(true) - $start;

        $this->assertSame(str_repeat('<div>', $depth).'Innermost text'.str_repeat('</div>', $depth), $html);
        $this->assertSame(512, $calls);
        $this->assertLessThan(1.0, $elapsed);
    }

    /**
     * A shortcode block's text gets paragraphs, as WordPress renders it; the
     * shortcode itself is left for the shortcodes step.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_shortcode_block_gets_paragraphs(): void
    {
        $this->assertSame(
            "<p>[pb_unknown]<br />\nSecond line.</p>\n",
            Blocks::render("<!-- wp:shortcode -->\n[pb_unknown]\nSecond line.\n<!-- /wp:shortcode -->")
        );
    }

    /**
     * Reusable blocks are read on the rendered post's connection, not the
     * default one.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_reusable_block_is_read_on_the_post_connection(): void
    {
        foreach (['wordpress' => 'Default database', 'pb_other' => 'Other database'] as $name => $text) {
            $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], $name);
            WordPressSchema::create($capsule->getConnection($name)->getPdo());
            $capsule->getConnection($name)->table('posts')->insert([
                'ID' => 7,
                'post_type' => 'wp_block',
                'post_status' => 'publish',
                'post_content' => "<!-- wp:html -->\n<p>{$text}</p>\n<!-- /wp:html -->",
            ]);
        }

        $html = '<!-- wp:block {"ref":7} /-->';

        $this->assertSame("\n<p>Other database</p>\n", Blocks::render($html, (new Post)->setConnection('pb_other')));
        $this->assertSame("\n<p>Default database</p>\n", Blocks::render($html, new Post));
        $this->assertSame("\n<p>Default database</p>\n", Blocks::render($html));
    }

    /**
     * Only a published reusable block without a password renders.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_unpublished_or_protected_reusable_blocks_render_empty(): void
    {
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($capsule->getConnection('wordpress')->getPdo());
        $rows = [
            7 => ['post_status' => 'publish', 'post_password' => ''],
            8 => ['post_status' => 'draft', 'post_password' => ''],
            9 => ['post_status' => 'private', 'post_password' => ''],
            10 => ['post_status' => 'trash', 'post_password' => ''],
            11 => ['post_status' => 'future', 'post_password' => ''],
            12 => ['post_status' => 'publish', 'post_password' => 'secret'],
        ];
        foreach ($rows as $id => $row) {
            $capsule->getConnection('wordpress')->table('posts')->insert($row + [
                'ID' => $id,
                'post_type' => 'wp_block',
                'post_content' => "<!-- wp:html -->\n<p>Block {$id}</p>\n<!-- /wp:html -->",
            ]);
        }

        $this->assertSame("\n<p>Block 7</p>\n", Blocks::render('<!-- wp:block {"ref":7} /-->'));

        foreach ([8, 9, 10, 11, 12] as $id) {
            $this->assertSame('', Blocks::render('<!-- wp:block {"ref":'.$id.'} /-->'), "ref {$id}");
        }
    }

    /**
     * A stored post_password of "0" is no password, as WordPress records it
     * (passwords.json "zero"): the reusable block renders.
     *
     * @group TC-083
     */
    #[Group('TC-083')]
    public function test_reusable_block_with_password_zero_renders(): void
    {
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($capsule->getConnection('wordpress')->getPdo());
        $capsule->getConnection('wordpress')->table('posts')->insert([
            'ID' => 7,
            'post_type' => 'wp_block',
            'post_status' => 'publish',
            'post_password' => '0',
            'post_content' => "<!-- wp:html -->\n<p>Block 7</p>\n<!-- /wp:html -->",
        ]);

        $this->assertSame("\n<p>Block 7</p>\n", Blocks::render('<!-- wp:block {"ref":7} /-->'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function renderSamples(): array
    {
        $cases = [];
        foreach (self::golden('render.json') as $sample) {
            $cases[$sample['name']] = [$sample['input'], $sample['output']];
        }

        return $cases;
    }

    /**
     * @return array{name: string, input: string, output: mixed}
     */
    private static function goldenBlock(string $name): array
    {
        foreach (self::golden('blocks.json') as $sample) {
            if ($sample['name'] === $name) {
                return $sample;
            }
        }

        self::fail("No golden block sample {$name}");
    }

    /**
     * @return list<array{name: string, input: string, output: mixed}>
     */
    private static function golden(string $file): array
    {
        $path = dirname(__DIR__, 2).'/fixtures/content/'.$file;
        /** @var array{samples: list<array{name: string, input: string, output: mixed}>} $golden */
        $golden = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        return $golden['samples'];
    }
}
