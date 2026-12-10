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
 * Named steps: `blocks` renders block markup (skipped for content without
 * blocks), `shortcodes` processes shortcodes with the post's handlers, and
 * `autop` adds paragraphs (skipped for block content, as WordPress does).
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
        $html = $content;

        foreach (self::steps() as $step) {
            $html = self::apply($step, $html, $post, $hasBlocks);
        }

        return $html;
    }

    private static function apply(mixed $step, string $html, Model $post, bool $hasBlocks): string
    {
        if ($step === 'blocks') {
            return $hasBlocks ? Blocks::render($html, $post) : $html;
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
