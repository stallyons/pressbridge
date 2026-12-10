<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Blocks;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Stallyons\PressBridge\Support\ContainerConfig;

/**
 * Renders block content to HTML, and keeps the block renderers the app
 * registers.
 *
 * For each block, in order: a registered renderer (exact name, then
 * `namespace/*`); a reusable block (`core/block` with a `ref`) renders the
 * referenced `wp_block` post's content when that post is published and has
 * no password, and nothing otherwise; HTML between blocks is kept as is; a
 * shortcode block (`core/shortcode`) renders its text with paragraphs
 * added; a dynamic block without a renderer renders nothing; any other
 * block renders its saved HTML with its inner blocks rendered. Blocks
 * nested deeper than 512 levels render their saved HTML.
 */
final class Blocks
{
    /** @var array<string, callable|string> */
    private static array $renderers = [];

    /**
     * Registers the renderer for a block name (`core/latest-posts`) or a
     * whole namespace (`acf/*`), replacing any earlier one. A renderer is a
     * closure, invokable object, `[object, 'method']` array or
     * `"Class::method"` string taking (Block $block, RenderContext $context),
     * or the name of a class implementing BlockRenderer, resolved through the
     * container. Plain function names are refused.
     *
     * Renderers are process-wide: register them once at boot (in a service
     * provider), not per request, so long-running workers stay predictable.
     *
     * @throws InvalidArgumentException when the name is empty or the renderer is none of these
     */
    public static function registerRenderer(string $name, callable|string $renderer): void
    {
        self::$renderers[self::checkName($name)] = self::checkRenderer($name, $renderer);
    }

    /**
     * Forgets the renderers registered at runtime.
     */
    public static function forgetRenderers(): void
    {
        self::$renderers = [];
    }

    /**
     * Renders block content (a string, or blocks from BlockParser::parse())
     * to HTML. $post is the model being rendered: renderers see it, and
     * reusable blocks are read from its connection and table prefix.
     *
     * @param  list<Block>|string  $blocksOrContent
     *
     * @throws InvalidArgumentException when a configured renderer is invalid
     */
    public static function render(array|string $blocksOrContent, ?Model $post = null): string
    {
        $blocks = is_string($blocksOrContent) ? BlockParser::parse($blocksOrContent) : $blocksOrContent;
        $context = new RenderContext($post, self::renderers());
        $html = '';

        foreach ($blocks as $block) {
            $html .= $context->render($block);
        }

        return $html;
    }

    /**
     * The configured renderers, overridden by the runtime ones.
     *
     * @return array<string, callable|string>
     */
    private static function renderers(): array
    {
        $configured = ContainerConfig::repository()?->get('pressbridge.blocks.renderers');

        if ($configured === null) {
            return self::$renderers;
        }

        if (! is_array($configured)) {
            throw new InvalidArgumentException(sprintf(
                'pressbridge.blocks.renderers must be an array of block names to renderers; got %s.',
                get_debug_type($configured)
            ));
        }

        $renderers = [];

        foreach ($configured as $name => $renderer) {
            $name = self::checkName((string) $name);

            if (! is_callable($renderer) && ! is_string($renderer)) {
                throw new InvalidArgumentException(sprintf(
                    'Unknown renderer for block "%s", %s: use a class implementing %s, a "Class::method" string or a closure.',
                    $name,
                    get_debug_type($renderer),
                    BlockRenderer::class
                ));
            }

            $renderers[$name] = self::checkRenderer($name, $renderer);
        }

        return array_merge($renderers, self::$renderers);
    }

    private static function checkName(string $name): string
    {
        if (trim($name) === '') {
            throw new InvalidArgumentException('A block renderer needs a block name such as "core/latest-posts" or "acf/*".');
        }

        return $name;
    }

    /**
     * A string renderer must name a BlockRenderer class or a static method
     * (`Class::method`); a plain function name is refused, as in the content
     * pipeline.
     */
    private static function checkRenderer(string $name, callable|string $renderer): callable|string
    {
        if (! is_string($renderer)
            || is_subclass_of($renderer, BlockRenderer::class)
            || (str_contains($renderer, '::') && is_callable($renderer))) {
            return $renderer;
        }

        throw new InvalidArgumentException(sprintf(
            'Unknown renderer for block "%s", "%s": use a class implementing %s, a "Class::method" string or a closure.',
            $name,
            $renderer,
            BlockRenderer::class
        ));
    }
}
