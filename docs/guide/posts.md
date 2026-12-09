# Posts

[Back to the docs index](../README.md)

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
