---
title: Posts
description: Read, find, write and password-check WordPress posts and pages, and render their shortcodes, with PressBridge.
---

# Posts

[Back to the docs index](../index.md)

Read posts with the scopes you know from Corcel, write them the way WordPress writes them, and render their shortcodes.

## Reading posts

```php
use Stallyons\PressBridge\Model\Post;

$posts = Post::published()->type('post')->newest()->paginate(10);

foreach ($posts as $post) {
    echo $post->title;
    echo $post->thumbnail?->size('medium')?->url;
    echo $post->meta->subtitle;
}
```

The date columns (`post_date`, `post_date_gmt`, `post_modified`, `post_modified_gmt`) use the `WordPressDate` cast (`Stallyons\PressBridge\Casts\WordPressDate`): they read as `Carbon` in the app's timezone, or `null` for WordPress's "no date" value `0000-00-00 00:00:00`, and are written as `Y-m-d H:i:s`. Put it in `$casts` for other WordPress date columns in your own models.

## Scopes

```php
Post::published()->get();                       // post_status = 'publish'
Post::publishedIncludingOverdue()->get();       // also scheduled posts whose date has passed
Post::status('draft')->get();
Post::type('page')->get();                      // also typeIn(['post', 'page'])
Post::slug('hello-world')->first();
Post::parent(12)->get();                        // by post_parent
Post::taxonomy('category', ['news', 'sport'])->get(); // by term slug
Post::search('laravel wordpress')->get();       // title, excerpt or content holds any of the words
Post::newest()->get();                          // also oldest()
```

