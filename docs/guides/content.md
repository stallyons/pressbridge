---
title: Content and blocks
description: "Turn WordPress post content into HTML ready to display: render blocks, process shortcodes and add paragraphs to classic content."
---

# Content and blocks

[Back to the docs index](../index.md)

Since WordPress 5.0, `post_content` holds block markup: HTML wrapped in `<!-- wp:name {json} -->` comments. Older posts hold classic content, which WordPress turns into paragraphs only when it displays them. PressBridge gives you HTML ready to show for both, without running WordPress:

```php
echo $post->rendered_content;   // blocks rendered, shortcodes processed, paragraphs added to classic content
```

- [Rendered content](#rendered-content)
- [The content pipeline](#the-content-pipeline)
- [Parsing blocks](#parsing-blocks)
- [Rendering blocks](#rendering-blocks): [renderers](#renderers), [ACF blocks](#acf-blocks), [reusable blocks](#reusable-blocks), [dynamic core blocks](#dynamic-core-blocks), [synced pattern overrides](#synced-pattern-overrides), [render-time classes](#render-time-classes)
- [Paragraphs for classic content](#paragraphs-for-classic-content)
- [What PressBridge does not do](#what-pressbridge-does-not-do)

## Rendered content

`$post->rendered_content` runs `post_content` through the [content pipeline](#the-content-pipeline) and returns the HTML. It works on every post model: posts, pages, attachments and your own post types.

| You read | You get |
|---|---|
| `$post->post_content` | The raw column, block comments and all |
| `$post->content` | The raw column with shortcodes processed, as in Corcel (unchanged) |
| `$post->rendered_content` | HTML to display: blocks rendered, shortcodes processed, paragraphs for classic content |

- Empty or whitespace-only content gives `''`; a `null` `post_content` gives `null`.
- `post_content` is never changed.
- `rendered_content` is not in `$appends`, so `toArray()` and JSON never render posts. Ask for it when you want it: `$post->append('rendered_content')`, or `$posts->each->append('rendered_content')` for a collection.
- Reusable blocks are read from the database when the post is rendered (one query per referenced block, see [Reusable blocks](#reusable-blocks)); everything else runs in memory.

## The content pipeline

The pipeline is a list of steps, run in order. Each step gets the HTML the step before it produced. The default is:

```php
['blocks', 'shortcodes', 'autop']
```

| Step | What it does |
|---|---|
| `blocks` | Renders block markup with [`Blocks::render()`](#rendering-blocks). Content without blocks comes out unchanged. |
| `shortcodes` | Processes shortcodes with the post's handlers, the same ones `$post->content` uses (see [Shortcodes](posts.md#shortcodes)). |
| `autop` | Adds paragraphs and line breaks with [`Autop`](#paragraphs-for-classic-content). Skipped when the content has blocks. |

The `autop` skip looks at the original `post_content` (does it contain `<!-- wp:`?), so the order you choose doesn't change it. WordPress adds no paragraphs to block content either: text typed between blocks stays as it was saved.

**Shortcode output is not formatted.** When `autop` runs after `shortcodes` (the default), the output of each shortcode not enclosed by another one that has a handler (shortcodes nested in a handled one are protected as part of its output; a shortcode left as written, such as an old page-builder wrapper, doesn't count) is kept out of the paragraph step and put back afterwards, as WordPress never adds paragraphs inside shortcode output. Output that starts with a block-level tag, after any leading HTML comments, (`<div>`, `<figure>`, `<table>`...) stands in a paragraph slot of its own; inline output (`<span>`, a link, text) stays inside its paragraph. So a shortcode that renders a multi-line Blade view gets no `<br />` or `<p>` inside it. While the steps between `shortcodes` and `autop` run, the output is replaced by a placeholder, so put custom steps that need the shortcode output after `autop`.

**Reordering.** In Laravel, set `pressbridge.content.pipeline` in `config/pressbridge.php`. Without Laravel (or to override the config at runtime), call `Pipeline::useSteps()`; `Pipeline::useSteps(null)` goes back to the config, or to the default without Laravel:

```php
// config/pressbridge.php
'content' => [
    'pipeline' => ['blocks', 'autop', 'shortcodes'],
],
```

```php
use Stallyons\PressBridge\Content\Pipeline;

Pipeline::useSteps(['blocks', 'autop', 'shortcodes']);
Pipeline::steps();   // the steps in use
```

**WordPress's own order.** WordPress adds paragraphs *before* it runs shortcodes, then repairs the paragraphs around shortcodes that produced block-level HTML. PressBridge's default runs shortcodes first and keeps their output away from the paragraph step, so a shortcode that returns a `<div>` is left unwrapped. With `['blocks', 'autop', 'shortcodes']` you get WordPress's order, but without its paragraph repair: a shortcode alone on its line that returns a `<div>` ends up inside a `<p>`.

```php
Post::addShortcode('box', fn ($s) => '<div class="box">'.$s->getContent().'</div>');
// post_content: "[box]Boxed[/box]\n\nAfter the box."

// ['shortcodes', 'autop'] (the default order)
"<div class=\"box\">Boxed</div>\n<p>After the box.</p>\n"

// ['autop', 'shortcodes']
"<p><div class=\"box\">Boxed</div></p>\n<p>After the box.</p>\n"
```

**Custom steps.** A step can also be a class implementing `ContentStep` (resolved through the container in Laravel), an instance of one, or a closure taking the HTML and the post:

```php
use Illuminate\Database\Eloquent\Model;
use Stallyons\PressBridge\Content\ContentStep;

final class LazyImages implements ContentStep
{
    public function apply(string $html, Model $post): string
    {
        return str_replace('<img ', '<img loading="lazy" ', $html);
    }
}

Pipeline::useSteps([
    'blocks',
    'shortcodes',
    'autop',
    LazyImages::class,
    fn (string $html, Model $post): string => '<article id="post-'.$post->ID.'">'.$html.'</article>',
]);
```

In `config/pressbridge.php`, prefer classes to closures: `php artisan config:cache` can't store closures.

Steps set with `Pipeline::useSteps()` and renderers registered with `Blocks::registerRenderer()` are process-wide. Register them once at boot (in a service provider), not per request: under Octane or in queue workers the process serves many requests, and a step set for one would apply to the next.

An unknown step name, a class that doesn't implement `ContentStep`, or a function name such as `'strtoupper'` throws `InvalidArgumentException` naming the step when a post is rendered. So does a `content.pipeline` config value that isn't an array.

## Parsing blocks

`BlockParser` turns block markup into a tree of `Block` objects, the same tree WordPress builds:

```php
use Stallyons\PressBridge\Blocks\BlockParser;

if (BlockParser::hasBlocks($post->post_content)) {
    foreach (BlockParser::parse($post->post_content) as $block) {
        $block->name;          // 'core/paragraph', or null for HTML between blocks
        $block->attrs;         // decoded JSON attributes ([] when none, null when invalid)
        $block->innerHTML;     // the block's own saved HTML
        $block->innerBlocks;   // nested Block objects
        $block->innerContent;  // HTML chunks, with null where each inner block goes
        $block->isDynamic();   // true for blocks with a name, no inner blocks and no saved HTML
        $block->toArray();     // the keys WordPress uses: blockName, attrs, innerBlocks, innerHTML, innerContent
    }
}
```

- A name without a namespace is a core block: `<!-- wp:paragraph -->` gives `core/paragraph`.
- Text and HTML between blocks become freeform blocks, with a `null` name.
- `attrs` is `[]` when the comment has no attributes and `null` when its JSON is invalid, as WordPress records it.
- `hasBlocks()` only looks for the text `<!-- wp:`. A comment written as `<!--wp:paragraph-->` doesn't count.
- The attributes end at the first `} -->`. A plain `-->` inside an attribute string is fine, but a string that contains `} -->` cuts the JSON short (so `attrs` is `null`) and the rest of the comment becomes the block's HTML. When it saves, the block editor escapes `--` as `\u002d\u002d` inside attribute strings (and `<`, `>` and `&` the same way), so this only happens in hand-written markup.
- Malformed markup never throws, and degrades as WordPress records it:
  - unclosed blocks end with the content;
  - a closing comment closes the innermost open block, whatever name it carries; attributes on a closing comment are ignored;
  - a closing comment outside any block ends block parsing: from there on, the rest of the content is HTML, later block comments included;
  - comments that are not block delimiters stay part of the HTML.

## Rendering blocks

`Blocks::render()` turns block markup (or blocks from `BlockParser::parse()`) into HTML. The `blocks` pipeline step calls it for you; call it yourself to render something other than a whole post:

```php
use Stallyons\PressBridge\Blocks\Blocks;

$html = Blocks::render($post->post_content, $post);
$html = Blocks::render(BlockParser::parse($markup));   // without a post: the default connection
```

For each block, in order:

1. A [renderer](#renderers) you registered for its name renders it.
2. A [reusable block](#reusable-blocks) renders the block it points to.
3. HTML between blocks is kept as written.
4. A shortcode block (`core/shortcode`) renders its text with [paragraphs](#paragraphs-for-classic-content) added, as WordPress does. The shortcodes in it are left for the `shortcodes` pipeline step.
5. A [dynamic block](#dynamic-core-blocks) without a renderer renders nothing.
6. Any other block renders its saved HTML, with its inner blocks rendered in place.

Static blocks (paragraphs, headings, lists, quotes, code, separators, HTML blocks) come out as the HTML the editor saved, byte for byte, without the block comments.

Rendering goes 512 blocks deep. A block nested deeper renders its saved HTML (its inner blocks' saved HTML included, block comments removed) without renderers, so even absurdly deep markup renders quickly and safely.

### Renderers

Register a renderer for one block name, or for a whole namespace with `namespace/*`. The exact name wins over the namespace, whatever the order you registered them in. Registering a name again replaces its renderer.

A renderer is a closure, an invokable object, an `[$object, 'method']` array or a `'Class::method'` string taking `(Block $block, RenderContext $context)`, or the name of a class implementing `BlockRenderer`, built through the container in Laravel (so its constructor can ask for services):

```php
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\BlockRenderer;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Blocks\RenderContext;
use Stallyons\PressBridge\Model\Post;

final class LatestPosts implements BlockRenderer
{
    public function render(Block $block, RenderContext $context): string
    {
        $posts = Post::published()->type('post')->newest()->take($block->attrs['postsToShow'] ?? 5)->get();

        return view('blocks.latest-posts', ['posts' => $posts])->render();
    }
}

Blocks::registerRenderer('core/latest-posts', LatestPosts::class);
Blocks::registerRenderer('my-plugin/*', fn (Block $block, RenderContext $context): string => '');
```

The `RenderContext` gives the renderer:

- `post()`: the model being rendered, or `null` when `Blocks::render()` got none;
- `renderInner($block)`: the block's default output, its saved HTML with its inner blocks rendered;
- `render($block)`: any block rendered with the same rules, registered renderers included.

**Config or runtime.** In Laravel, list renderers under `pressbridge.blocks.renderers`. Renderers registered with `Blocks::registerRenderer()` win over the config for the same name, and `Blocks::forgetRenderers()` forgets the runtime ones (handy in tests):

```php
// config/pressbridge.php
'blocks' => [
    'renderers' => [
        'core/latest-posts' => App\Blocks\LatestPosts::class,
        'acf/*' => App\Blocks\AcfBlocks::class,
    ],
],
```

Any other renderer throws `InvalidArgumentException` naming the block, a plain function name such as `'strtoupper'` included. In the config, prefer class names to closures: `php artisan config:cache` can't store closures. Register runtime renderers once at boot (see [the content pipeline](#the-content-pipeline)).

### ACF blocks

ACF blocks have no saved HTML: the editor stores their field values in the block comment, under `attrs['data']`. Each field appears twice, as its name with the value, and as `_name` with the field key that identifies its definition:

```html
<!-- wp:acf/testimonial {"name":"acf/testimonial","data":{"quote":"PressBridge saved us a week.","_quote":"field_6650a1b2c3d4e","author":"Jane Doe","_author":"field_6650a1b2c3d4f"},"mode":"preview"} /-->
```

Register one renderer for the whole `acf/*` namespace and send each block to a Blade view named after it:

```php
namespace App\Blocks;

use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\BlockRenderer;
use Stallyons\PressBridge\Blocks\RenderContext;

final class AcfBlocks implements BlockRenderer
{
    public function render(Block $block, RenderContext $context): string
    {
        $data = $block->attrs['data'] ?? [];
        $fields = [];

        foreach ($data as $name => $value) {
            if (! str_starts_with((string) $name, '_')) {
                $fields[$name] = $value;   // "quote" => "PressBridge saved us a week."
            }
        }

        // acf/testimonial renders resources/views/blocks/testimonial.blade.php
        $view = 'blocks.'.substr((string) $block->name, strlen('acf/'));

        return view()->exists($view)
            ? view($view, ['fields' => $fields, 'block' => $block, 'post' => $context->post()])->render()
            : '';
    }
}
```

```blade
{{-- resources/views/blocks/testimonial.blade.php --}}
<blockquote class="testimonial">
    <p>{{ $fields['quote'] ?? '' }}</p>
    <cite>{{ $fields['author'] ?? '' }}</cite>
</blockquote>
```

The values are as the editor stored them, not typed: an image field holds the attachment ID (`Attachment::find($fields['photo'])`), a true/false field `"1"` or `"0"`. ACF Pro fields such as repeaters store their rows in flattened keys (`items_0_title`).

To pair a value with its field definition (its label or type), look the `_name` key up among the `acf-field` posts, which store the key in `post_name` and the label in `post_title`:

```php
$key = $data['_quote'] ?? null;                                                       // "field_6650a1b2c3d4e"
$label = Post::type('acf-field')->where('post_name', $key)->value('post_title');      // "Quote"
```

Fields defined only in local JSON or PHP have no `acf-field` post; read their definitions from your `acf-json` files.

### Reusable blocks

A reusable block (a synced pattern, `<!-- wp:block {"ref":37} /-->`) renders the content of the `wp_block` post it points to:

- The `wp_block` post is read on the rendered post's connection and table prefix, or on the default connection when `Blocks::render()` got no post.
- Only a published `wp_block` without a password renders. A draft, private, trashed or password-protected one renders nothing, which is what WordPress shows a visitor. PressBridge has no logged-in user, so private reusable blocks never render; register your own `core/block` renderer if you need them.
- Each referenced block is read once per render: a block used three times in a post costs one query. The next render reads it again, so edits show up at once.
- A reference to a missing post, or to a post that isn't a `wp_block`, renders nothing.
- A reusable block that includes itself, directly or through others, renders nothing at the repeat, and nesting stops after 10 levels. Rendering never loops. Rendering a `wp_block` post itself (`Blocks::render($block->post_content, $block)`) counts it as already being rendered.

### Dynamic core blocks

Some core blocks have no saved HTML because WordPress builds them on every page view: latest posts, navigation, query loops, archives and so on. PressBridge never runs WordPress code, so these render as `''` until you register a renderer for them. In Laravel, each unrendered block name is also logged once per render, at debug level:

```text
PressBridge: no renderer for block core/latest-posts
```

A block counts as dynamic when it has a name, no inner blocks and no saved HTML (only whitespace). A block whose saved HTML WordPress replaces at render time (for example a group's layout wrapper) renders its saved HTML.

### Synced pattern overrides

WordPress 6.6 lets a synced pattern override some of its content per use; the overrides are stored in the `content` attribute of the `core/block` comment. PressBridge doesn't apply them: it renders the pattern's own content, and logs once per render, at debug level:

```text
PressBridge: synced pattern overrides are not applied for block core/block (ref 7)
```

If you need the overrides, register your own `core/block` renderer.

### Render-time classes

PressBridge outputs the HTML the editor saved. WordPress 7.x adds some classes only when it renders a page, such as `wp-block-paragraph` on paragraphs and layout classes on quotes and groups, so they are missing from PressBridge's output. If your CSS needs one, add it with a renderer:

```php
Blocks::registerRenderer('core/paragraph', function (Block $block, RenderContext $context): string {
    $html = $context->renderInner($block);

    // Add the class to the first <p>, next to any class it already has.
    return preg_match('/<p\b[^>]*\sclass="/', $html) === 1
        ? (string) preg_replace('/(<p\b[^>]*\sclass=")/', '$1wp-block-paragraph ', $html, 1)
        : (string) preg_replace('/<p\b/', '<p class="wp-block-paragraph"', $html, 1);
});

// <p>Plain.</p>                              → <p class="wp-block-paragraph">Plain.</p>
// <p class="has-text-align-center">Centred.</p> → <p class="wp-block-paragraph has-text-align-center">Centred.</p>
```

## Paragraphs for classic content

`Autop` formats classic (non-block) content the way WordPress does for display: a blank line starts a new paragraph, a single newline becomes `<br />`, block-level elements such as `<div>`, `<ul>` and `<table>` are not wrapped, and the contents of `<pre>` stay as written. Inside `<script>`, `<style>`, `<svg>` and `<math>` single newlines stay as they are. It matches WordPress's output byte for byte on 49 recorded samples, Windows line endings included.

```php
use Stallyons\PressBridge\Content\Autop;

Autop::apply("First line\nSecond line\n\nNew paragraph");
// "<p>First line<br />\nSecond line</p>\n<p>New paragraph</p>\n"

Autop::apply($html, false); // paragraphs only, single newlines stay as they are
```

The `autop` pipeline step uses it for classic posts only. It follows WordPress, limits included:

- A blank line inside `<script>` or `<style>` still splits paragraphs, so the code gets `</p>` and `<p>` in it; WordPress does the same. Keep blank lines out of inline scripts and styles in classic content.
- A blank line *inside* an element such as `<section>`, `<li>` or `<td>` gives paragraphs that are not closed properly, exactly as WordPress prints them:

```php
Autop::apply("<section>Para A\n\nPara B</section>");
// "<section>Para A</p>\n<p>Para B</section>\n"

Autop::apply("<ul>\n<li>Item A\n\nItem B</li>\n</ul>");
// "<ul>\n<li>Item A\n<p>Item B</li>\n</ul>\n"
```

Browsers cope with this markup. If you want clean HTML, avoid blank lines inside those elements, or run your own step after `autop`.

## What PressBridge does not do

PressBridge reads the database only; it never loads WordPress. So:

- No WordPress hooks, filters or render callbacks: plugins that change content when WordPress displays it (through `the_content` or `render_block`) have no effect here. Write a [renderer](#renderers) or a [custom step](#the-content-pipeline) for what you need.
- No core dynamic blocks out of the box; they [render empty](#dynamic-core-blocks) until you register a renderer.
- No [synced pattern overrides](#synced-pattern-overrides) and no `core/pattern` blocks (theme patterns are files, not database rows).
- No [render-time classes](#render-time-classes), block supports CSS, block styles, layout or global styles.
- No other display filters: no smart quotes, smilies, oEmbed or responsive image attributes. Instead of WordPress's paragraph repair around shortcodes, the default pipeline keeps shortcode output away from the paragraph step.
- No block validation, deprecations or writing blocks back to markup.
