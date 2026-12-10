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
