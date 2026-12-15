<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Blocks;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Content\Autop;
use Stallyons\PressBridge\Model as PressBridgeModel;
use Stallyons\PressBridge\Model\Post;
use Throwable;

/**
 * One Blocks::render() call, as a renderer sees it: the model being
 * rendered, and the default rendering of a block and its inner blocks.
 */
final class RenderContext
{
    /** How deep reusable blocks may nest inside each other. */
    private const MAX_REUSABLE_DEPTH = 10;

    /** How deep blocks render; deeper ones give their saved HTML. */
    private const MAX_DEPTH = 512;

    /** How many blocks deep the current render is. */
    private int $depth = 0;

    /** @var array<string, callable|string> */
    private array $renderers;

    /** @var list<int> the reusable blocks being rendered, outermost first */
    private array $reusable = [];

    /** @var array<int, Post|null> wp_block posts loaded in this call, null when missing */
    private array $loaded = [];

    /** @var array<string, true> block names already logged in this call */
    private array $logged = [];

    /**
     * @internal created by Blocks::render()
     *
     * @param  array<string, callable|string>  $renderers
     */
    public function __construct(private ?Model $post, array $renderers)
    {
        $this->renderers = $renderers;

        // Rendering a wp_block post itself: a reference to it inside is a cycle.
        if ($post !== null && $post->getAttribute('post_type') === 'wp_block') {
            $id = self::ref($post->getAttribute('ID'));

            if ($id !== null) {
                $this->reusable[] = $id;
            }
        }
    }

    /**
     * The model being rendered, or null when none was given.
     */
    public function post(): ?Model
    {
        return $this->post;
    }

    /**
     * An ACF block's fields, typed as post fields are: `$context->acf($block)->members`.
     * Definitions and linked objects are read on the rendered post's
     * connection (the default one when none was given).
     */
    public function acf(Block $block): AdvancedCustomFields
    {
        return AdvancedCustomFields::forBlock($block, $this->post());
    }

    /**
     * A block's HTML, with the same rules Blocks::render() applies
     * (registered renderers included).
     */
    public function render(Block $block): string
    {
        if ($this->depth >= self::MAX_DEPTH) {
            return self::savedHtml($block);
        }

        $this->depth++;

        try {
            return $this->renderBlock($block);
        } finally {
            $this->depth--;
        }
    }

    private function renderBlock(Block $block): string
    {
        $renderer = $this->renderer($block->name);

        if ($renderer !== null) {
            return (string) $renderer($block, $this);
        }

        if ($block->name === 'core/block') {
            $ref = self::ref($block->attrs['ref'] ?? null);

            if ($ref !== null) {
                return $this->reusable($block, $ref);
            }
        }

        if ($block->name === null) {
            return $block->innerHTML;
        }

        if ($block->name === 'core/shortcode') {
            // WordPress adds paragraphs to a shortcode block's text (sample
            // "shortcode-block"); the shortcodes themselves are left for the
            // pipeline's shortcodes step.
            return Autop::apply($block->innerHTML);
        }

        if ($block->isDynamic()) {
            $this->debug($block->name, 'PressBridge: no renderer for block '.$block->name);

            return '';
        }

        return $this->renderInner($block);
    }

    /**
     * The block's saved HTML with each inner block rendered in its place:
     * what a static block renders as.
     */
    public function renderInner(Block $block): string
    {
        $html = '';
        $index = 0;

        foreach ($block->innerContent as $chunk) {
            if ($chunk !== null) {
                $html .= $chunk;

                continue;
            }

            $inner = $block->innerBlocks[$index++] ?? null;

            if ($inner !== null) {
                $html .= $this->render($inner);
            }
        }

        return $html;
    }

    /**
     * The block's saved HTML with its inner blocks' saved HTML in place,
     * built without recursion, so any depth is safe.
     */
    private static function savedHtml(Block $block): string
    {
        $html = '';
        /** @var list<array{Block, int, int}> $stack block, next chunk, next inner block */
        $stack = [[$block, 0, 0]];

        while ($stack !== []) {
            $level = count($stack) - 1;
            [$current, $chunk, $inner] = $stack[$level];

            if ($chunk >= count($current->innerContent)) {
                array_pop($stack);

                continue;
            }

            $stack[$level][1] = $chunk + 1;
            $piece = $current->innerContent[$chunk];

            if ($piece !== null) {
                $html .= $piece;

                continue;
            }

            $stack[$level][2] = $inner + 1;

            if (isset($current->innerBlocks[$inner])) {
                $stack[] = [$current->innerBlocks[$inner], 0, 0];
            }
        }

        return $html;
    }

