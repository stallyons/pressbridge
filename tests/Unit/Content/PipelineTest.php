<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Content;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Content\Pipeline;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tests\Unit\Content\Fixtures\NotAStep;
use Stallyons\PressBridge\Tests\Unit\Content\Fixtures\ShoutStep;
use Thunder\Shortcode\Shortcode\ShortcodeInterface;

/**
 * $post->rendered_content runs post_content through the content pipeline.
 */
class PipelineTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Pipeline::useSteps(null);
        Blocks::forgetRenderers();
    }

    protected function tearDown(): void
    {
        Pipeline::useSteps(null);
        Blocks::forgetRenderers();
        foreach (['pb_box', 'pb_figure', 'pb_inline', 'pb_up', 'pb_escape', 'pb_view'] as $tag) {
            Post::removeShortcode($tag);
        }
        parent::tearDown();
    }

    private function postWith(?string $content): Post
    {
        $post = new Post;
        $post->setRawAttributes(['post_content' => $content]);

        return $post;
    }

    /**
     * Whole posts as WordPress 7.1 renders them with only blocks and
     * paragraphs hooked to the content. The posts with reusable blocks need
     * the database: see the integration tests.
     *
     * @return array<string, array{string, string}>
     */
    public static function recordedPosts(): array
    {
        $path = dirname(__DIR__, 2).'/fixtures/content/content.json';
        /** @var array{samples: list<array{name: string, input: string, output: string}>} $golden */
        $golden = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $samples = [];
        foreach ($golden['samples'] as $sample) {
            if (! str_contains($sample['input'], '<!-- wp:block {"ref":')) {
                $samples[$sample['name']] = [$sample['input'], $sample['output']];
            }
        }

        return $samples;
    }

    /**
     * @group TC-085
     *
     * @dataProvider recordedPosts
     */
    #[Group('TC-085')]
    #[DataProvider('recordedPosts')]
    public function test_matches_wordpress(string $input, string $expected): void
    {
        Pipeline::useSteps(['blocks', 'autop']);

        $this->assertSame($expected, $this->postWith($input)->rendered_content);
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_default_steps(): void
    {
        $this->assertSame(['blocks', 'shortcodes', 'autop'], Pipeline::steps());

        Pipeline::useSteps(['autop']);
        $this->assertSame(['autop'], Pipeline::steps());

        Pipeline::useSteps(null);
        $this->assertSame(['blocks', 'shortcodes', 'autop'], Pipeline::steps());
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_order_is_configurable(): void
    {
        Post::addShortcode('pb_box', fn (ShortcodeInterface $s): string => '<div class="box">'.$s->getContent().'</div>');
        $content = "[pb_box]Boxed[/pb_box]\n\nAfter the box.";
        $post = $this->postWith($content);

        // Shortcodes first: autop sees a block-level <div> and leaves it unwrapped.
        Pipeline::useSteps(['shortcodes', 'autop']);
        $this->assertSame("<div class=\"box\">Boxed</div>\n<p>After the box.</p>\n", $post->rendered_content);

        // Paragraphs first: the shortcode was plain text, so its output lands inside a <p>.
        Pipeline::useSteps(['autop', 'shortcodes']);
        $this->assertSame("<p><div class=\"box\">Boxed</div></p>\n<p>After the box.</p>\n", $post->rendered_content);

        $this->assertSame($content, $post->post_content);
        $this->assertSame("<div class=\"box\">Boxed</div>\n\nAfter the box.", $post->content);
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_blocks_and_autop_skip_classic_and_block_content(): void
    {
        // Classic content: no block step, so a renderer for freeform HTML never runs.
        Blocks::registerRenderer('core/*', fn (): string => 'BLOCK');
        $this->assertSame("<p>Classic text.</p>\n", $this->postWith('Classic text.')->rendered_content);

        // Block content: no paragraphs, even around the loose text between blocks.
        Blocks::forgetRenderers();
        $blocks = "<!-- wp:html -->\n<div>Saved.</div>\n<!-- /wp:html -->\n\nLoose text.";
        $this->assertSame("\n<div>Saved.</div>\n\n\nLoose text.", $this->postWith($blocks)->rendered_content);

        // Autop decides on the original content, even when an earlier step removed the markers.
        Pipeline::useSteps(['blocks', 'autop']);
        $this->assertSame("\n<div>Saved.</div>\n\n\nLoose text.", $this->postWith($blocks)->rendered_content);
    }

    /**
     * Shortcode output is not formatted by autop: a block-level output (a
     * view rendering a multi-line figure) gets no <br /> or <p> inside and
     * stands in its own paragraph slot; inline output stays in its
     * paragraph.
     *
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_autop_does_not_format_shortcode_output(): void
    {
        $figure = "<figure class=\"pb-figure\">\n    <img src=\"https://example.com/pb.png\" alt=\"\">\n\n    <figcaption>A caption\n    on two lines</figcaption>\n</figure>";
        Post::addShortcode('pb_figure', fn (): string => $figure);
        Post::addShortcode('pb_inline', fn (): string => "<span class=\"pb-inline\">inline\ntext</span>");
        $content = "Intro text.\n\n[pb_figure]\n\nText with [pb_inline] inside.\nSecond line.";
        $post = $this->postWith($content);

        $this->assertSame(
            "<p>Intro text.</p>\n".$figure."\n<p>Text with <span class=\"pb-inline\">inline\ntext</span> inside.<br />\nSecond line.</p>\n",
            $post->rendered_content
        );

        // $post->content (Corcel) is unchanged: shortcodes only.
        $this->assertSame("Intro text.\n\n{$figure}\n\nText with <span class=\"pb-inline\">inline\ntext</span> inside.\nSecond line.", $post->content);
    }

    /**
     * A shortcode inside another one's output is restored too.
     *
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_nested_shortcode_output_is_restored(): void
    {
        Post::addShortcode('pb_box', fn (ShortcodeInterface $s): string => "<div class=\"box\">\n".$s->getContent()."\n</div>");
        Post::addShortcode('pb_inline', fn (): string => '<span>in</span>');

        $html = (string) $this->postWith("[pb_box]Text [pb_inline][/pb_box]\n\nAfter.")->rendered_content;

        $this->assertStringNotContainsString('pressbridge', $html);
        $this->assertStringContainsString('<span>in</span>', $html);
        $this->assertStringEndsWith("<p>After.</p>\n", $html);
    }

    /**
     * Only top-level shortcode output is kept away from autop: an outer
     * handler that transforms its content sees the inner output itself,
     * never a placeholder.
     *
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_outer_handler_transforms_inline_inner_output(): void
    {
        Post::addShortcode('pb_up', fn (ShortcodeInterface $s): string => strtoupper((string) $s->getContent()));
        Post::addShortcode('pb_inline', fn (): string => '<span>in</span>');

        $html = (string) $this->postWith('[pb_up]x [pb_inline] y[/pb_up]')->rendered_content;

        $this->assertSame("<p>X <SPAN>IN</SPAN> Y</p>\n", $html);
        $this->assertStringNotContainsStringIgnoringCase('pressbridge', $html);
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_outer_handler_escapes_block_level_inner_output(): void
    {
        Post::addShortcode('pb_escape', fn (ShortcodeInterface $s): string => htmlspecialchars((string) $s->getContent()));
        Post::addShortcode('pb_figure', fn (): string => '<figure>F</figure>');

        $html = (string) $this->postWith('[pb_escape][pb_figure][/pb_escape]')->rendered_content;

        $this->assertStringContainsString('&lt;figure&gt;F&lt;/figure&gt;', $html);
        $this->assertStringNotContainsStringIgnoringCase('pressbridge', $html);
    }

    /**
     * Block-level output nested in block-level output is protected with it.
     *
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_nested_block_level_output_gets_no_paragraphs(): void
    {
        $figure = "<figure>\n    <img src=\"https://example.com/pb.png\" alt=\"\">\n\n    <figcaption>Caption</figcaption>\n</figure>";
        Post::addShortcode('pb_box', fn (ShortcodeInterface $s): string => "<div class=\"box\">\n".$s->getContent()."\n\n</div>");
        Post::addShortcode('pb_figure', fn (): string => $figure);

        $html = (string) $this->postWith("[pb_box][pb_figure][/pb_box]\n\nAfter.")->rendered_content;

        $this->assertSame("<div class=\"box\">\n{$figure}\n\n</div>\n<p>After.</p>\n", $html);
    }

    /**
     * A registered shortcode inside one without a handler (migrated
     * page-builder content) is still protected: no registered ancestor
     * transforms its output.
     *
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_output_inside_an_unregistered_wrapper_is_protected(): void
    {
        $figure = "<figure>\n    <img src=\"https://example.com/pb.png\" alt=\"\">\n\n    <figcaption>Caption</figcaption>\n</figure>";
        Post::addShortcode('pb_figure', fn (): string => $figure);

        $html = (string) $this->postWith("[pb_unregistered][pb_figure][/pb_unregistered]\n\nAfter.")->rendered_content;

        $this->assertStringContainsString($figure, $html);
        $this->assertStringNotContainsStringIgnoringCase('pressbridge', $html);
        $this->assertStringEndsWith("<p>After.</p>\n", $html);
    }

    /**
     * Output starting with an HTML comment (a view that opens with one) is
     * still block-level when a block-level tag follows.
     *
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_block_level_output_after_a_leading_comment(): void
    {
        $view = "<!-- view -->\n<div class=\"view\">\nLine one\nLine two\n</div>";
        Post::addShortcode('pb_view', fn (): string => $view);

        $this->assertSame("{$view}\n<p>After.</p>\n", $this->postWith("[pb_view]\n\nAfter.")->rendered_content);
    }

    /**
     * The blocks step runs on every post: block delimiters hasBlocks() does
     * not spot (a tab after "<!--") are still rendered, and autop then
     * formats the result as classic content.
     *
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_blocks_step_runs_without_the_block_marker(): void
    {
        $this->assertSame("<p>A</p>\n", $this->postWith("<!--\twp:paragraph --><p>A</p><!-- /wp:paragraph -->")->rendered_content);
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_custom_steps(): void
    {
        $seen = null;
        Pipeline::useSteps([
            'autop',
            ShoutStep::class,
            function (string $html, Model $post) use (&$seen): string {
                $seen = $post;

                return '<article>'.$html.'</article>';
            },
            new ShoutStep,
        ]);
        $post = $this->postWith('Hello');

        $this->assertSame("<ARTICLE><P>HELLO</P>\n</ARTICLE>", $post->rendered_content);
        $this->assertSame($post, $seen);
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_unknown_step_throws(): void
    {
        Pipeline::useSteps(['blocks', 'texturize']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"texturize"');

        $this->postWith('Text')->rendered_content;
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_class_not_implementing_the_step_interface_throws(): void
    {
        Pipeline::useSteps([NotAStep::class]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(NotAStep::class);

        $this->postWith('Text')->rendered_content;
    }

    /**
     * A function name is not a step: only the named steps, step classes and
     * non-string callables are.
     *
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_function_name_is_not_a_step(): void
    {
        Pipeline::useSteps(['strtoupper']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('"strtoupper"');

        $this->postWith('Text')->rendered_content;
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_use_steps_without_laravel(): void
    {
        Pipeline::useSteps(['blocks']);

        $this->assertSame('Plain text.', $this->postWith('Plain text.')->rendered_content);
        $this->assertSame('Plain text.', Pipeline::run('Plain text.', new Post));
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_empty_content(): void
    {
        $this->assertSame('', $this->postWith('')->rendered_content);
        $this->assertSame('', $this->postWith(" \n\n\t")->rendered_content);
        $this->assertNull($this->postWith(null)->rendered_content);

        // Empty content stays empty, whatever the steps.
        Pipeline::useSteps([fn (): string => 'added']);
        $this->assertSame('', $this->postWith("\n")->rendered_content);
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_content_accessor_unchanged(): void
    {
        Post::addShortcode('pb_box', fn (ShortcodeInterface $s): string => '<div class="box">'.$s->getContent().'</div>');
        $raw = "<!-- wp:paragraph -->\n<p>[pb_box]x[/pb_box]</p>\n<!-- /wp:paragraph -->\n\nLine";

        $post = $this->postWith($raw);

        $this->assertSame("<!-- wp:paragraph -->\n<p><div class=\"box\">x</div></p>\n<!-- /wp:paragraph -->\n\nLine", $post->content);
        $this->assertSame("\n<p><div class=\"box\">x</div></p>\n\n\nLine", $post->rendered_content);
        $this->assertNotContains('rendered_content', (fn (): array => $this->appends)->call($post));
    }
}
