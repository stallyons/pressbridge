<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Content;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Content\Autop;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Autop adds paragraphs and line breaks to classic content exactly as
 * WordPress 7.1 records for each golden sample.
 */
class AutopTest extends TestCase
{
    /**
     * @group TC-084
     *
     * @dataProvider goldenSamples
     */
    #[Group('TC-084')]
    #[DataProvider('goldenSamples')]
    public function test_matches_wordpress(string $input, string $expected, bool $br): void
    {
        $this->assertSame($expected, Autop::apply($input, $br));
    }

    /**
     * @group TC-084
     *
     * @dataProvider goldenSamples
     */
    #[Group('TC-084')]
    #[DataProvider('goldenSamples')]
    public function test_crlf_input_gives_the_lf_output(string $input, string $expected, bool $br): void
    {
        // Only bare LFs become CRLF: an existing CRLF turned into CR CR LF would be two line breaks.
        $crlf = (string) preg_replace('/(?<!\r)\n/', "\r\n", $input);

        $this->assertSame(Autop::apply($input, $br), Autop::apply($crlf, $br));
    }

    /**
     * @group TC-084
     */
    #[Group('TC-084')]
    public function test_empty_and_whitespace(): void
    {
        $this->assertSame('', Autop::apply(''));
        $this->assertSame('', Autop::apply("  \n\n "));
    }

    /**
     * @group TC-084
     */
    #[Group('TC-084')]
    public function test_classic_posts_match_the_recorded_render(): void
    {
        $path = dirname(__DIR__, 2).'/fixtures/content/content.json';
        /** @var array{samples: list<array{name: string, input: string, output: string}>} $golden */
        $golden = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $classic = array_filter($golden['samples'], fn (array $sample) => str_starts_with($sample['name'], 'classic-'));
        $this->assertNotEmpty($classic);
        foreach ($classic as $sample) {
            $this->assertSame($sample['output'], Autop::apply($sample['input']), $sample['name']);
        }
    }

    /**
     * @group TC-084
     */
    #[Group('TC-084')]
    public function test_without_line_breaks_single_newlines_stay(): void
    {
        $this->assertSame(
            "<p>Line one\nLine two</p>\n<p>Second paragraph.</p>\n",
            Autop::apply("Line one\nLine two\n\nSecond paragraph.", false),
        );
    }

    /**
     * @group TC-084
     */
    #[Group('TC-084')]
    public function test_single_newlines_inside_script_and_style_stay(): void
    {
        $this->assertSame(
            "<p><script>var a = 1;\nvar b = 2;</script></p>\n<style>.a {\ncolor: red; }</style>\n",
            Autop::apply("<script>var a = 1;\nvar b = 2;</script>\n\n<style>.a {\ncolor: red; }</style>"),
        );
    }

    /**
     * @group TC-084
     */
    #[Group('TC-084')]
    public function test_malformed_markup_never_throws(): void
    {
        $inputs = [
            "<pre>never closed\n\nstill pre",
            "a < b\n\nc > d",
            "<div\n\n<p>broken",
            "<!-- open comment\n\ntext",
            "</blockquote>\n\n<blockquote>",
            "<li>\n\n</li>",
            str_repeat('<', 1000)."\n\n".str_repeat('>', 1000),
            "\x00text\x00\n\nmore",
        ];

        foreach ($inputs as $input) {
            $this->assertIsString(Autop::apply($input));
        }
    }

    /**
     * @group TC-084
     */
    #[Group('TC-084')]
    public function test_large_post_formats_quickly(): void
    {
        $paragraph = "Some <strong>bold</strong> text and a <a\nhref=\"https://example.com/\">link</a>.\nA second line.\n\n<ul>\n<li>Item</li>\n</ul>\n\n<pre>code\n\nmore</pre>";
        $content = implode("\n\n", array_fill(0, 4000, $paragraph));
        $this->assertGreaterThan(500_000, strlen($content));

        $start = microtime(true);
        $output = Autop::apply($content);
        $elapsed = microtime(true) - $start;

        // Ten times what a slow coverage run needs: a quadratic regression
        // on this much content takes minutes, so the limit still catches it.
        $this->assertLessThan(20.0, $elapsed, sprintf('Formatting took %.3f s', $elapsed));
        $this->assertSame(4000, substr_count($output, '<pre>code'."\n\n".'more</pre>'));
        $this->assertSame(4000, substr_count($output, '<p>Some <strong>'));
    }

    /**
     * @group TC-084
     *
     * @dataProvider unclosedOpeners
     */
    #[Group('TC-084')]
    #[DataProvider('unclosedOpeners')]
    public function test_unclosed_openers_format_in_linear_time(string $opener): void
    {
        $content = str_repeat($opener."a\n", (int) (400_000 / (strlen($opener) + 2)));

        $start = microtime(true);
        $output = Autop::apply($content);
        $elapsed = microtime(true) - $start;

        // Ten times what a slow coverage run needs: a quadratic regression
        // on this much content takes minutes, so the limit still catches it.
        $this->assertLessThan(20.0, $elapsed, sprintf('Formatting took %.3f s', $elapsed));
        $this->assertStringContainsString($opener.'a', $output);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unclosedOpeners(): array
    {
        return [
            'pre' => ['<pre>'],
            'script' => ['<script>'],
            'style' => ['<style>'],
            'svg' => ['<svg>'],
            'comment' => ['<!--'],
            'block tag without >' => ['<div '],
            'script tag without >' => ['<script '],
        ];
    }

    /**
     * Samples recorded with line breaks off carry "br": false.
     *
     * @return array<string, array{string, string, bool}>
     */
    public static function goldenSamples(): array
    {
        $path = dirname(__DIR__, 2).'/fixtures/content/autop.json';
        /** @var array{samples: list<array{name: string, input: string, output: string, br?: bool}>} $golden */
        $golden = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $cases = [];
        foreach ($golden['samples'] as $sample) {
            $cases[$sample['name']] = [$sample['input'], $sample['output'], $sample['br'] ?? true];
        }

        return $cases;
    }

    /**
     * Leading comments are skipped one by one: text between them means the
     * output does not start with a block-level tag.
     *
     * @group TC-084
     */
    #[Group('TC-084')]
    public function test_block_tag_check_skips_only_leading_comments(): void
    {
        $this->assertTrue(Autop::startsWithBlockTag("<!-- view -->\n<!-- b --> <div>x</div>"));
        $this->assertFalse(Autop::startsWithBlockTag('<!-- a -->Hello <!-- b --><div>x</div>'));
        $this->assertFalse(Autop::startsWithBlockTag('<span>x</span>'));
    }
}