    /**
     * The renderer for a block name: the exact name, then its namespace.
     */
    private function renderer(?string $name): ?callable
    {
        if ($name === null) {
            return null;
        }

        $namespace = strstr($name, '/', true);
        $key = isset($this->renderers[$name]) || $namespace === false ? $name : $namespace.'/*';

        if (! isset($this->renderers[$key])) {
            return null;
        }

        $renderer = $this->renderers[$key];

        if (is_string($renderer) && is_subclass_of($renderer, BlockRenderer::class)) {
            $instance = Container::getInstance()->make($renderer);

            if (! $instance instanceof BlockRenderer) {
                throw new InvalidArgumentException(sprintf(
                    'The renderer for block "%s" resolved to %s, which does not implement %s.',
                    $key,
                    get_debug_type($instance),
                    BlockRenderer::class
                ));
            }

            $renderer = [$instance, 'render'];
            $this->renderers[$key] = $renderer;
        }

        return is_callable($renderer) ? $renderer : null;
    }

    /**
     * The referenced wp_block post's content, rendered; '' when the post is
     * missing, not published or password-protected, or the reference
     * repeats one being rendered or nests too deep.
     */
    private function reusable(Block $block, int $ref): string
    {
        if (in_array($ref, $this->reusable, true) || count($this->reusable) >= self::MAX_REUSABLE_DEPTH) {
            return '';
        }

        if (isset($block->attrs['content'])) {
            $this->debug('core/block', 'PressBridge: synced pattern overrides are not applied for block core/block (ref '.$ref.')');
        }

        $source = $this->reusablePost($ref);

        if ($source === null) {
            return '';
        }

        $this->reusable[] = $ref;

        try {
            $html = '';

            foreach (BlockParser::parse((string) $source->getAttribute('post_content')) as $inner) {
                $html .= $this->render($inner);
            }

            return $html;
        } finally {
            array_pop($this->reusable);
        }
    }

    /**
     * The wp_block post, read on the rendered post's connection and table
     * prefix (the default connection without a post). Only a published
     * block without a password (post_password "" or "0", which WordPress
     * treats as none) counts: WordPress shows a visitor nothing
     * for a draft, private, trashed or password-protected one (samples
     * "reusable-draft-post", "reusable-private-post", "reusable-trash-post",
     * "reusable-password-post"). Each reference is read once per render
     * call, missing ones included.
     */
    private function reusablePost(int $ref): ?Post
    {
        if (array_key_exists($ref, $this->loaded)) {
            return $this->loaded[$ref];
        }

        $query = new Post;

        if ($this->post !== null) {
            $query->setConnection($this->post->getConnectionName());

            if ($this->post instanceof PressBridgeModel) {
                $query->setTablePrefix($this->post->getTablePrefix());
            }
        }

        $found = $query->newQuery()
            ->where('ID', $ref)
            ->where('post_type', 'wp_block')
            ->where('post_status', 'publish')
            // WordPress treats a stored "0" as no password.
            ->whereIn('post_password', ['', '0'])
            ->first();

        return $this->loaded[$ref] = $found instanceof Post ? $found : null;
    }

    /**
     * A positive integer reference, or null.
     */
    private static function ref(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/\A\d+\z/', $value) === 1) {
            $ref = filter_var($value, FILTER_VALIDATE_INT);

            return is_int($ref) && $ref > 0 ? $ref : null;
        }

        return null;
    }

    /**
     * Logs a debug line once per block name in this render call, when the
     * Laravel log facade is available.
     */
    private function debug(string $name, string $message): void
    {
        if (isset($this->logged[$name])) {
            return;
        }

        $this->logged[$name] = true;

        try {
            if (Log::getFacadeRoot() === null) {
                return;
            }

            Log::debug($message);
        } catch (Throwable) {
            // No logger bound: rendering goes on without the line.
        }
    }
}
