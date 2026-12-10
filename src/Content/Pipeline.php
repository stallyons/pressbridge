<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Content;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Stallyons\PressBridge\Blocks\BlockParser;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Support\ContainerConfig;

/**
 * Builds rendered post content ($post->rendered_content) by running the
 * content through a list of steps, in order.
 *
 * Named steps: `blocks` renders block markup (content without blocks comes
 * out unchanged), `shortcodes` processes shortcodes with the post's
 * handlers, and `autop` adds paragraphs (skipped for content holding
 * `<!-- wp:`, as WordPress does). When `autop` runs after `shortcodes`, the
 * shortcode output is kept out of its way: each output stands in for a
 * placeholder until the paragraphs are added, output starting with a
 * block-level tag in a paragraph slot of its own and inline output inside
 * its paragraph, so a multi-line view gets no `<br />` or `<p>` inside.
 * A step can also be a class implementing ContentStep, resolved through the
 * container, an instance of one, or a closure or other non-string callable
 * taking (string $html, Model $post).
 */
final class Pipeline
{
    public const DEFAULT_STEPS = ['blocks', 'shortcodes', 'autop'];

    /** @var list<mixed>|null */
    private static ?array $steps = null;

    /**
     * Sets the steps, over the `pressbridge.content.pipeline` config. Null
     * goes back to the config, or to the default without Laravel. Keys are
     * ignored: the steps run in the array's order.
     *
     * @param  array<mixed>|null  $steps
     */
    public static function useSteps(?array $steps): void
    {
        self::$steps = $steps === null ? null : array_values($steps);
    }

    /**
     * The steps in use.
     *
     * @return list<mixed>
     *
     * @throws InvalidArgumentException when the configured pipeline is not a list
     */
    public static function steps(): array
    {
        if (self::$steps !== null) {
            return self::$steps;
        }

        $configured = ContainerConfig::repository()?->get('pressbridge.content.pipeline');

        if ($configured === null) {
            return self::DEFAULT_STEPS;
        }

        if (! is_array($configured)) {
            throw new InvalidArgumentException(sprintf(
                'pressbridge.content.pipeline must be a list of steps such as ["blocks", "shortcodes", "autop"]; got %s.',
                get_debug_type($configured)
            ));
        }

        return array_values($configured);
    }

    /**
     * Runs $content through the steps. Content that is empty or only
     * whitespace gives ''.
     *
     * @throws InvalidArgumentException when a step is unknown or invalid
     */
    public static function run(string $content, Model $post): string
    {
        if (trim($content) === '') {
            return '';
        }

        $hasBlocks = BlockParser::hasBlocks($content);
        $steps = self::steps();
        $html = $content;
        /** @var array<string, string> $kept placeholder => shortcode output */
        $kept = [];

        foreach ($steps as $index => $step) {
            if ($step === 'shortcodes' && ! $hasBlocks && self::autopAfter($steps, $index)) {
                $html = self::shortcodesKept($html, $post, $kept);

                continue;
            }

            $html = self::apply($step, $html, $post, $hasBlocks);

            if ($step === 'autop' && $kept !== []) {
                $html = self::restore($html, $kept);
                $kept = [];
            }
        }

        return self::restore($html, $kept);
    }

    /**
     * @param  list<mixed>  $steps
     */
    private static function autopAfter(array $steps, int $index): bool
    {
        return in_array('autop', array_slice($steps, $index + 1), true);
    }

    /**
     * The shortcodes step, with each output replaced by a placeholder kept
     * in $kept: an empty `<div>` for output starting with a block-level tag
     * (autop gives it a slot of its own), plain text otherwise.
     *
     * @param  array<string, string>  $kept
     */
    private static function shortcodesKept(string $html, Model $post, array &$kept): string
    {
        $nonce = bin2hex(random_bytes(8));
        $filter = function (string $output) use (&$kept, $nonce): string {
            $id = $nonce.'-'.count($kept);
            $placeholder = Autop::startsWithBlockTag($output)
                ? '<div data-pressbridge-shortcode="'.$id.'"></div>'
                : 'pressbridge-shortcode-'.$id.'-';
            $kept[$placeholder] = $output;

            return $placeholder;
        };

        if (! method_exists($post, 'withShortcodeOutputFilter')) {
            return self::apply('shortcodes', $html, $post, false);
        }

        return (string) $post->withShortcodeOutputFilter($filter, fn () => self::apply('shortcodes', $html, $post, false));
    }

    /**
     * Puts the kept shortcode output back; output holding another
     * shortcode's placeholder is resolved in the next round.
     *
     * @param  array<string, string>  $kept
     */
    private static function restore(string $html, array $kept): string
    {
        for ($round = 0; $kept !== [] && $round <= count($kept); $round++) {
            $restored = strtr($html, $kept);

            if ($restored === $html) {
                break;
            }

            $html = $restored;
        }

        return $html;
    }

    private static function apply(mixed $step, string $html, Model $post, bool $hasBlocks): string
    {
        if ($step === 'blocks') {
            return Blocks::render($html, $post);
        }

        if ($step === 'shortcodes') {
            return method_exists($post, 'stripShortcodes') ? (string) $post->stripShortcodes($html) : $html;
        }

        if ($step === 'autop') {
            return $hasBlocks ? $html : Autop::apply($html);
        }

        if (is_string($step) && is_subclass_of($step, ContentStep::class)) {
            $step = Container::getInstance()->make($step);
        }

        if ($step instanceof ContentStep) {
            return $step->apply($html, $post);
        }

        if (is_callable($step) && ! is_string($step)) {
            return (string) $step($html, $post);
        }

        throw new InvalidArgumentException(sprintf(
            'Unknown content pipeline step %s: use "blocks", "shortcodes", "autop", a class implementing %s or a closure.',
            is_string($step) ? '"'.$step.'"' : get_debug_type($step),
            ContentStep::class
        ));
    }
}
