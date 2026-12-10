<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Blocks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\BlockParser;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * BlockParser builds the same block tree WordPress 7.1 records for each golden sample.
 */
class BlockParserTest extends TestCase
{
    /**
     * @group TC-082
     *
     * @dataProvider goldenSamples
     *
     * @param  list<array<string, mixed>>  $expected
     */
    #[Group('TC-082')]
    #[DataProvider('goldenSamples')]
    public function test_matches_wordpress(string $input, array $expected): void
    {
        $actual = array_map(fn (Block $block) => $block->toArray(), BlockParser::parse($input));

        $this->assertSame($expected, $actual);
    }

    /**
     * @group TC-082
     *
     * @dataProvider goldenSamples
     *
     * @param  list<array<string, mixed>>  $expected
     */
    #[Group('TC-082')]
    #[DataProvider('goldenSamples')]
    public function test_crlf_content_parses_like_lf(string $input, array $expected): void
    {
        $lf = self::shape(BlockParser::parse($input));
        $crlf = self::shape(BlockParser::parse(str_replace("\n", "\r\n", $input)));

        $this->assertSame($lf, $crlf);
    }

    /**
     * @group TC-082
     */
    #[Group('TC-082')]
    public function test_large_post_parses_quickly(): void
    {
        $paragraph = "<!-- wp:paragraph {\"className\":\"pb\"} -->\n<p>".str_repeat('Lorem ipsum dolor sit amet. ', 6)."</p>\n<!-- /wp:paragraph -->";
        $content = implode("\n\n", array_fill(0, 5000, $paragraph));
        $this->assertGreaterThan(900_000, strlen($content));

        $start = microtime(true);
        $blocks = BlockParser::parse($content);
        $elapsed = microtime(true) - $start;

        $this->assertLessThan(1.0, $elapsed, sprintf('Parsing took %.3f s', $elapsed));
        $named = array_filter($blocks, fn (Block $block) => $block->name === 'core/paragraph');
        $freeform = array_filter($blocks, fn (Block $block) => $block->name === null && $block->innerHTML === "\n\n");
        $this->assertCount(5000, $named);
        $this->assertCount(4999, $freeform);
        $this->assertCount(9999, $blocks);
    }

    /**
     * @group TC-082
     */
    #[Group('TC-082')]
    public function test_has_blocks(): void
    {
        $this->assertTrue(BlockParser::hasBlocks("<!-- wp:paragraph -->\n<p>Hi</p>\n<!-- /wp:paragraph -->"));
        $this->assertFalse(BlockParser::hasBlocks('<p>Classic HTML.</p>'));
        $this->assertFalse(BlockParser::hasBlocks('<!-- wordpress -->'));
    }

    /**
     * @group TC-082
     */
    #[Group('TC-082')]
    public function test_is_dynamic(): void
    {
        [$selfClosing] = BlockParser::parse('<!-- wp:latest-posts {"postsToShow":3} /-->');
        [$static] = BlockParser::parse("<!-- wp:paragraph -->\n<p>Saved.</p>\n<!-- /wp:paragraph -->");
        [$freeform] = BlockParser::parse('<p>Classic.</p>');

        $this->assertTrue($selfClosing->isDynamic());
        $this->assertFalse($static->isDynamic());
        $this->assertFalse($freeform->isDynamic());
    }

    /**
     * @return array<string, array{string, list<array<string, mixed>>}>
     */
    public static function goldenSamples(): array
    {
        $path = dirname(__DIR__, 2).'/fixtures/content/blocks.json';
        /** @var array{samples: list<array{name: string, input: string, output: list<array<string, mixed>>}>} $golden */
        $golden = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

        $cases = [];
        foreach ($golden['samples'] as $sample) {
            $cases[$sample['name']] = [$sample['input'], $sample['output']];
        }

        return $cases;
    }

    /**
     * Names, attributes and inner block counts, without the HTML.
     *
     * @param  list<Block>  $blocks
     * @return list<array<string, mixed>>
     */
    private static function shape(array $blocks): array
    {
        return array_map(fn (Block $block) => [
            'name' => $block->name,
            'attrs' => $block->attrs,
            'inner' => count($block->innerBlocks),
            'children' => self::shape($block->innerBlocks),
        ], $blocks);
    }
}
