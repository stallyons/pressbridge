<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Content\Excerpt;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Post::excerpt() against excerpts recorded from WordPress
 * (tests/fixtures/content/excerpts.json).
 */
class ExcerptTest extends TestCase
{
    /** The recording's test-only shortcode; the rest of its list is built in. */
    private const RECORDED_TAG = 'pb_excerpt_box';

    private bool $configBound = false;

    protected function setUp(): void
    {
        parent::setUp();

        // The recording registered this tag in WordPress: register it here too.
        Post::addShortcode(self::RECORDED_TAG, static fn (): string => 'handler output');
    }

    protected function tearDown(): void
    {
        Post::removeShortcode(self::RECORDED_TAG);
        Post::removeShortcode('pb_runtime');

        if ($this->configBound) {
            $container = Container::getInstance();
            $container->forgetInstance('config');
            unset($container['config']);
        }

        parent::tearDown();
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function samples(): array
    {
        $data = json_decode((string) file_get_contents(self::fixturePath()), true, 512, JSON_THROW_ON_ERROR);
        $samples = [];

        foreach ($data['samples'] as $sample) {
            $samples[(string) $sample['name']] = [$sample];
        }

        return $samples;
    }

    private static function fixturePath(): string
    {
        return dirname(__DIR__, 2).'/fixtures/content/excerpts.json';
    }

    private static function post(string $content, string $excerpt = '', string $password = ''): Post
    {
        $post = new Post(['post_content' => $content, 'post_excerpt' => $excerpt]);
        // Not fillable: set directly.
        $post->setAttribute('post_password', $password);

        return $post;
    }

    /**
     * @group TC-025
     *
     * @dataProvider samples
     *
     * @param  array<string, mixed>  $sample
     */
    #[Group('TC-025')]
    #[DataProvider('samples')]
    public function test_matches_wordpress(array $sample): void
    {
        if (isset($sample['divergent'])) {
            $this->markTestSkipped('Differs from WordPress: '.$sample['divergent']);
        }

        $post = self::post((string) $sample['post_content'], (string) $sample['post_excerpt'], (string) ($sample['post_password'] ?? ''));

        $this->assertSame($sample['output'], $post->excerpt((int) $sample['length']));
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_recorded_shortcode_list_is_built_in_plus_test_tag(): void
    {
        $data = json_decode((string) file_get_contents(self::fixturePath()), true, 512, JSON_THROW_ON_ERROR);
        $recorded = array_values(array_diff($data['registered_shortcodes'], [self::RECORDED_TAG]));

        $this->assertSame($recorded, Excerpt::BUILT_IN_SHORTCODES);
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_property_alias_unchanged(): void
    {
        $post = self::post('<p>Body text</p>', 'Manual text');

        $this->assertSame('Manual text', $post->excerpt);
        $this->assertSame($post->post_excerpt, $post->excerpt);
        $this->assertSame('Manual text', $post->toArray()['excerpt']);

        $post->excerpt = 'Written through the alias';
        $this->assertSame('Written through the alias', $post->post_excerpt);
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_invalid_word_count_throws(): void
    {
        foreach ([self::post('Some words'), self::post('Some words', 'Manual')] as $post) {
            try {
                $post->excerpt(0);
                $this->fail('excerpt(0) did not throw.');
            } catch (InvalidArgumentException $e) {
                $this->assertStringContainsString('at least one word', $e->getMessage());
            }
        }
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_empty_after_stripping_has_no_more_string(): void
    {
        $post = self::post('<!-- wp:image --><figure><img src="a.png" alt="x"/></figure><!-- /wp:image -->[caption]Only a caption[/caption]');

        $this->assertSame('', $post->excerpt(1, ' MORE'));
        $this->assertSame('', (new Post)->excerpt());
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_multibyte_not_cut(): void
    {
        $post = self::post('<p>déjà vu نص تجريبي café</p>');

        $excerpt = $post->excerpt(3, '…');

        $this->assertSame('déjà vu نص…', $excerpt);
        $this->assertTrue(mb_check_encoding($excerpt, 'UTF-8'));
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_custom_more_string_only_when_cut(): void
    {
        $post = self::post('<p>one two three</p>');

        $this->assertSame('one two&hellip;', $post->excerpt(2, '&hellip;'));
        $this->assertSame('one two three', $post->excerpt(3, '&hellip;'));
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_removes_shortcodes_the_app_registers_and_built_in_ones(): void
    {
        Container::getInstance()->instance('config', new Repository(['pressbridge' => ['shortcodes' => ['pb_config' => static fn (): string => 'x']]]));
        $this->configBound = true;
        Post::addShortcode('pb_runtime', static fn (): string => 'x');

        $post = self::post('A [pb_config]one[/pb_config] B [pb_runtime/] C [gallery ids="1,2"] D [caption]cap[/caption] E [other]kept[/other]');

        $this->assertSame('A B C D E [other]kept[/other]', $post->excerpt());
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_ignores_script_and_style_contents(): void
    {
        $post = self::post("<p>Visible</p>\n<script>var hidden = 1;</script><style>.x { color: red; }</style>\n<p>text</p>");

        $this->assertSame('Visible text', $post->excerpt());
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_subclasses_have_it(): void
    {
        $page = new Page(['post_content' => '<!-- wp:paragraph --><p>A page body</p><!-- /wp:paragraph -->']);

        $this->assertSame('A page [&hellip;]', $page->excerpt(2));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function heavyContent(): array
    {
        return [
            'unregistered shortcodes' => [str_repeat('[zz]x ', 43691)],
            'footnotes' => [str_repeat('[1] cite ', 29128)],
            'unclosed style tags' => [str_repeat('<style>', 37450)],
            'unclosed script tags without a bracket' => [str_repeat('<script', 37450)],
        ];
    }

    /**
     * 256 KB of bracket-heavy or unclosed-tag content takes well under a
     * second: no step is quadratic on it.
     *
     * @group TC-025
     *
     * @dataProvider heavyContent
     */
    #[Group('TC-025')]
    #[DataProvider('heavyContent')]
    public function test_heavy_content_is_fast(string $content): void
    {
        $this->assertGreaterThanOrEqual(256 * 1024 - 8, strlen($content));
        $post = self::post($content);

        $started = microtime(true);
        $post->excerpt();
        $elapsed = microtime(true) - $started;

        $this->assertLessThan(1.0, $elapsed, sprintf('excerpt() took %.2f s', $elapsed));
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_unclosed_script_or_style_keeps_the_text_after_it(): void
    {
        // Only the tag goes, as for any other tag: the text after it stays.
        $this->assertSame('A.x{} t', self::post('A<style>.x{} <p>t</p>')->excerpt());
        $this->assertSame('Before var a = 1;', self::post('<p>Before</p> <SCRIPT type="x">var a = 1;')->excerpt());
        // An unclosed script does not stop a later style from being removed.
        $this->assertSame('A x B C', self::post("A <script>x B<style>hidden</style>\nC")->excerpt());
        $this->assertSame('A B C', self::post("A<script>1</script > B<Style>x</STYLE>\nC")->excerpt());
        $this->assertSame('A text B', self::post('A <scripts>text</scripts> B')->excerpt());
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_registered_names_are_found_with_spaces_and_by_exact_case(): void
    {
        $this->assertSame('a b', self::post('a [ pb_excerpt_box ]x[ / pb_excerpt_box ] b')->excerpt());
        // Unicode spaces (no-break, ideographic) after the bracket, as the parser allows.
        $this->assertSame('a b', self::post("a [\u{00A0}pb_excerpt_box]x[/\u{3000}pb_excerpt_box] b")->excerpt());
        $this->assertSame('a b', self::post("a [\u{00A0}gallery ids=\"1\"] b")->excerpt());
        // Invalid UTF-8 is scrubbed (mbstring's substitute character) and does not throw.
        $this->assertSame(mb_scrub("a \xFF [zz] b", 'UTF-8'), self::post("a \xFF [zz] b")->excerpt());
        // Names match case-sensitively, as the parser always did.
        $this->assertSame('a [Gallery ids="1"] b c', self::post('a [Gallery ids="1"] b [ gallery ] c')->excerpt());
    }

    /**
     * A protected post gives '' (WordPress gives its translated placeholder
     * sentence instead), with or without a manual excerpt; a stored "0" is
     * no password.
     *
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_protected_post_gives_empty_excerpt(): void
    {
        $this->assertSame('', self::post('Some body words', '', 'abc')->excerpt());
        $this->assertSame('', self::post('Some body words', 'Manual text', 'abc')->excerpt());
        $this->assertSame('Some body words', self::post('Some body words', '', '0')->excerpt());
        $this->assertSame('Manual text', self::post('Some body words', 'Manual text', '0')->excerpt());
    }

    /**
     * The recorded protected samples hold WordPress's placeholder; PressBridge
     * gives '' for both.
     *
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_recorded_protected_samples_give_empty_excerpt(): void
    {
        $found = 0;

        foreach (self::samples() as [$sample]) {
            if (($sample['post_password'] ?? '') === '') {
                continue;
            }

            $found++;
            $this->assertArrayHasKey('divergent', $sample);
            $post = self::post((string) $sample['post_content'], (string) $sample['post_excerpt'], (string) $sample['post_password']);
            $this->assertSame('', $post->excerpt((int) $sample['length']));
        }

        $this->assertSame(2, $found);
    }

    /**
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_saved_post_without_password_column_throws(): void
    {
        $post = new Post;
        $post->setRawAttributes(['ID' => 7, 'post_content' => 'Body', 'post_excerpt' => '']);
        $post->exists = true;

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Post 7 has no post_password attribute');

        $post->excerpt();
    }

    /**
     * Content that is not valid UTF-8 is scrubbed before the shortcodes are
     * removed, so the parser does not throw.
     *
     * @group TC-025
     */
    #[Group('TC-025')]
    public function test_invalid_utf8_content_gives_an_excerpt(): void
    {
        // The invalid byte becomes mbstring's substitute character.
        $this->assertSame(mb_scrub("Caf\xE9", 'UTF-8').' ... more', self::post("Caf\xE9 ... [caption]x[/caption] more")->excerpt());
    }
}