The category and author filters (`inCategories()`, `byAuthors()`...) are in [Taxonomies](taxonomies.md#category-trees-term-queries-and-post-filters), and the meta queries in [Meta](meta.md).

## Finding a page by path

`findByPath()` turns a URL path into the page WordPress would serve for it, or `null`:

```php
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;

$page = Page::findByPath('about/team');           // the "team" page under the top-level "about" page
$page = Page::published()->findByPath('about');   // scopes chained before it narrow the result
$post = Post::findByPath('hello-world', 'post');  // another post type: pass it as the second argument
```

It follows what WordPress does with the same path:

- The walk starts at a top-level page, and each segment must be a child of the page before it. `team` on its own, or `other/team`, finds nothing when "team" lives under "about". Pages that share a slug are told apart by their parents.
- Slashes at the start and end are ignored (`/about/team/`), but an empty segment in the middle (`about//team`) finds nothing. Neither does a path of more than 64 segments.
- Letters match in any case (`About/TEAM` finds `about/team`). Non-Latin slugs are stored percent-encoded, and the raw form (`صفحة`) and the upper- and lowercase encoded forms all find the page. Accents are not folded: WordPress stores `café` as `cafe`, so only `cafe` finds it.
- There is no status filter: drafts, private, trashed and auto-draft pages are found. A page trashed in the WordPress admin has its slug renamed to `<slug>__trashed`, so its old path no longer finds it.
- The post type is the second argument when given (a string or a list), otherwise the class's own type (`Page`: `page`), otherwise `page`. `type()` called earlier is not read. On a class with a fixed type, asking for another type throws `InvalidArgumentException`: use `Post::findByPath($path, 'post')`, not `Page::findByPath($path, 'post')`.

Scopes (your model's global scopes too) and columns chained before it apply to the page the path leads to, not to its parents; a limit or offset is ignored: `Page::published()->findByPath('shop/cart')` finds a published "cart" page under a draft "shop" page, and finds nothing when "cart" itself is a draft. It runs two queries (one to walk the path, one to load the page), plus any eager loads, on the model's connection and table prefix. If one path leads to several posts (data written outside WordPress), the lowest ID that passes the scopes wins.

## Excerpts

`$post->excerpt()` gives the excerpt WordPress shows for a post. `$post->excerpt` (the property) still reads the raw `post_excerpt` column, as in Corcel.

```php
$post->excerpt();                 // up to 55 words, then " [&hellip;]"
$post->excerpt(20);               // up to 20 words
$post->excerpt(20, '&hellip;');   // another "more" string
$post->excerpt;                   // the post_excerpt column, unchanged
```

- A password-protected post (see [Password-protected posts](#password-protected-posts) for how that is decided) gives `''`, with or without a manual excerpt. WordPress shows a translated placeholder sentence there instead; print your own if you want one. As with `hasPassword()`, a saved post loaded without the `post_password` column throws a `LogicException`.
- A manual excerpt (a non-empty `post_excerpt`) is returned exactly as written: not cut, not stripped of HTML.
- Otherwise the excerpt is made from `post_content`. Only the first page of a multi-page post (the text before the first `<!--nextpage-->`, classic or Page Break block) is used, even when it is shorter than the word limit, and only the text before a `<!--more-->` tag. Bytes that are not valid UTF-8 are replaced first (with mbstring's substitute character), so legacy content never throws. HTML tags are removed (the contents of `<script>` and `<style>` too), and entities such as `&amp;` and `&nbsp;` stay as written. The text is cut to the number of words you ask for, and the "more" string is added only when words were cut; content with no text left gives `''`.
- Words are separated by spaces, tabs and line breaks, so a multibyte character is never cut in half and `&nbsp;` does not split a word. Languages written without spaces between words count a whole run of text as one word.
- Blocks: the text of paragraphs, headings, quotes (with their citation), pullquotes, tables, preformatted text, verse, Media & Text and Custom HTML blocks is kept, including inside groups and columns. Every other block is dropped with everything inside it: lists, code, buttons, details, covers, images (captions too), separators, spacers, dynamic blocks such as Latest Posts, Shortcode blocks (even when the shortcode is unknown) and block types from plugins or themes. This matches what WordPress does for each of these blocks. As in WordPress, text in neighbouring tags with no space between them runs together: a table row reads `Cell oneCell two`.
- Shortcodes are removed, never run, together with the text they enclose, when they are registered: the ones you have handlers for (see [Shortcodes](#shortcodes)), plus WordPress's own `audio`, `caption`, `embed`, `gallery`, `playlist`, `video` and `wp_caption`. A shortcode with no handler stays in the excerpt as written. **The catch:** a shortcode that only a WordPress plugin knows about (a form or slider plugin, for example) is removed by WordPress but stays in a PressBridge excerpt, unless you register a handler for it in PressBridge.
- It is a fixed process: it ignores the `content.pipeline` config and the block renderers you register, so the same post always gives the same excerpt. It does not run WordPress filters, so a plugin that changes excerpts on the site is not reflected, and neither are WordPress's display filters: straight quotes and dashes are not turned into typographic ones.
- `$words` below 1 throws `InvalidArgumentException`.
- Each call parses the post again. For long listings of posts with heavy content (many blocks or shortcodes), cache the excerpts, for example with `Cache::remember()` keyed on the post ID and `post_modified`.
- Limits:
  - A kept block that holds a dropped one keeps only its own text: an image inside a quote, for example, gives the quote's text and no caption. WordPress was not recorded for this case.
  - A shortcode escaped with double brackets (`[[gallery]]`) is not unescaped: it is treated like any other bracketed text. `$post->content` behaves the same way.
  - Content that mentions none of the registered shortcode names is never parsed for shortcodes, so it stays fast however many brackets it has. Content packed with registered shortcodes is slower, because parsing time grows with the square of their number: about 0.6 s for 16 KB of back-to-back registered shortcodes and about 8 s for 64 KB. `$post->content` has the same cost.

Every recorded sample matches WordPress 7.1.5 exactly; none is marked as differing.

## Password-protected posts

WordPress stores a post's password in plain text in `post_password`. Check what a visitor typed against it:

```php
if ($post->hasPassword() && ! $post->checkPassword($request->string('password')->toString())) {
    abort(403);
}
```

- `hasPassword()` gives the answer WordPress gives: true when `post_password` holds a password. A stored `"0"` is no password, as WordPress treats it, so that post is shown to everyone.
- `checkPassword($plain)` compares in constant time and is case-sensitive, with no trimming. It returns `false` for a post without a password, whatever you pass, so call `hasPassword()` first to decide whether to ask at all.
- A saved post loaded without the column (`Post::select('ID', 'post_content')->find($id)`) makes both methods throw a `LogicException` instead of passing as unprotected: select `post_password` too.
- To set a password, use `Post::compose($post)->password('...')->save()` or `$post->post_password = '...'`. `post_password` is not mass assignable, as in Corcel.
- Serializing a post (`toArray()`, `toJson()`, returning it from a route) includes `post_password` and the full content, protected or not. In a public API, hide them with `$post->makeHidden(['post_password', 'post_content', 'content'])`, or leave protected posts out by filtering on `hasPassword()`.
- WordPress's `wp-postpass_` cookie is neither read nor set: remembering a visitor who entered the password (in your session, for example) is up to your app.

## Post types

`Page` reads pages and `Attachment` reads attachments. Give a custom post type its own class by setting `$postType`, and register it so that `Post` queries return it too:

```php
class Video extends Post
{
    protected $postType = 'video';
}

Video::published()->get();                      // only video rows
Post::registerPostType('video', Video::class);  // or 'post_types' => ['video' => Video::class] in config/pressbridge.php
```

Attribute aliases such as `title` (for `post_title`) come from the `Aliases` trait. Add your own in a `protected static $aliases` array (`['headline' => 'post_title']`) or with `Video::addAlias('headline', 'post_title')`; subclasses inherit them.

## Creating and updating posts

`Post::compose()` returns a `PostComposer`, which writes a post the way WordPress would, with its terms, featured image and meta, in one call:

```php
$post = Post::compose()
    ->title('Hello')->content('<p>Body</p>')->author($userId)
    ->publishAt(now()->addDay())
    ->terms('category', ['News'])->terms('post_tag', ['laravel'], create: true)
    ->featuredImage($attachmentId)
    ->meta(['subtitle' => 'Hi'])
    ->save();

Post::compose($post)->status('publish')->publishAt(now())->save(); // edit a saved post
Page::compose()->title('About')->status('publish')->save();       // a page (any Post subclass keeps its type)
```

- Setters: `title()`, `content()`, `excerpt()`, `slug()`, `author()` (a saved user model or an ID), `status()`, `publishAt()`, `parent()` (a saved post or an ID), `menuOrder()`, `password()`, `commentStatus()` / `pingStatus()` (`open` or `closed`), `with([...])` for any other column or alias, `terms($taxonomy, $terms, create: false)` (as `syncTerms()`; a second call for the same taxonomy replaces the first), `featuredImage($attachmentOrId)` (`null` removes it) and `meta([...])`. Nothing is written until `save()`, which returns the post.
- A new post gets every column WordPress fills: empty strings and zeros, `comment_status` / `ping_status` from the site's Discussion settings for `post` (`closed` for other types), a slug from the title made unique within the post type (`hello`, `hello-2`...), and a GUID once its ID is known (`?p=`, `?page_id=`, `?attachment_id=`, or `?post_type=book&p=` for custom types). The GUID starts with the site's `home` option (else `siteurl`); with neither set it is relative (`/?p=12`). With no status it is a `draft`.
- Status follows the publish date, as in wp-admin: a future `publishAt()` with no status, or with `publish`, saves `future`; `future` with a date that has come saves `publish`. A `future` post gets its real `post_date_gmt`. Publishing a draft that never had a date takes the current time; scheduling it with `status('future')` keeps the date it has.
- Editing a saved post changes only what you set: a post edited without `status()` or `publishAt()` keeps its status, a new title keeps the old slug, and the GUID never changes. On an edit, the status rules run only when `status()` or `publishAt()` is given; a date set through `with()` is then used by them, but on its own it does not change the status.
- Columns you set yourself, through a setter or `with()`, are never replaced by a default or a status rule. Named setters win over `with()` for the same column. `Page::compose()` (or any class with a fixed post type) refuses another `post_type`.
- The row, the GUID, the meta, the featured image and the terms are written in one transaction on the post's connection and table prefix. If anything fails (a missing term without `create: true`, for example), nothing is written and `save()` can be called again. The rollback restores the model's attributes, original values and `exists` flag; it does not restore loaded relations or `getChanges()`.
- A plain `$post->save()` that changes the status also recounts the post's terms, but it writes the row outside the recount's transaction; use `compose()` when the row and its counts must change together. On an edit that changes the status, type or parent, `compose()` locks the post's terms before its row, in the order term writes use, unless an `updating` observer is what changes them. The existing terms that `terms()` names by term ID, `Term` or `Taxonomy` model are locked in the same pass; terms named by slug or name are locked later, when the links are written. `save()` does not retry on its own: under heavy concurrent writes the database can still, rarely, end the transaction with a deadlock error (MySQL error 1213, SQLSTATE 40001). Nothing is written then, and the caller can run the same `save()` again.
- As in WordPress, a slug is made unique without a lock, so two processes inserting posts with the same title at the same moment can both get the same slug.

## Shortcodes

`$post->content` replaces the shortcodes you have handlers for; `$post->post_content` stays the raw text. Register handlers in `config/pressbridge.php`, as classes implementing `Stallyons\PressBridge\Shortcode` or as callables:

```php
use Stallyons\PressBridge\Shortcode;
use Thunder\Shortcode\Shortcode\ShortcodeInterface;

class GalleryShortcode implements Shortcode
{
    public function render(ShortcodeInterface $shortcode)
    {
        return view('shortcodes.gallery', ['ids' => explode(',', (string) $shortcode->getParameter('ids'))])->render();
    }
}

// config/pressbridge.php
'shortcodes' => ['gallery' => App\Shortcodes\GalleryShortcode::class],
```

Or at runtime, for every post class:

```php
use Stallyons\PressBridge\Model\Post;

Post::addShortcode('note', fn (ShortcodeInterface $s) => '<aside>'.$s->getContent().'</aside>');
Post::removeShortcode('note');
```

- A runtime handler wins over a config handler for the same tag. Handler classes are built through Laravel's container, so they can take constructor dependencies. A config class that does not implement `Shortcode` throws an `InvalidArgumentException`.
- Shortcodes with no handler are left exactly as written, as WordPress leaves unregistered ones. WordPress's own shortcodes (`[gallery]`, `[caption]`, `[embed]`...) are not built in: register a handler for each one you use. A handler that returns `null` renders nothing; an exception from a handler is not caught.
- Shortcodes inside block markup (a Shortcode block or a paragraph) are replaced, and the block comments are kept.
- The parser is `shortcode_parser` in the config (a class name or a parser instance), `RegularParser` by default. `WordpressParser` follows WordPress's grammar more closely. Change it for one post with `$post->setShortcodeParser(new WordpressParser)`.
- `addShortcode()` registers for the whole PHP process. Under Laravel Octane, call it in a service provider's `boot()`, not per request.
- `$post->stripShortcodes($text)` is the method behind `content`. The name comes from Corcel: it processes shortcodes, it does not remove them.
- Content that is not valid UTF-8 (legacy bytes in an old database), when the parser rejects it, is returned unprocessed instead of throwing.
