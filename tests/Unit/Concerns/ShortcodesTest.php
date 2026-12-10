<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Concerns;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tests\Unit\Concerns\Fixtures\CountingShortcode;
use Stallyons\PressBridge\Tests\Unit\Concerns\Fixtures\NotAShortcode;
use Stallyons\PressBridge\Tests\Unit\Concerns\Fixtures\NoteShortcode;
use Thunder\Shortcode\Parser\RegularParser;
use Thunder\Shortcode\Parser\WordpressParser;
use Thunder\Shortcode\Shortcode\ShortcodeInterface;

class ShortcodesTest extends TestCase
{
    /** Every tag these tests register at runtime. */
    private const TAGS = ['note', 'upper', 'empty', 'x'];

    private bool $configBound = false;

    protected function tearDown(): void
    {
        foreach (self::TAGS as $tag) {
            Post::removeShortcode($tag);
        }

        if ($this->configBound) {
            $container = Container::getInstance();
            $container->forgetInstance('config');
            unset($container['config']);
        }

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $pressbridge
     */
    private function configure(array $pressbridge): void
    {
        Container::getInstance()->instance('config', new Repository(['pressbridge' => $pressbridge]));
        $this->configBound = true;
    }

    private function post(?string $content): Post
    {
        $post = new Post;
        $post->setRawAttributes(['post_content' => $content]);

        return $post;
    }

    private static function upper(ShortcodeInterface $shortcode): string
    {
        return strtoupper((string) $shortcode->getContent());
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_config_class_handler_renders(): void
    {
        $this->configure(['shortcodes' => ['note' => NoteShortcode::class]]);

        $this->assertSame(
            '<p>Before</p><aside class="info">Hi</aside>',
            $this->post('<p>Before</p>[note type="info"]Hi[/note]')->content
        );
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_config_callable_handler_renders(): void
    {
        $this->configure(['shortcodes' => ['upper' => fn (ShortcodeInterface $s): string => self::upper($s)]]);

        $this->assertSame('A HI B', $this->post('A [upper]hi[/upper] B')->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_runtime_callable_handler_renders(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));

        $this->assertSame('A HI B', $this->post('A [upper]hi[/upper] B')->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_runtime_handler_wins_over_config_for_the_same_tag(): void
    {
        $this->configure(['shortcodes' => ['note' => NoteShortcode::class]]);
        Post::addShortcode('note', fn (ShortcodeInterface $s): string => 'runtime');

        $this->assertSame('runtime', $this->post('[note]Hi[/note]')->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_remove_shortcode_stops_processing(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));
        Post::removeShortcode('upper');

        $this->assertSame('[upper]hi[/upper]', $this->post('[upper]hi[/upper]')->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_unknown_shortcodes_are_left_as_written(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));

        $this->assertSame(
            '[gallery ids="4"] [caption]x[/caption] HI',
            $this->post('[gallery ids="4"] [caption]x[/caption] [upper]hi[/upper]')->content
        );
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_handler_returning_null_renders_empty(): void
    {
        Post::addShortcode('empty', fn (): ?string => null);

        $this->assertSame('ab', $this->post('a[empty]b')->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_shortcodes_inside_block_markup_are_processed_and_comments_kept(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));

        $raw = "<!-- wp:shortcode -->\n[upper]one[/upper]\n<!-- /wp:shortcode -->\n\n"
            ."<!-- wp:paragraph {\"className\":\"x\",\"metadata\":{\"tags\":[\"a\"]}} -->\n<p>Say [upper]two[/upper]</p>\n<!-- /wp:paragraph -->";

        $this->assertSame(
            "<!-- wp:shortcode -->\nONE\n<!-- /wp:shortcode -->\n\n"
            ."<!-- wp:paragraph {\"className\":\"x\",\"metadata\":{\"tags\":[\"a\"]}} -->\n<p>Say TWO</p>\n<!-- /wp:paragraph -->",
            $this->post($raw)->content
        );
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_config_class_that_is_not_a_shortcode_throws(): void
    {
        $this->configure(['shortcodes' => ['bad' => NotAShortcode::class]]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/"bad".*NotAShortcode/');

        $this->post('[bad]')->content;
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_post_content_stays_raw(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));
        $post = $this->post('[upper]hi[/upper]');

        $this->assertSame('HI', $post->content);
        $this->assertSame('[upper]hi[/upper]', $post->post_content);
        $this->assertSame('HI', $post->toArray()['content']);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_writing_content_writes_post_content(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));
        $post = new Post;

        $post->content = '[upper]new[/upper]';

        $this->assertSame('[upper]new[/upper]', $post->getAttributes()['post_content']);
        $this->assertArrayNotHasKey('content', $post->getAttributes());
        $this->assertSame('NEW', $post->content);

        $filled = new Post(['post_content' => 'mass']);
        $this->assertSame('mass', $filled->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_missing_content_reads_as_null(): void
    {
        $this->assertNull((new Post)->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_post_registry_applies_to_subclasses(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));
        $page = new Page;
        $page->setRawAttributes(['post_content' => '[upper]page[/upper]']);

        $this->assertSame('PAGE', $page->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_content_without_shortcodes_is_byte_identical(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));
        $raw = "<p>a[1] and b[i] &amp; [ ] [/] [[x]] \u{00e9}</p>\r\n<!-- wp:list {\"ids\":[1,2]} -->";

        $this->assertSame($raw, $this->post($raw)->content);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_content_without_brackets_builds_no_handlers(): void
    {
        CountingShortcode::$instances = 0;
        $this->configure(['shortcodes' => ['count' => CountingShortcode::class], 'shortcode_parser' => RegularParser::class]);

        $this->assertSame('<p>No shortcodes here</p>', $this->post('<p>No shortcodes here</p>')->content);
        $this->assertSame(0, CountingShortcode::$instances);

        $this->assertSame('counted', $this->post('[count]')->content);
        $this->assertSame(1, CountingShortcode::$instances);
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_strip_shortcodes_processes_rather_than_removes(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));

        $this->assertSame('A HI', (new Post)->stripShortcodes('A [upper]hi[/upper]'));
    }

    /**
     * @group TC-081
     */
    #[Group('TC-081')]
    public function test_instance_parser_changes_parsing(): void
    {
        Post::addShortcode('x', fn (): string => 'X');

        // RegularParser allows spaces inside the brackets; WordPress's grammar does not.
        $this->assertSame('X', $this->post('[ x ]')->content);
        $this->assertSame('[ x ]', $this->post('[ x ]')->setShortcodeParser(new WordpressParser)->content);
    }

    /**
     * @group TC-081
     */
    #[Group('TC-081')]
    public function test_set_shortcode_parser_returns_the_model(): void
    {
        $post = new Post;

        $this->assertSame($post, $post->setShortcodeParser(new RegularParser));
    }

    /**
     * @group TC-081
     */
    #[Group('TC-081')]
    public function test_config_parser_class_and_instance_are_honoured(): void
    {
        Post::addShortcode('x', fn (): string => 'X');

        $this->configure(['shortcode_parser' => WordpressParser::class]);
        $this->assertSame('[ x ]', $this->post('[ x ]')->content);

        $this->configure(['shortcode_parser' => new WordpressParser]);
        $this->assertSame('[ x ]', $this->post('[ x ]')->content);
    }

    /**
     * @group TC-081
     */
    #[Group('TC-081')]
    public function test_instance_parser_beats_config(): void
    {
        Post::addShortcode('x', fn (): string => 'X');
        $this->configure(['shortcode_parser' => WordpressParser::class]);

        $this->assertSame('X', $this->post('[ x ]')->setShortcodeParser(new RegularParser)->content);
    }

    /**
     * @group TC-081
     */
    #[Group('TC-081')]
    public function test_config_parser_that_is_not_a_parser_throws(): void
    {
        Post::addShortcode('x', fn (): string => 'X');
        $this->configure(['shortcode_parser' => NotAShortcode::class]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageMatches('/shortcode_parser.*NotAShortcode/');

        $this->post('[x]')->content;
    }

    /**
     * Content full of brackets but none of the registered names is returned
     * as written without being parsed, so it stays fast.
     *
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_content_without_a_registered_name_skips_parsing(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));
        $content = str_repeat('[zz]x [1] cite ', 17477);

        $started = microtime(true);
        $this->assertSame($content, $this->post($content)->content);
        $this->assertLessThan(1.0, microtime(true) - $started);

        // A registered name written with spaces is still found and processed.
        $this->assertSame('[zz] A [ / up', $this->post('[zz] [ upper ]a[ / upper ] [ / up')->content);
        // A Unicode space (no-break) before the name, as the parser allows.
        $this->assertSame('[zz] A', $this->post("[zz] [\u{00A0}upper]a[/\u{00A0}upper]")->content);
        // Invalid UTF-8 is left to the parser and does not throw.
        $this->assertSame("\xFF [zz]", $this->post("\xFF [zz]")->content);
    }

    /**
     * Content the parser rejects because it is not valid UTF-8 is returned
     * unprocessed instead of throwing.
     *
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_invalid_utf8_content_with_a_registered_name_is_returned_unprocessed(): void
    {
        Post::addShortcode('upper', fn (ShortcodeInterface $s): string => self::upper($s));
        $content = "Caf\xE9 [upper]x[/upper] more";

        $this->assertSame($content, $this->post($content)->content);
        $this->assertSame($content, $this->post($content)->stripShortcodes($content));
    }
}
