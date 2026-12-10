# Content and blocks

[Back to the docs index](../README.md)

`BlockParser` turns block markup (what the block editor saves in `post_content`) into a tree of `Block` objects, the same tree WordPress builds:

```php
use Stallyons\PressBridge\Blocks\BlockParser;

if (BlockParser::hasBlocks($post->post_content)) {
    foreach (BlockParser::parse($post->post_content) as $block) {
        $block->name;         // 'core/paragraph', or null for HTML between blocks
        $block->attrs;        // decoded JSON attributes ([] when none, null when invalid)
        $block->innerHTML;    // the block's own saved HTML
        $block->innerBlocks;  // nested Block objects
        $block->isDynamic();  // true for self-closing blocks with no saved HTML
    }
}
```

Malformed markup never throws: unclosed blocks end with the content, and comments that are not block delimiters stay part of the HTML.

## Rendering blocks

`Blocks::render()` turns block markup (or blocks from `BlockParser::parse()`) into the HTML WordPress saved for them. Reusable blocks are read from the database, on the given post's connection and table prefix:

```php
use Stallyons\PressBridge\Blocks\Blocks;

$html = Blocks::render($post->post_content, $post);
```

Dynamic blocks (such as `core/latest-posts`) have no saved HTML and render nothing until you register a renderer for them, by exact name or for a whole namespace. A renderer is a callable or a class implementing `BlockRenderer`; the `RenderContext` it receives gives the post and the block's default output:

```php
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\RenderContext;

Blocks::registerRenderer('core/latest-posts', App\Blocks\LatestPosts::class);

Blocks::registerRenderer('acf/*', function (Block $block, RenderContext $context): string {
    return view('blocks.'.substr($block->name, 4), $block->attrs['data'] ?? [])->render();
});
```

In Laravel you can also list renderers under `pressbridge.blocks.renderers`; one registered at runtime wins for the same name.

## Paragraphs for classic content

`Autop` formats classic (non-block) content the way WordPress does for display: a blank line starts a new paragraph, a single newline becomes `<br />`, block-level elements such as `<div>`, `<ul>` and `<table>` are not wrapped, and the contents of `<pre>` stay as written.

```php
use Stallyons\PressBridge\Content\Autop;

Autop::apply("First line\nSecond line\n\nNew paragraph");
// "<p>First line<br />\nSecond line</p>\n<p>New paragraph</p>\n"

Autop::apply($html, false); // paragraphs only, single newlines stay as they are
```
