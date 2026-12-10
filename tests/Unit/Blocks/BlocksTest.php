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
