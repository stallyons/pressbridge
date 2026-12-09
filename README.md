<h1 align="center">PressBridge</h1>

<p align="center"><strong>Eloquent models for WordPress databases, in Laravel 5.1 to 13 and plain PHP.</strong><br>
Posts, pages, meta, taxonomies, users, menus, ACF and WooCommerce (including HPOS orders). Your WordPress users can log in to Laravel with every password format WordPress has ever used, including WordPress 6.8+ bcrypt.</p>

<p align="center">
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/v/stallyons/pressbridge.svg?style=flat-square&label=packagist" alt="Latest Version on Packagist"></a>
<a href="https://github.com/stallyons/pressbridge/actions/workflows/tests.yml"><img src="https://img.shields.io/github/actions/workflow/status/stallyons/pressbridge/tests.yml?branch=develop&label=tests&style=flat-square" alt="Tests"></a>
<a href="https://github.com/stallyons/pressbridge/actions/workflows/static-analysis.yml"><img src="https://img.shields.io/github/actions/workflow/status/stallyons/pressbridge/static-analysis.yml?branch=develop&label=phpstan&style=flat-square" alt="PHPStan"></a>
<a href="https://codecov.io/gh/stallyons/pressbridge"><img src="https://img.shields.io/codecov/c/github/stallyons/pressbridge?style=flat-square" alt="Coverage"></a>
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/dt/stallyons/pressbridge.svg?style=flat-square" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/dependency-v/stallyons/pressbridge/php?style=flat-square" alt="PHP Version"></a>
<img src="https://img.shields.io/badge/Laravel-5.1%20%E2%86%92%2013-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 5.1 to 13">
<img src="https://img.shields.io/badge/WordPress-4.4%20%E2%86%92%207.1-21759B?style=flat-square&logo=wordpress&logoColor=white" alt="WordPress 4.4 to 7.1">
<img src="https://img.shields.io/badge/WooCommerce-HPOS%20ready-96588A?style=flat-square&logo=woocommerce&logoColor=white" alt="WooCommerce HPOS ready">
<a href="LICENSE"><img src="https://img.shields.io/packagist/l/stallyons/pressbridge?style=flat-square" alt="License: MIT"></a>
<a href="CONTRIBUTING.md"><img src="https://img.shields.io/badge/PRs-welcome-brightgreen?style=flat-square" alt="PRs welcome"></a>
</p>

---

> **Status:** in development. The first release (2.0.0, for Laravel 9–13) is being built in the open. Star the repo to follow along.

## Why PressBridge?

[Corcel](https://github.com/corcel/corcel) made it easy to read WordPress data from Laravel, but it has not had a release since March 2025. PressBridge picks up where it left off:

| | Corcel | PressBridge |
|---|---|---|
| Laravel 13 | ❌ | ✅ |
| WordPress 6.8+ password logins (`$wp$2y$`) | ❌ (#655) | ✅ |
| WooCommerce HPOS orders | ❌ | ✅ |
| ACF fields | separate package, last released 2020 | ✅ built in (free field types first; repeater, flexible content and options pages to follow) |
| Application-password API auth | ❌ | ✅ |
| `deleteMeta`, `orderByMeta`, meta operators | ❌ | ✅ |
| Roles and capabilities | ❌ | ✅ |
| Same class and method names as Corcel | | ✅ [switch in minutes](docs/moving-from-corcel.md) |

## Installation

```bash
composer require stallyons/pressbridge
php artisan vendor:publish --tag=pressbridge-config
```

Add a connection for your WordPress database in `config/database.php`:

```php
'wordpress' => [
    'driver'   => 'mysql',
    'host'     => env('WP_DB_HOST', '127.0.0.1'),
    'database' => env('WP_DB_DATABASE', 'wordpress'),
    'username' => env('WP_DB_USERNAME', 'root'),
    'password' => env('WP_DB_PASSWORD', ''),
    'prefix'   => env('WP_DB_PREFIX', 'wp_'),
    'charset'  => 'utf8mb4',
    'collation'=> 'utf8mb4_unicode_ci',
    'strict'   => false,
],
```

Keep `'strict' => false` on this connection. WordPress stores `0000-00-00 00:00:00` in date columns that have no date (a draft's `post_date_gmt`, for example), and MySQL's strict mode rejects that value, so saving such a post would fail. WordPress itself turns those SQL modes off for its own connections. `Database::connect()` (below) does this for you.

Then check the setup:

```bash
php artisan pressbridge:doctor
```

## Quick start

```php
use Stallyons\PressBridge\Model\Post;

$posts = Post::published()->type('post')->newest()->paginate(10);

foreach ($posts as $post) {
    echo $post->title;
    echo $post->thumbnail?->size('medium')?->url;
    echo $post->meta->subtitle;
}
```

### Meta

```php
$post = Post::find(1);

// Read: all three give the first row's value, with arrays unserialized
$post->meta->subtitle;
$post->fields->subtitle;
$post->subtitle;

// Write: stored the way WordPress stores it
$post->saveMeta('subtitle', 'New');                    // updates every row with the key, or inserts one
$post->saveMeta(['subtitle' => 'New', 'rating' => 5]); // several at once
$post->createMeta('gallery_id', 42);                   // always inserts a new row
$post->deleteMeta('gallery_id');                       // every row with the key
$post->deleteMeta('gallery_id', 42);                   // only rows holding that value (null, '' or false: every row, as in WordPress)
```

Querying by meta:

```php
Post::hasMeta('featured');                                  // has the key
Post::hasMeta('price', 50, '>=', 'NUMERIC');                // operator and cast
Post::hasMeta('price', [6, 60], 'BETWEEN', 'NUMERIC');
Post::hasMeta(['color' => 'red', 'size' => ['S', 'M']]);    // array form: every pair must hold (an array value means IN)
Post::doesntHaveMeta('price');                              // no row with the key
Post::hasMetaLike('author', 'J%GROSSI');                    // value LIKE; the key is matched with LIKE only when it contains %
Post::orderByMeta('price', 'asc', 'NUMERIC');
Post::orderByMeta('priority', 'desc', 'NUMERIC')->orderByMeta('title'); // several keys: chain it
```

- Operators: `=`, `!=`, `<>`, `>`, `>=`, `<`, `<=`, `LIKE`, `NOT LIKE`, `IN`, `NOT IN`, `BETWEEN`, `NOT BETWEEN`, `EXISTS`, `NOT EXISTS`. Casts: `NUMERIC`, `DECIMAL`, `DECIMAL(p,s)`, `SIGNED`, `UNSIGNED`, `DATE`, `DATETIME`, `TIME`, `CHAR`. Anything else throws an `InvalidArgumentException` before the query changes.
- The key is always matched exactly (except `LIKE` / `NOT LIKE` with a `%` in the key). Meta values are text, so without a cast `'7' >= '50'` is true; pass a cast to compare numbers or dates.
- Negative operators (`!=`, `NOT IN`, `NOT LIKE`, `NOT BETWEEN`) mean "some row for the key does not match". A post with `price` rows 5 and 50 matches `hasMeta('price', 50, '!=')` through the row 5. For "no row equals 50", use `doesntHaveMeta` or `whereDoesntHave('meta', ...)`.
- Numeric casts (`NUMERIC`, `DECIMAL`, `SIGNED`, `UNSIGNED`) accept numbers and numeric strings and reject anything else with an `InvalidArgumentException`. `NUMERIC` and `DECIMAL` are `DECIMAL(20,6)` (six decimal places, values up to about 10^14); use `DECIMAL(p,s)` for another precision, and `SIGNED` for whole numbers.
- `orderByMeta` puts posts with no row for the key, or whose value is NULL after the cast, last in both directions. An empty value under a numeric cast is 0, so it sorts first in ascending order. When a post has several rows for the key, the first one (lowest `meta_id`) is the one ordered on.

- Posts with equal meta values have no fixed order. Add `->orderBy('ID')` as a tie-breaker when you paginate or chunk.
- Casts are meant for reads. A bulk `update()` or `delete()` through `hasMeta(..., $cast)` puts the cast in the write's WHERE clause, and with MySQL strict mode a value that cannot be cast (an empty `''` price, say) raises an error instead of a warning. `Database::connect()` turns strict mode off, and the connection above keeps `'strict' => false`. For bulk writes, `pluck('ID')` first, then `whereIn('ID', ...)->update(...)`.

Notes:
- Objects are never created from stored meta. Store arrays instead of objects.
- `$post->meta` is a collection whose property access reads meta keys, so `$post->meta->map->value` does not work. Use `$post->meta->map(fn ($m) => $m->value)`.
- Reading an unknown attribute such as `$post->subtitle` loads the post's meta once. When looping over many posts, use `Post::withMeta(['price', 'color'])` (only the keys you read) or `Post::with('meta')` to avoid one query per post. With `Model::preventLazyLoading()` on, Laravel throws for posts loaded as part of a multi-row result; a post fetched on its own (such as with `find()`) still loads its meta lazily.
- Writing meta on a post that is not saved yet throws a `LogicException`.
- Meta keys must be non-empty strings (WordPress refuses `''` and `'0'`). Keys and values are checked before anything is written, so an invalid pair in `saveMeta([...])` or `createMeta([...])` throws an `InvalidArgumentException` and writes nothing. Numeric keys such as `'5'` must be saved one at a time, because PHP turns them into integer array keys.
- If a model event cancels a meta write (a `creating`, `saving` or `updating` listener returns `false`), `saveMeta()` returns `false` and `createMeta()` throws a `RuntimeException`. Pairs written before the cancelled one stay written; wrap the call in a transaction to make it all-or-nothing.

#### Meta casts and aliases

```php
class Product extends Post
{
    protected $metaCasts = [
        'price' => 'float',
        'stock' => 'int',
        'featured' => 'bool',
        'sizes' => 'array',                   // a WordPress-serialized array, or a JSON string
        'launch' => 'datetime',
        'stock_status' => StockStatus::class, // a backed enum, or any cast class
    ];

    protected static $metaAliases = ['cost' => 'price'];
}

$product->price;               // 9.5 (float)
$product->cost;                // 9.5: reads the price meta key
$product->getMeta('cost');     // 9.5: aliases and casts apply to getMeta() too
$product->getRawMeta('price'); // '9.5': the stored value, unserialized, no cast
$product->meta->price;         // '9.5': the meta collection stays raw
```

- `$metaCasts` takes the cast types `$casts` takes, except the `encrypted` and `hashed` casts. An unsupported type throws an `InvalidArgumentException` naming the key and the type, on every read of the key, even when it has no row. A null value (no row, or a stored NULL) stays null.
- `$metaAliases` entries are inherited from parent classes. A target may name any meta key, even one that looks like a `wp_posts` column, because the target is always read from meta. An alias that has no target, points to itself, or has the name of a `wp_posts` column, an attribute alias (such as `title`) or an accessor throws a `LogicException` naming the alias on the first property read of the model.
- `withMeta()`, `hasMeta()`, `doesntHaveMeta()` and `orderByMeta()` accept meta aliases and use the target key: `Product::hasMeta('cost', 10, '>=', 'NUMERIC')` queries `price`. Keys of `hasMetaLike()` and of `LIKE` / `NOT LIKE` queries may be patterns, so they are used as given.
- `$product->key` reads meta only for names that are not columns or attribute aliases, so a `$metaCasts` entry whose name is a column or an attribute alias (such as `status`) only applies through `getMeta()`.
- When an alias and its meta key both have a cast, the alias's cast wins.
- `$post->meta` and `$post->fields` stay raw: they mirror what WordPress stored, with serialized values unserialized and no cast.
- Casts work on the value as read: the unserialized PHP value for serialized meta, or the stored string. So `array`, `json` and `collection` take WordPress-serialized arrays as they are, and JSON-based cast classes such as `AsCollection` need a JSON string. A cast class gets the post, the key and that value, once per read. Cast results are read-only: changing an `AsArrayObject` or `AsCollection` result saves nothing, so use `saveMeta()`.
- Date casts parse what Laravel parses, including relative strings such as `"tomorrow"`; a value Laravel cannot parse throws its exception. An empty string (how WordPress stores "no value") reads as null under the date, datetime, immutable and timestamp casts and under backed-enum casts, and counts as missing in strict mode (`Model::preventAccessingMissingAttributes()`).
- A value whose type does not fit the cast fails as it would in Laravel: an incomplete object (a serialized object, never instantiated) under `array`, `json` or `object` throws a `TypeError`, and a serialized array under `string` raises PHP's "Array to string conversion" warning, which a Laravel app turns into an `ErrorException`.
- `$casts` and `$aliases` entries on keys that are not `wp_posts` columns, attributes, accessors or methods read meta, as Corcel users expect: with `$casts = ['failures' => 'int']` and `$aliases = ['fail_count' => 'failures']`, `$post->failures` and `$post->fail_count` both give the meta value as an int. A `wp_posts` column is never read from meta.

#### Eager loading

```php
Post::withMeta()->get();                        // all meta of every post, in one extra query
Post::withMeta(['price', 'color'])->get();      // only those keys
```

- Reading a key that was not loaded loads all of that post's meta once (one query per post). If you will read keys outside the list across many posts, use `withMeta()` with no keys or `with('meta')` instead. With `Model::preventLazyLoading()` on, Laravel throws instead, for posts loaded as part of a multi-row result; a post fetched on its own (such as with `find()`) loads it lazily.
- Iterating `$post->meta` or counting it sees only the loaded rows; `$post->meta->isComplete()` tells you whether that is everything.
- `with(['meta' => fn ($q) => ...])` returns exactly the rows the closure selects.
- `loadMissing('meta')` keeps a partial load as it is; `with('meta')` loads everything.
- Repeated `withMeta()` calls merge their keys, and `with('meta')` after `withMeta` loads all meta. Collections derived from a partial one (`->where()`, `->filter()`) only hold the loaded rows and do not load the rest.

### Media

```php
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\ThumbnailMeta;

$post = Post::find(1);

$post->image;                                   // full URL of the featured image, or null
$post->thumbnail?->size(ThumbnailMeta::SIZE_MEDIUM)?->url;
$post->thumbnail?->url('large');                // URL of one size, or null
$post->thumbnail?->srcset();                    // "https://.../photo-300x200.jpg 300w, ..."

$photo = Attachment::find(10);
$photo->url;                                    // https://example.com/wp-content/uploads/2024/05/photo.jpg
$photo->alt;                                    // alt text, or null
$photo->size('medium');                         // ImageSize: url, width, height, mime_type, file
$photo->sizes();                                // every size, "full" last
$photo->srcset('large');                        // sizes with the same aspect ratio
$photo->isImage();

$post->setThumbnail($photo);                    // or an attachment ID
$post->removeThumbnail();
```

- `size()` always returns an `ImageSize`. A size the image does not have falls back to the original, whose `name` is `full`. `ImageSize` also reads as an array (`$size['url']`, `$size['mime-type']`), casts to its URL and serializes with `toArray()` / JSON.
- `size()`, `sizes()` and `srcset()` are methods: `$photo->sizes` (property access) throws.
- `(string) $post->thumbnail` gives the full URL (`''` when there is none), as in Corcel.
- `setThumbnail()` stores the ID as given; it does not check that the attachment exists.
- On a featured image whose attachment was deleted, `size()` and `url()` return null, `sizes()` returns `[]`, `srcset()` returns `''` and `$post->image` is null. Nothing throws.
- The attachment URL is built from `_wp_attached_file` and the site's upload settings (`siteurl`, `upload_path`, `upload_url_path`), not from `guid`. The `guid` is used only when no file is recorded. A file stored as a full URL (by offload plugins) is used as it is.
- `alt` is an accessor. To query or eager-load it, use the meta key: `Attachment::hasMeta('_wp_attachment_image_alt')`, `withMeta('_wp_attachment_image_alt')`.
- `$post->image` is not part of `toArray()` / JSON, so serializing posts never queries their thumbnails. Add it yourself with `$post->append('image')` or `setAppends()` when you need it.
- An attachment's `toArray()` / JSON adds `title`, `url`, `type`, `description`, `caption` and `alt` to its columns (Corcel's fields).

#### Eager loading media

```php
Post::withThumbnail()->get();                   // featured images and their media meta, in 3 extra queries
Post::with('thumbnail')->get();                 // featured images and their attachments, in 2 extra queries
Attachment::withMedia()->get();                 // only the meta the media helpers read
```

- With `withThumbnail()`, reading `image`, `size()`, `sizes()`, `srcset()` and `alt` across the whole result costs no further queries, apart from one read of the site options per connection.
- `with('thumbnail')` also loads each attachment (as in Corcel), but not the attachment's meta: reading `image` or `size()` then makes one meta query per post. Use `withThumbnail()` for lists.
- Without either, each post loads its thumbnail when first read.

#### Upload base URL (CDN)

```php
// config/pressbridge.php
'media' => [
    'base_url' => 'https://cdn.example.com/uploads',              // every connection
    // 'base_url' => ['wordpress' => 'https://cdn.a', 'shop' => 'https://cdn.b'],
],
```

```php
// Without Laravel (or to override the config)
Attachment::useUploadBaseUrl('https://cdn.example.com/uploads');           // every connection
Attachment::useUploadBaseUrl('https://cdn.b', 'shop');                      // one connection
Attachment::useUploadBaseUrl(null);                                         // clear
```

- When a base URL is set, the site options are never read.
- Otherwise the options are read once per connection and table prefix, and kept for the life of the process. A long-running worker (queue worker, Octane) that must see a changed upload setting calls `Stallyons\PressBridge\Media\UploadUrl::flush()`.
- The options are read with the model's table prefix, so a model with `$tablePrefix = 'wp_2_'` (or `setTablePrefix('wp_2_')`) reads site 2's `siteurl`.
- Multisite: per-site upload folders (`uploads/sites/<id>`) are not resolved yet. Point `media.base_url` at each site's connection for now.

### Taxonomies

```php
use Stallyons\PressBridge\Model\Category;
use Stallyons\PressBridge\Model\Tag;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;

$news = Category::slug('news')->first();        // a term_taxonomy row, constrained to "category"
$news->name;                                    // "News" (name, slug and term_group read through the term)
$news->posts;                                   // posts in the category (registered post types load as their classes)
$news->meta;                                    // term meta

Tag::query()->get();                            // every post_tag
Taxonomy::category()->slug('news')->first();    // the same row through the base model
Taxonomy::name('genre')->get();                 // any taxonomy, custom ones included
Taxonomy::menu()->get();                        // nav_menu rows
Term::where('slug', 'news')->first()?->taxonomy;

$post = Post::find(1);
$post->taxonomies;                              // every Taxonomy row of the post (pivot: term_order)
$post->taxonomies()->category()->get();         // the scopes work through the relation
$post->terms;                                   // ['category' => ['news' => 'News'], 'tag' => ['php' => 'PHP']]
$post->hasTerm('category', 'news');             // true ("tag" and "post_tag" both name tags)
$post->keywords;                                // ['News', 'PHP']
$post->keywords_str;                            // "News,PHP"
```

A custom taxonomy gets its own class, constrained to its rows the way `Category` and `Tag` are:

```php
class Genre extends Taxonomy
{
    protected $taxonomy = 'genre';
}

Genre::slug('fiction')->first();                // only genre rows
Genre::query()->withoutGlobalScope(Taxonomy::SCOPE)->get(); // every taxonomy

$genre = new Genre;
$genre->term_id = 7;
$genre->save();                                 // the taxonomy column is filled with "genre"
```

- The constraint is a global scope named `taxonomy` (`Taxonomy::SCOPE`), so it also applies through relations and eager loading.
- `Taxonomy::slug('news')` and `Taxonomy::query()->term('news')` filter by term slug. Call `term()` on a query, not statically: `Taxonomy::term(...)` would call the `term()` relation, as it does in Corcel.
- `$taxonomy->parent` is the `parent` column (the parent term's `term_id`, `0` at the top). The parent model is `$taxonomy->parent()->first()`, or `$taxonomy->getRelation('parent')` after `with('parent')`. Eager-loading `parent` puts the model under the `parent` key of `toArray()`, as in Laravel.
- A `term_taxonomy` row whose term was deleted never breaks a read: its `term`, `name` and `slug` are null, `slug()` never matches it, and `terms`, `hasTerm()` and `keywords` skip it.
- `terms`, `keywords` and `keywords_str` are not part of `toArray()` / JSON, so serializing posts never loads taxonomies. Add them with `$post->append('terms', 'keywords')` (or `$posts->each->append('terms')`) when you need them.
- When looping over many posts, use `Post::with('taxonomies')`: the whole result's taxonomies and terms load in 2 extra queries, and `terms`, `hasTerm()` and `keywords` cost no further queries.
- Rows read through `Taxonomy` come back as `Taxonomy`, not as `Category` or `Tag`.
- Relations keep a model's table prefix, the `term_relationships` pivot included, so `(new Post)->setTablePrefix('wp_2_')` reads site 2's terms.

#### Category trees, term queries and post filters

```php
$news = Category::slug('news')->first();

$news->parent()->first();                       // the parent category, or null at the top
$news->children;                                // the direct child categories
$news->ancestors();                             // parent, grandparent... up to the top
$news->descendants();                           // every category below, level by level

Taxonomy::childrenOf($news)->get();             // the children of a row, in its taxonomy only
Category::childrenOf(12)->get();                // the children of term_id 12
Taxonomy::name(['category', 'genre'])->get();   // rows of several taxonomies

Term::whereMeta('color', 'blue')->get();        // terms by meta (same arguments as hasMeta())
Term::inTaxonomy(['category', 'genre'])->whereMeta('color', 'blue')->get();

$post->main_category;                           // "News": the name of the post's first category

Post::inCategories(['news', 7])->get();         // in at least one of them (a slug or a term_id)
Post::inCategories('news', includeChildren: true)->get();
Post::notInCategories('sport')->get();          // in none of them
Post::published()->byAuthors([1, 2])->notByAuthors(3)->get();
```

- The tree follows the `parent` column, which holds the parent term's `term_id`. `parent()` and `children()` stay in the row's taxonomy and return the row's class, so a `Category` has `Category` children. They can be eager-loaded (`Category::with('children')`).
- `ancestors()` and `descendants()` run one query per level and return a collection of the row's class. They stop at a cycle, a missing parent, or after 100 levels.
- `childrenOf()` given a model matches only that model's taxonomy. Given an `int` (a `term_id`), it matches children in **every** taxonomy, because a term can sit in several; chain `category()` or start from a taxonomy class to narrow it.
- `whereMeta()` is another name for `hasMeta()`, on posts and terms. `Term::inTaxonomy()` takes one taxonomy or a list; a term in several of them appears once.
- `main_category` is the name of the post's first category: the lowest `term_order`, then the lowest `term_taxonomy_id`. Tags and other taxonomies are never used. A post with no category gives `"Uncategorized"`. It uses the loaded `taxonomies` relation, so `Post::with('taxonomies')` makes it free for a list of posts. It is not part of `toArray()` / JSON by default; add it with `$post->append('main_category')`, or put it in `$appends` of your own `Post` subclass, to get Corcel's old behaviour.
- `inCategories()` and `notInCategories()` take one category or a list. An `int` is a `term_id` and a `string` is a slug, so `"2024"` is a slug. Only `category` rows match; a tag with the same slug does not.
- An unknown category matches nothing: `inCategories(['nope'])` returns no posts, and `notInCategories(['nope'])` excludes none. Neither throws.
- Without `includeChildren`, the categories are matched inside the query, so applying the scope runs no query. With `includeChildren: true`, the categories and every category below them are read when the scope is applied: one query for the categories, then one per level below them, all branches at once. A query built now and run later uses the tree as it was when the scope was applied.
- `byAuthors()` and `notByAuthors()` take one user ID or a list.
- All of these combine with the other scopes, and they read the post's connection and table prefix.

#### Writing terms

```php
$post = Post::find(1);

$post->attachTerms('category', 'news');                         // by slug
$post->attachTerms('tag', ['PHP', 7, $laravelTerm]);            // by name, term_id or Term model ("tag" = post_tag)
$post->attachTerms('category', ['Laravel News'], create: true); // creates the term when it is missing

$post->detachTerms('tag', 'php');                               // some terms
$post->detachTerms('tag');                                      // every tag of the post

$post->syncTerms('category', ['news', 'sport']);                // exactly these categories; tags are left alone
$post->syncTerms('tag', []);                                    // no tags (null does the same)

$post->attachTerms('category', 'news')->detachTerms('tag');     // the methods return the post
```

- A term is an `int` (its `term_id`), a `string` (its slug, else its name), a `Term` model, or a `Taxonomy` model (a `term_taxonomy` row, which must be in that taxonomy). Pass one or a list. A numeric string such as `"2024"` is a slug or name, not an ID.
- Names are compared case-insensitively. When two terms of the taxonomy have the same name, the one with the lowest `term_id` is used.
- A name is also compared in the form WordPress stores it: HTML tags removed and `&` written `&amp;`, so `Arts & Crafts <b>bold</b>` finds the term stored as `Arts &amp; Crafts bold`. A name with `<` or `>` also matches its fully HTML-escaped form (`&lt;Code&gt;`), which other tools may have written.
- A case-variant name can fail to match for the few characters whose lowercase form has a different length, such as the Turkish `İ`. Pass the slug for those.
- A term that is not found throws `Stallyons\PressBridge\Exceptions\TermNotFound` (an `InvalidArgumentException`). `$e->missing()` lists every missing item, and nothing is written.
- With `create: true`, a missing **string** becomes a new term in that taxonomy, stored and slugged the way WordPress 4.4 to 7.1 store a name passed to them:
  - HTML tags are removed and `&` is written `&amp;` (`Arts & Crafts <b>bold</b>` is stored as `Arts &amp; Crafts bold`). A tag is a `<`, an optional `/` and a letter, up to the next `>`. An `&amp;` already in the name is kept, not escaped twice. A `<` or `>` that is not part of a tag is stored as typed (`Size<10`, `1 < 2`). Other characters (`@`, quotes, accents, non-Latin scripts) are stored as typed.
  - The slug is made from the name without its tags (`Laravel News` → `laravel-news`, `Arts & Crafts <b>bold</b>` → `arts-crafts-bold`, `Email @ Work` → `email-work`, `Café Crème` → `cafe-creme`), then `-2`, `-3`... when the slug is taken in the taxonomy. Names in non-Latin scripts get a URL-encoded slug (`خبر` → `%d8%ae%d8%a8%d8%b1`). A slug is cut, between whole characters, to fit the 200-character slug column.
  - A name longer than 200 characters as stored (the name column's size; each `&` counts as the five characters of `&amp;`), or left empty once its tags are removed, throws an `InvalidArgumentException` and nothing is written.
  - A term ID, or a `Term` with no row in the taxonomy, cannot be created and still throws `TermNotFound`.
- Term counts are kept the way WordPress stores them. Only the terms whose links changed are recounted, and only published posts count, of any post type. Attachments do not count, even under a published post, and neither do draft menu items. The attachment rule was observed for the core taxonomies (tags); a taxonomy that WordPress registers on attachments may count them differently, and PressBridge cannot see how a taxonomy is registered. Linking a draft writes the link but leaves the count as it is, as WordPress does. Saving a post whose status, post type or parent changed (publishing a draft, for example) recounts the terms linked to it and to its attachments.
- `link_category` counts every linked object, as WordPress does for it.
- Taxonomy names are not validated: custom taxonomies are registered in WordPress's PHP code, which PressBridge never loads. A misspelt taxonomy has no terms, so it throws `TermNotFound`, unless `create: true` is set, which creates the terms in it.
- Finding the terms, creating them, writing the links and updating the counts run in one transaction on the post's connection and table prefix. The post must be saved (`LogicException` otherwise), and `Term` / `Taxonomy` models must come from the same connection and prefix (`InvalidArgumentException` otherwise). The post's loaded `taxonomies` relation is cleared, so `$post->terms` reads the new terms.
- The term rows whose counts change are locked until the transaction ends, so two processes writing links to the same term at the same moment keep its count right. As in WordPress, two processes creating the same new term at the same moment can create it twice, because `terms.slug` has no unique index.

### Creating and updating posts

`Post::compose()` writes a post the way WordPress would, with its terms, featured image and meta, in one call:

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

### Shortcodes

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

### Comments

```php
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Post;

$post = Post::find(1);
$post->comments()->approved()->get();           // approved comments of every type, replies included
$post->comments()->approved()->topLevel()->ofType('comment')->get();
Comment::pending()->get();                      // also: spam(), inTrash(), ofType('pingback'), ofType([...])
Comment::findByPostId(1);                       // every comment on post 1, any status

$comment = Comment::find(5);
$comment->post;                                 // the Post (null if it was deleted)
$comment->parent;                               // the comment it replies to (also: original)
$comment->replies;                              // direct replies, any status
$comment->user;                                 // the registered User who wrote it (null for visitors)
$comment->isApproved(); $comment->isReply(); $comment->hasReplies();
$comment->meta;                                 // commentmeta; saveMeta(), createMeta() and deleteMeta() work as on posts
$user->comments;                                // a User's comments
```

- `inTrash()` matches trashed comments. It is not called `trashed()` because Laravel's soft deletes own that name.
- `ofType('comment')` matches only rows stored as `comment`. Databases from before WordPress 5.5 may store `''` for plain comments, so use `ofType(['comment', ''])` there.

`Comment::compose()` writes a comment the way WordPress writes one and keeps the post's `comment_count` right:

```php
$comment = Comment::compose()
    ->on($post)                                  // a saved post or a post ID (required)
    ->author('Ada', 'ada@example.com', 'https://ada.example.com')
    ->content(e($request->input('body')))        // stored as given: escape or sanitize it yourself
    ->approved()                                 // the default is pending
    ->meta(['rating' => 5])
    ->save();

Comment::compose()->on($post)->by($user)->replyTo($comment)->content('Thanks!')->save();
```

- **The content is not sanitized. PressBridge stores exactly what you pass, and WordPress themes print comment content as HTML. Escape or sanitize untrusted input (with `e()`, `strip_tags()` or an HTML purifier) before you pass it to `content()`.**
- Setters: `on()`, `author($name, $email = '', $url = '')`, `by($userOrId)` (sets `user_id` and fills an empty name, email or URL from the user's `display_name`, `user_email` and `user_url`), `content()`, `replyTo($commentOrId)` (a comment on the same post), `approved()`, `pending()`, `spam()`, `status()` (`'1'`, `'0'`, `'spam'` or `'trash'`), `at($date)`, `ip()`, `agent()`, `type()`, `meta([...])` and `with([...])` for any other column. Named setters win over `with()` for the same column. `with(['comment_approved' => ...])` stores the value as given, without the status check.
- **The default status is pending (`'0'`)**, so a comment from a public form is never published by accident. WordPress's own low-level writer defaults to approved; call `approved()` for that.
- A new comment gets every column WordPress fills: empty author fields, IP and agent, `comment_karma`, `comment_parent` and `user_id` 0, `comment_date` (now, or `at()`) and `comment_date_gmt` to match. `comment_type` is `comment`, or `''` on a database whose `db_version` is older than WordPress 5.5, as WordPress stored it then.
- `save()` checks that the post exists, that a parent comment is on the same post and that the content is not empty (`InvalidArgumentException` otherwise). It writes the row, the meta and the post's new `comment_count` in one transaction on the post's connection and table prefix. If anything fails, nothing is written.
- `comment_count` counts the post's approved comments of every type, replies, pingbacks and trackbacks included. From WordPress 6.9 on, comments of type `note` are not counted, as WordPress does.
- `compose()` only inserts. A plain `$comment->save()`, `update()` or `delete()` leaves `comment_count` alone: call `$post->recountComments()` (it returns the new count) after you delete a comment or change its `comment_approved`, `comment_post_ID` or `comment_type`. When a comment moves to another post, recount both posts.
- No WordPress hooks run: there are no flood or duplicate checks, no notification emails and no spam filtering.

### Users

```php
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;

$user = User::find(1);
$user->login;                                   // user_login (also: email, slug, url, created_at)
$user->first_name;                              // usermeta (also: nickname, last_name, description)
$user->avatar;                                  // https://secure.gravatar.com/avatar/<md5 of the email>?d=mm
$user->posts;                                   // every post the user wrote (post_author), of any post type
$user->meta;                                    // usermeta; saveMeta(), createMeta() and deleteMeta() work as on posts
Post::find(1)->author;                          // the post's User

User::withMeta()->get()->toArray();             // login, email, slug, url, nickname, first_name, last_name,
                                                // description, avatar and created_at are appended
```

- `user_pass` and `user_activation_key` are hidden from `toArray()` and JSON. They can still be read as attributes.
- The meta aliases (`nickname`, `first_name`, `last_name`, `description`) read `null` when the stored value is not a string or number.
- Meta is not eager-loaded on its own. Use `User::withMeta()` (or `with('meta')`) for lists, as for posts, so that the appended meta aliases don't run one query per user.

#### Roles and capabilities

```php
$user->roles();                                 // ['editor', 'author'], in the order WordPress stored them
$user->hasRole('editor');                       // true
$user->hasRole('author', 'contributor');        // true when the user holds any of them
$user->hasCapability('edit_others_posts');      // true
$user->capabilities();                          // ['read' => true, 'edit_posts' => true, ..., 'editor' => true]
$user->roleDefinitions();                       // every role defined on the site, custom roles included

User::role('editor')->get();                    // users holding the role
User::role(['editor', 'author'])->count();      // users holding either

$user->assignRole('author');                    // returns the user
$user->removeRole('editor')->assignRole('contributor');
```

- Roles come from the site's `<prefix>user_roles` option, and the user's roles and own capabilities from the `<prefix>capabilities` usermeta row, as WordPress stores them. Custom roles work the same way as the built-in ones.
- `capabilities()` merges, in this order: the capabilities of each role held (a later role overrides an earlier one), then the user's own entries, which override the roles. A role the user holds is a capability too, so `hasCapability('editor')` is true for an editor. An entry stored as `false` denies the capability even when a role grants it.
- `roles()` and `hasRole()` list only roles that are still defined. A role that was deleted from the site is left out, but its name still counts as one of the user's own entries in `capabilities()`.
- `assignRole()` adds the role after the entries already stored, and `removeRole()` takes it out. Both leave the user's other entries as they are, and both rewrite `<prefix>user_level` from the highest `level_N` capability the user is granted (`0` with none), so the rows match the ones WordPress writes. That counts the roles held and the user's own entries, merged as in `capabilities()`: an own `level_8` counts, and an own `level_9` stored as `false` cancels a role's `level_9`. Each call runs in one transaction on the user's connection and table prefix and locks the user's capabilities rows first. When a user has several capabilities rows, the one with the lowest `umeta_id` is read and written, as WordPress reads it. A user without one gets a new row when a role is assigned; a removal inserts none.
- Assigning a role the user already holds, or removing one they don't hold, leaves the capabilities row as it is. `user_level` is still rewritten from the roles held.
- `assignRole()` throws an `InvalidArgumentException` for a role that is not defined on the site. `removeRole()` also takes a role whose definition was deleted from the site, so stale roles can be cleaned up.
- Both throw a `LogicException` for a user that is not saved, and a `RuntimeException` when a meta row cannot be saved (an observer cancelled the save, for example). The transaction is then rolled back and nothing is written.

**Limits.** PressBridge reads the database and never runs WordPress, so:
- Only primitive capabilities are answered (`edit_posts`, `manage_options`, ...). Meta capabilities that WordPress works out for one object, such as `edit_post` for post 12, are not.
- Plugin filters that change capabilities at run time are not applied; only what is stored counts.
- `do_not_allow` is always denied. Capabilities that WordPress grants only when its own configuration allows them (`wp-config.php` constants such as `DISALLOW_FILE_EDIT`, `DISALLOW_FILE_MODS` and `DISALLOW_UNFILTERED_HTML`, and server checks) are denied too, even when a role grants them: `unfiltered_upload`, `unfiltered_html`, `edit_files`, `edit_plugins`, `edit_themes`, `install_plugins`, `install_themes`, `update_plugins`, `update_themes`, `delete_plugins`, `delete_themes`, `update_core`, `install_languages` and `update_languages`. If your site allows some of them, list them in `config/pressbridge.php` under `capabilities.allow` (for example `['unfiltered_html']`); a listed capability then follows the stored grants. Without Laravel's config the list is empty.
- On a multisite database (one where the network's `<base prefix>blogs` table exists, the base prefix being the site prefix without its trailing `<number>_`), `edit_users`, `delete_users`, `create_users`, `unfiltered_html`, `install_plugins`, `delete_plugins`, `edit_plugins`, `install_themes`, `delete_themes`, `edit_themes`, `update_plugins`, `update_themes` and `update_core` are denied, even when listed in `capabilities.allow`: WordPress keeps them for network super admins.
- Super admins of a multisite network are not recognised as such: they get only the capabilities stored for them.
- The capabilities key and the `user_roles` option use the model's table prefix, which is right for a single site. On a multisite network the users tables use the network's base prefix while capabilities use each site's prefix.
- The `role()` scope is case-sensitive, as WordPress role names are: `role('Editor')` does not match `editor`.
- A stored entry that is a non-empty string or a non-zero number (such as `"1"`) counts as a grant; arrays, objects and `null` deny. On any doubt, such as a missing or malformed option or row, the answer is "no".
- With a missing or malformed `user_roles` option no roles are defined: role capabilities are denied, only the user's own entries count, and `assignRole()` throws.

### Passwords

`WordPressHasher::check()` verifies every format a WordPress database can hold: WordPress 6.8+ `$wp$2y$` bcrypt, plain bcrypt, Argon2, phpass (`$P$`, `$H$`) and MD5.

```php
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Services\PasswordService;

$hasher = new WordPressHasher();                                    // writes phpass: every WordPress version accepts it
$hasher = new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT);   // writes `$wp$2y$`, for sites on WordPress 6.8+

$hash = $hasher->make('secret');
$hasher->check('secret', $hash);   // true
$hasher->needsRehash($hash);       // true when the hash is not in the format this hasher writes

$service = new PasswordService();  // the Corcel-style helper; without a hasher, makeHash() follows `auto`
$hash = $service->makeHash('secret');
$service->check('secret', $hash);
```

Which format a `User` writes is chosen for you (`pressbridge.auth.hash_format`, default `auto`). A `$wp$2y$` hash locks users out of WordPress before 6.8, so `auto` picks it only when the site is known to run 6.8 or later. In order:

1. `hash_format` set to `phpass` or `wp-bcrypt`: that format.
2. `wordpress_version` (a string such as `'6.8'`, never a number: `6.10` would read as `6.1`) of 6.8 or later: `wp-bcrypt`; an earlier version: `phpass`.
3. Any `$wp$` hash in the users table: `wp-bcrypt`.
4. Otherwise `phpass`.

Step 3 is remembered, in the PHP process and in your app's cache store when one is bound (the default `Cache` store in Laravel), so the users table isn't scanned on every request, PHP-FPM included. A site found holding a `$wp$` hash stays `wp-bcrypt` (for a day in the cache store, for the worker's life in the process). A site found without one is checked again after 5 minutes at the latest. If the cache store fails, PressBridge carries on with what the process remembers. After upgrading a site to 6.8, set `wordpress_version` to have the change apply at once, or call `HashFormat::forget(new User)` (`Stallyons\PressBridge\Hashing\HashFormat`) to clear the remembered answer.

```php
// config/pressbridge.php
'auth' => [
    'hash_format' => 'auto',           // 'auto', 'wp-bcrypt' or 'phpass'
    'wordpress_version' => '6.8',      // optional, as a string
],
```

```php
$user = User::create(['user_login' => 'jane', 'user_email' => 'jane@example.com', 'password' => 'secret']); // hashed
$user->password = 'new-secret';           // plaintext is hashed; a hash WordPress can read is kept
$user->user_pass = $existingHash;         // for imports: a hash this site's WordPress can read is kept as it is
$user->checkPassword('secret');           // true or false, any WordPress format
$user->passwordNeedsRehash();             // true when the stored hash is not in this site's format
```

Pass user input through `password`, which hashes plaintext and keeps a hash WordPress can read (bcrypt and phpass always; `$wp$2y$` and Argon2 only on WordPress 6.8+ sites, otherwise an `InvalidArgumentException`); `user_pass` is not mass assignable and is meant for importing existing hashes. It follows the same rule: bcrypt and phpass hashes are always kept, but importing `$wp$2y$` or Argon2 hashes needs `pressbridge.auth.wordpress_version` set to `'6.8'` or later, or a site already detected as 6.8+ (a `$wp$` hash in its users table); otherwise the assignment throws an `InvalidArgumentException`, so a hash an older WordPress can't read never reaches its users table. An invalid `hash_format` throws an `InvalidArgumentException`. A site downgraded below 6.8, or restored from an older backup, keeps `$wp$` rows that hold `auto` on wp-bcrypt: set `wordpress_version` or `hash_format` to `phpass` there.

WordPress 6.8 and later upgrade phpass hashes to `$wp$2y$` at the user's next login.

- `make()` trims surrounding whitespace, as WordPress does. `check()` does not, so pass what the user typed after trimming it yourself if you want the same behaviour.
- Passwords are limited to 4,096 bytes: `make()` throws an `InvalidArgumentException`, and `check()` returns `false` for a longer value in every format.
- The `$options` argument of `make()` is ignored. The bcrypt cost is PHP's default, as in WordPress.

### Logging in Laravel users

Point an auth provider at the PressBridge driver (`corcel` is accepted too when `pressbridge.compat.corcel_aliases` is on):

```php
// config/auth.php
'providers' => [
    'users' => [
        'driver' => 'pressbridge',
        'model'  => Stallyons\PressBridge\Model\User::class,   // or a subclass
    ],
],
```

```php
Auth::attempt(['email' => 'jane@example.com', 'password' => 'secret']);        // any WordPress hash format
Auth::attempt(['username' => 'jane', 'password' => 'secret'], $remember);      // login name, or the email as a fallback
```

- Credential keys: `email` / `user_email`, `username` / `login` / `user_login`, `ID` / `id`, and a closure. Any other key throws an `InvalidArgumentException` (it is not silently dropped, so an `'active' => 1` constraint can't go missing).
- Remember-me tokens are stored in the usermeta row `pressbridge_remember_token`, because the WordPress users table has no `remember_token` column. The users row is never touched.
- Each remember-me token is bound to the user's password hash. When the password changes, in Laravel or in WordPress, the token stops working and the user logs in again, as after a Laravel password reset. Two consequences:
  - With `rehash_on_login` on, the login that upgrades a user's hash also signs that user out of remember-me on their other devices (once per upgrade).
  - Set `password` before `remember_token` in one `forceFill()` (Breeze's reset callback already does). The other way round, the token is bound to the old hash and doesn't work until the next login.
- A user loaded without `user_pass` (a partial `select()`) has no usable token: reading it gives `null`, and setting one throws a `RuntimeException`.
- Users that a multisite network marked as spam or deleted are refused, as WordPress refuses them, including on later requests.
- Set `pressbridge.auth.rehash_on_login` to `true` to move a user's old hash to the site's format after a successful login. It works on every Laravel version and only this switch matters (Laravel's `hashing.rehash_on_login` is not needed); it defaults to `false` because the users table belongs to WordPress.
- On a WordPress 6.8+ site whose users still hold older hashes, a failed login can take a different time for "no such user" than for "wrong password" for those users. Turning on `rehash_on_login` moves them to the new format as they log in.
- A failed login for an unknown user never scans the users table. It checks the password against a fixed dummy hash: `$wp$2y$` when the site is known to run 6.8+ (from `wordpress_version`, `hash_format` or a remembered answer), phpass otherwise. On a 6.8+ site, set `wordpress_version` so that every miss costs what a wrong password does.

**Password resets.** Laravel's password broker, Breeze and Fortify work as they are. `Hash::make()` output is kept when WordPress can read it (bcrypt on every version; Argon2 only when the site is known to run WordPress 6.8+: a `$wp$` hash exists in the users table, or `wordpress_version` is set, otherwise an `InvalidArgumentException`), and a pending WordPress reset key is cleared. The broker still finds spam and deleted users, so they can receive reset links and a Breeze-style callback can reset their password, but they still can't log in. To use PressBridge's own `resetPassword()` in a Laravel reset controller, which stores the password in the site's format, use the trait next to Laravel's:

```php
use Illuminate\Foundation\Auth\ResetsPasswords;
use Stallyons\PressBridge\Laravel\Auth\ResetsPasswords as PressBridgeResetsPasswords;

class ResetPasswordController extends Controller
{
    use ResetsPasswords, PressBridgeResetsPasswords {
        PressBridgeResetsPasswords::resetPassword insteadof ResetsPasswords;
    }
}
```

The trait does not define `guard()`, so it does not collide with Laravel's. It refuses users marked as spam or deleted.

### API access with application passwords

WordPress (5.6+) lets each user create application passwords for API clients (Users → Profile → Application Passwords). The `pressbridge-app-password` guard accepts the same credentials over HTTP Basic, so one key works for the WordPress REST API and for your Laravel API. It is stateless: no session and no cookie, every request sends its credentials.

```php
// config/auth.php
'guards' => [
    'api' => [
        'driver'   => 'pressbridge-app-password',
        'provider' => 'users',              // a provider with the 'pressbridge' driver (see above)
    ],
],
```

```php
// routes/api.php
Route::middleware('auth:api')->get('/me', function (Request $request) {
    return [
        'user' => $request->user()->user_login,
        'app'  => Auth::guard('api')->applicationPassword()['name'],   // the item used, never its hash
    ];
});
```

```bash
curl -u editor1:'abcd efgh ijkl mnop qrst uvwx' -H 'Accept: application/json' https://example.com/api/me
```

- The user name is the login name, or the email address.
- Paste the password as WordPress shows it: the spaces (and any other character outside A–Z, a–z and 0–9) are ignored.
- Only application passwords are accepted. The user's account password is refused, as WordPress's REST API refuses it.
- Users that a multisite network marked as spam or deleted are refused.
- `applicationPassword()` returns the matched item (`uuid`, `app_id`, `name`, `created`, `last_used`, `last_ip`); `$user->applicationPasswords()` lists all of a user's items, also without hashes. Outside Laravel, `$user->checkApplicationPassword($plain)` does the same check.
- WordPress 6.8 and later store application passwords as `$generic$` hashes, which need `ext-sodium` or `paragonie/sodium_compat` (`composer require paragonie/sodium_compat`). Without either, those passwords are refused; the phpass hashes of older sites work regardless.
- Failed requests get a 401 from Laravel's `auth` middleware when the client asks for JSON (`Accept: application/json`). Without that header Laravel redirects guests to the `login` route, or fails with "Route [login] not defined" when the app has none; the setup below answers those clients with a 401 too.
- `validate(['username' => ..., 'password' => ...])` checks credentials without logging anyone in. It takes the credentials as given, not from the request, so `require_https` (below) doesn't apply to it: check `$request->isSecure()` yourself if you pass it request input.
- Plain HTTP requests are refused: Basic credentials travel in the clear, so the guard finds no user unless the request is HTTPS. WordPress makes the same exception for local sites only, and so does the guard: it accepts HTTP when the app environment is `local`, or when `pressbridge.auth.application_passwords.require_https` is `false`. Behind a proxy or load balancer that ends TLS, configure Laravel's `TrustProxies` middleware (trusted proxies and the `X-Forwarded-Proto` header) so `$request->isSecure()` reports HTTPS correctly. Otherwise every request is refused.
  - Trust only your own proxies. Trusting every proxy (`'*'`) on an app that clients can also reach directly lets any client send `X-Forwarded-Proto: https` over plain HTTP and pass the check.
  - `APP_ENV=local` turns the check off. Never run production with it.
- A password longer than 64 characters, counted after every character outside A–Z, a–z and 0–9 is removed, is refused before the user lookup and before any stored application password is checked. The guard still does the work of an unknown user (one usermeta read and one fast dummy hash), so the refusal takes about as long as a miss. WordPress's are 24 characters.

To record when and from where each password was last used, as WordPress shows it on the profile screen, turn on recording. It writes `last_used` and `last_ip` at most once a day per password, and never overwrites an item WordPress added or revoked in the meantime:

```php
// config/pressbridge.php
'auth' => [
    'application_passwords' => [
        'update_last_used' => true,   // default false: it writes to the WordPress usermeta table
        'require_https' => true,      // default true: plain HTTP is refused outside the local environment
    ],
],
```

**401 responses for every client.** On Laravel 11 and later, tell `bootstrap/app.php` that API routes have no login page to redirect to and always answer in JSON. The `render` callback adds the `WWW-Authenticate` header that clients waiting for an HTTP Basic challenge need:

```php
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

->withMiddleware(function (Middleware $middleware) {
    $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('login'));
})
->withExceptions(function (Exceptions $exceptions) {
    $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

    $exceptions->render(function (AuthenticationException $e, Request $request) {
        if (in_array('api', $e->guards(), true)) {
            return response()->json(['message' => $e->getMessage()], 401, ['WWW-Authenticate' => 'Basic realm="API"']);
        }
    });
})
```

On Laravel 9 and 10, return `null` for `api/*` requests from `redirectTo()` in `App\Http\Middleware\Authenticate`, and register the same callback with `$this->renderable(...)` in `App\Exceptions\Handler::register()`.

**Timing and throttling.** For an unknown user name the guard does work similar to a wrong password for a real user: a user lookup, an application password read and one fast hash. Small differences remain. For example, checking the phpass application passwords of sites before WordPress 6.8 takes longer, and a user with several application passwords takes longer than one with a single password. WordPress login names are often public anyway (author archives, the REST API's users endpoint), so limit failed attempts with Laravel's `throttle` middleware:

```php
Route::middleware(['throttle:60,1', 'auth:api'])->group(function () { /* ... */ });
```

### WooCommerce products

Products are read from the posts and postmeta tables, as every WooCommerce version stores them (HPOS moves orders only).

```php
use Stallyons\PressBridge\WooCommerce\Model\Product;

$product = Product::with('meta')->find(42);

$product->type;           // "simple", "variable", "grouped" or "external" (the product type term)
$product->price;          // "15.00": _price, as stored (string or null)
$product->regular_price;  // "20.00"
$product->sale_price;     // "15.00"
$product->on_sale;        // true (see the rule below)
$product->sku;            // "PB-SIMPLE"
$product->stock;          // "48" as stored (WooCommerce 3.x stores "48.000000"), or null when stock isn't managed
$product->stock_status;   // "instock", "outofstock" or "onbackorder"
$product->in_stock;       // true
$product->weight;         // also length, width, height, tax_status, is_taxable, is_virtual, is_downloadable

$product->categories;     // ProductCategory models (product_cat)
$product->tags;           // ProductTag models (product_tag)
$product->gallery;        // the featured image, then the gallery images, as Attachment models
$product->upsells;        // Product models, in stored order; crosssells too
$product->groupedProducts(); // a grouped product's products, in stored order (empty for other types)
$product->product_url;    // an external product's link; button_text is its button label
```

**Models:** `Product`, `ProductVariation`, `ProductAttribute`, and the taxonomies `ProductCategory`, `ProductTag` and `ProductType`, all in `Stallyons\PressBridge\WooCommerce\Model`.

**Filtering by product type:** `productType('variable')` and `productTypeIn(['simple', 'external'])`. `type()` and `typeIn()` stay the post type filters they are on every post.

```php
$variable = Product::published()->productType('variable')->with('variations')->paginate(10);
```

**Variations:** `$product->variations` lists a variable product's `ProductVariation` models (every status, by `menu_order`, then ID). A variation has the same price, stock and `on_sale` fields, `$variation->product` (the parent), `type` (always `"variation"`), and `variation_attributes`, the chosen values keyed by attribute (`['pa_color' => 'red']`; an empty value means "any").

**Attributes:** `$product->attributes` is a collection of `ProductAttribute` entries, in stored order, keyed as Corcel keyed them:
- a global attribute (one set up under Products → Attributes) by its name without `pa_`: `color`. Its `terms` are the product's terms and its `options` their slugs; `name` is the label (`Color`) and `taxonomy()` returns `pa_color`;
- a custom attribute (typed into the product) by its stored name: `Size`. Its `options` are its values, `terms` is empty and `taxonomy()` returns null;
- when a custom attribute has the same key as a global one, the global one wins. Keys are compared case-sensitively, so `color` and `Color` are two entries.

Every entry also has `position`, `is_visible`, `is_variation` and `is_taxonomy`. An entry with no row in `woocommerce_attribute_taxonomies` (a custom attribute, or a global one whose definition was deleted) is read-only: `save()` throws a `LogicException`. The global attribute definitions are read with one query when you read `attributes`, never when a product is loaded.

**On sale:** `on_sale` follows the rule WooCommerce applied in our tests (WooCommerce 3.9 and 11.3):
- `_sale_price` and `_regular_price` are both numbers, and the sale price is the lower one (compared as numbers, so `"9"` is below `"10"`);
- the sale has no start date, or now is at or after it;
- the sale has no end date, or now is at or before it;
- a product with no numeric regular price (a variable product's parent stores none) is on sale when it is a variable product and any of its published variations is.

Sale dates are stored as Unix timestamps and compared exactly as stored, so the store's time zone does not matter. Dates set through WooCommerce's own setters are stored at midnight UTC on our test sites: a sale "until 2099-12-31" ends at 2099-12-31 00:00:00 UTC. Dates saved from the admin screen may be stored differently (for example the end of the day); PressBridge doesn't adjust them. A date that isn't a number means the product is not on sale; this case isn't covered by evidence from WooCommerce.

**Serializing lists:** `toArray()` and JSON add Corcel's fields (`price`, `regular_price`, `sale_price`, `on_sale`, `sku`, `tax_status`, `weight`, `length`, `width`, `height`, `is_virtual`, `is_downloadable`, `stock`, `in_stock`). `type`, `stock_status`, `product_url` and `button_text` are not added; use `append()`. To serialize many products without a query per product, eager-load what those fields read: `meta` for every product, `productTypes` for products without a numeric regular price (variable, grouped and external products), because `on_sale` then checks the product type, and `variations.meta` for variable products:

```php
Product::published()->with(['meta', 'productTypes', 'variations.meta'])->get()->toJson();
```

**`Post` queries:** products are not registered as a post type class, so `Post::all()` still returns product rows as `Post`. To get `Product` models from `Post` queries, register it:

```php
use Stallyons\PressBridge\Model\Post;

Post::registerPostType('product', Product::class);
```

Products are read-only for now: writing them is planned for 2.2. Don't write `$product->type`: as on any post, it sets the `post_type` column. The product type is a term.

### WooCommerce orders (HPOS or classic storage, same code)

WooCommerce keeps orders either in its own order tables (HPOS, the default for new stores since WooCommerce 8.2) or as `shop_order` posts (classic storage). `Order` reads whichever the store uses, with the same accessors and scopes on both, so your code doesn't change when a store switches.

```php
use Stallyons\PressBridge\WooCommerce\Model\Order;

$orders = Order::completed()->withDetails()->latest()->paginate(20);

$order = Order::query()->withDetails()->find(59);

$order->storage;          // "hpos" or "posts"
$order->status;           // "completed" (without the "wc-" prefix)
$order->currency;         // "USD"
$order->total;            // "57.00"
$order->tax;              // "0.00"; also shipping, shipping_tax and discount_total
$order->customer_id;      // 16, or null for a guest order
$order->billing_email;    // "customer1@example.com"
$order->parent_id;        // null when the order has no parent
$order->customer_note;    // null when empty
$order->date_created;     // Carbon, in UTC; also date_paid and date_completed (null when not set)
$order->payment;          // Payment: method, method_title, transaction_id
$order->customer;         // the Customer who placed the order, or null for a guest
$order->items;            // the order's items; billing_address and shipping_address too (see below)
$order->getMeta('_billing_address_index'); // any other field kept in order meta
```

**Scopes:** `status('completed')` (with or without `wc-`, or a list), the status shortcuts `completed()`, `processing()`, `onHold()`, `pending()`, `cancelled()`, `failed()` and `refunded()`, `customer($userId)`, and `latest()` / `oldest()`, which order by the creation date when no column is given. Refunds and the placeholder posts WooCommerce writes on HPOS stores are never returned. A placeholder post has the same ID as its order, so don't join orders to `wp_posts` by ID on an HPOS store.

Filter by customer with `Order::query()->customer($userId)` (or after another scope: `Order::completed()->customer($userId)`). A static `Order::customer($userId)` doesn't work: `customer()` is the relation method, and PHP refuses to call it statically. Read an order's customer with `$order->customer`.

**Which storage:** detected from the store's `woocommerce_custom_orders_table_enabled` option (`yes` means HPOS; anything else, or no option, means posts) and remembered for five minutes. To name it yourself, set `order_storage` in `config/pressbridge.php`, or call `OrderStorage::useStorage()` without Laravel:

```php
// config/pressbridge.php
'woocommerce' => [
    'order_storage' => 'auto', // or 'hpos' or 'posts'
],
```

```php
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;

OrderStorage::useStorage('posts'); // wins over the config; null goes back to it
```

The detected storage is remembered in the PHP process (and in your app's cache store when one is bound) for five minutes. A long-running worker (queue worker, Octane) or a test suite that changes the option calls `OrderStorage::forget(new Order)` (`Stallyons\PressBridge\WooCommerce\Storage\OrderStorage`) to clear the answer for that site, in the process and in the cache store, or `OrderStorage::flush()` to clear everything the process remembers (the cache store keeps its copy until it expires).

On an HPOS store with compatibility sync turned on, `posts` reads the synced post copies. Without sync, the posts table holds only placeholders, so `posts` finds no orders.

**Money:** amounts are decimal strings rounded to the store's price decimals (option `woocommerce_price_num_decimals`, 2 when missing), so both storages give `"57.00"` where one stores `57.00000000` and the other `57.00`. A missing or non-numeric amount is null. The stored value stays reachable with `getMeta('_order_total')` on posts and `getRawOriginal('total_amount')` on HPOS.

**Meta:** which fields are meta depends on the storage. On HPOS most fields are columns (`_order_key`, `_billing_city` and the other addresses live in `wc_orders`, `wc_order_operational_data` and `wc_order_addresses`), so `getMeta()` reads only what WooCommerce left in `wc_orders_meta`, such as `_billing_address_index`. Prefer the accessors.

**Empty values:** `currency`, `billing_email`, `customer_note` and the payment fields are null when empty. HPOS stores `''` where classic storage stores nothing, and both read the same.

**Dates:** `date_created`, `date_paid` and `date_completed` are `Carbon` instances in UTC on both storages, converted from the site's time zone where WooCommerce stored site time. A zero or malformed date is null. A Unix timestamp that isn't positive or lies after the year 9999 falls back to the older site-time string WooCommerce also stored, and is otherwise null.

**Lists:** `withDetails()` eager-loads what the accessors read (the order meta, and on HPOS the operational data and address rows), so reading accessors or calling `toArray()` on a list runs no query per order. Add `with('customer')` to load the customers too:

```php
Order::processing()->withDetails()->with('customer')->get()->toJson();
```

Without `withDetails()`, `with('customer')` on classic storage runs one meta query per order to find the customer's ID.

**Raw `where()`:** column names differ between the storages (`post_status` and `post_date_gmt` on posts; `status` and `date_created_gmt` in `wc_orders`), so a raw `where()` or `orderBy()` on a column works on one storage only. Use the scopes above to write queries that work on both. The primary key differs too (`ID` on posts, `id` on HPOS), so read it with `$order->getKey()`: `$order->ID` is null on HPOS. `toArray()` also includes the raw row and, once loaded, `meta`, which differ by storage; read the accessors for portable values.

**Read-only:** PressBridge reads orders; it does not write them. `save()` and `saveMeta()` are not blocked, but they are unsupported: on HPOS stores they skip WooCommerce's sync to posts and its lookup and statistics tables, so the store's reports and copies drift. Change orders through WooCommerce.

**Items:** `$order->items` lists every item of the order (product lines, shipping, fees and coupons) as `Item` models, in the order they were added. `lineItems`, `shippingItems`, `feeItems` and `coupons` (also `couponItems`) hold one type each. Items are kept in the same tables on both storages.

```php
use Stallyons\PressBridge\WooCommerce\Model\Item;

foreach ($order->lineItems as $item) {
    $item->id;            // 1
    $item->name;          // "PB Simple Shirt"
    $item->type;          // "line_item", "shipping", "fee" or "coupon"
    $item->product_id;    // 43, or null when the item has no product
    $item->variation_id;  // 45, or null
    $item->quantity;      // "2", as stored
    $item->total;         // "27.00": the line total of a product line or fee, the cost of a shipping line
    $item->line_subtotal; // also line_subtotal_tax, line_total, line_tax and tax_class
    $item->product;       // the Product, or null when it was deleted
    $item->variation;     // the ProductVariation, or null
    $item->order;         // the Order
}
```

Item amounts use the store's price decimals, as order amounts do. `$item->getMeta('pa_color')` reads any other item meta.

**Coupons:** `$order->coupons` lists the coupons applied to the order: the code is the item's `name` and the amount it took off is its `discount` (`"5.50"`). The coupons themselves are `Coupon` models, read from `shop_coupon` posts:

```php
use Stallyons\PressBridge\WooCommerce\Model\Coupon;

$coupon = Coupon::code('PBSAVE10')->first(); // the code is matched whatever its case

$coupon->code;           // "pbsave10"
$coupon->amount;         // "10.00"
$coupon->discount_type;  // "percent", "fixed_cart" or "fixed_product"
$coupon->usage_count;    // 1
$coupon->usage_limit;    // 100, or null when there is no limit
$coupon->expiry_date;    // Carbon in UTC, or null when the coupon never expires
$coupon->individual_use; // false; also free_shipping
```

`amount` uses the store's price decimals whatever the discount type, so a 10 % coupon reads `"10.00"`. `code()` lowercases the code in SQL: MySQL and MariaDB fold every letter, while SQLite folds only ASCII letters. Like products, coupons are not registered as a post type class; call `Post::registerPostType('shop_coupon', Coupon::class)` to get `Coupon` models from `Post` queries.

**Addresses:** `$order->billing_address` and `$order->shipping_address` are `BillingAddress` and `ShippingAddress` objects (`Stallyons\PressBridge\WooCommerce\Support`), read from the order's address rows on HPOS and from its `_billing_x` / `_shipping_x` meta on posts:

```php
$order->billing_address->city;     // "San Francisco"
$order->billing_address->email;    // billing also has email and phone
$order->shipping_address->toArray(); // first_name, last_name, company, address_1, address_2, city, state, postcode, country
```

A missing or empty field is null, and an order with no address has every field null. On HPOS, `billing_address->email` comes from the address row and `$order->billing_email` from the order row; WooCommerce writes the same value to both. `toArray()` and JSON add both addresses. The address rows are an HPOS relation: `$order->addresses()` throws a `LogicException` on a posts store, so read `billing_address` and `shipping_address` instead.

**Customers:** `Customer` extends `User` with the customer's orders, order count and addresses. `$order->customer` is a `Customer`.

```php
use Stallyons\PressBridge\WooCommerce\Model\Customer;

$customer = Customer::find(16);

$customer->orders;                 // the Order models the customer placed (no refunds)
$customer->orders()->completed()->get();
$customer->billing_address->city;  // from usermeta billing_city; also shipping_address
$customer->order_count;            // see below

Customer::has('orders')->get();               // customers with at least one order
Customer::with('orders')->get();              // one query for every customer's orders
Customer::withCount('orders')->get();         // adds orders_count
Customer::whereHas('orders', fn ($query) => $query->processing())->get();
```

To list customers with their orders, load the orders' details with them:

```php
Customer::with(['meta', 'orders' => fn ($query) => $query->withDetails()])->get()->toJson();
```

`order_count` is the `_order_count` usermeta when WooCommerce stored it, otherwise the `orders_count` that `withCount('orders')` loaded, otherwise null. It never counts the orders by itself.

`toArray()` adds `order_count` and the two addresses **instead of** `User`'s appended fields (`login`, `email`, `slug`, `url`, `nickname`, `first_name`, `last_name`, `description`, `avatar`, `created_at`), as Corcel's `Customer` did. The raw columns (`user_login`, `user_email`, ...) remain; `append()` adds any of the others back. `order_count` and the addresses read usermeta, so load `meta` (or `customer.meta` from an order) when serializing a list.

A customer's orders come from the customer's connection and table prefix and that site's order storage; one query or collection reads one site, so customers loaded together share their order storage. **Multisite:** on a network, users live in the base prefix's tables (`wp_users`), so a `Customer` loaded the usual way uses the base prefix and reads the main site's orders. There is no supported way yet to read a customer's orders on another site of the network: a network has no per-site users table, so setting a site prefix on a `Customer` does not work. Per-site customer orders come with the multisite support.

**Product sales:** `$product->items` lists the order items that sold a product (a variable product's items include its variations' sales), and `$variation->items` the items that sold a variation. They work in existence queries:

```php
use Stallyons\PressBridge\WooCommerce\Model\Product;

Product::has('items')->get();          // products that sold at least once
Product::doesntHave('items')->get();   // products that never sold
Product::withCount('items')->get();    // adds items_count
```

`Item::has('product')` does not work: an item's product ID is read from its meta, so there is no column to compare in SQL (Corcel has the same limit). `with('product')` and `$item->product` work.

**Loading lists with details:** eager-load what you will read, so a list doesn't run queries per order:

```php
Order::completed()->withDetails()->with(['items', 'customer.meta'])->get()->toJson();
```

- `withDetails()` loads the order meta and, on HPOS, the operational data and address rows. Without it, `toArray()` on an HPOS order runs one query per order for the address rows.
- `with('items')` loads the items; their meta comes with them (one more query per list). Items are not part of `withDetails()`.
- `with('customer.meta')` loads the customers with the usermeta their `order_count` and addresses read. `with('customer')` alone runs one meta query per customer when serialized (and throws under `preventLazyLoading()`).
- `with('orders')` on customers and `with('items')` on products bind every parent key twice: split eager loads of tens of thousands of parents with `chunkById()`.

### Options

```php
use Stallyons\PressBridge\Model\Option;

$url = Option::get('siteurl');                  // null when the option does not exist
$some = Option::asArray(['siteurl', 'blogname']); // name => value
Option::add('my_settings', ['enabled' => true]);   // stored the way WordPress stores it
Option::add('my_flag', 'x', 'no');                 // optional autoload value
```

Serialized values are unserialized for you; objects are never instantiated. `autoload` is written only when you pass it, so the column default applies (WordPress changed its accepted values in 6.6, so check your site's before passing one). `add()` throws `Illuminate\Database\QueryException` when the name already exists (unique key).

### Menus

```php
use Stallyons\PressBridge\Model\CustomLink;
use Stallyons\PressBridge\Model\Menu;
use Stallyons\PressBridge\Model\MenuItem;

$menu = Menu::slug('main')->first();           // by the menu's slug
$menu = Menu::location('header')->first();     // by theme location; null when nothing is assigned

$menu->items;                                  // every MenuItem, any status, in menu_order

foreach ($menu->tree() as $node) {             // what visitors see, nested
    $node->item->label();                      // the navigation label
    $node->item->instance();                   // Page, Post, Taxonomy, CustomLink or null
    $node->children;                           // MenuNode entries below, in menu_order
}

$item = $menu->items->first();
$item->parent;                                 // the parent MenuItem, or null at the top level
$item->parent()->first();                      // the same, through the relation
MenuItem::with('parent')->get();               // eager-loaded in one query

$link = $item->instance();
if ($link instanceof CustomLink) {
    $link->url;                                // _menu_item_url
    $link->link_text;                          // the item's title
}

return $menu->tree();                          // from a controller: JSON
```

`tree()` serializes to plain data, one entry per item, with no relations. `parent_id` is the entry above in the tree, so it is null for every top-level entry, including an item moved to the top level (see below). `url` is set for custom links only; it is null for post and term items, because their permalinks depend on WordPress's rewrite rules, which PressBridge does not run. Build those URLs yourself from `instance()`.

```json
[
  {
    "ID": 21, "title": "About us", "url": null,
    "type": "post_type", "object": "page", "object_id": 16,
    "parent_id": null, "menu_order": 1, "target": "", "classes": [],
    "children": [
      {
        "ID": 30, "title": "Docs", "url": "https://example.com/docs",
        "type": "custom", "object": "custom", "object_id": 30,
        "parent_id": 21, "menu_order": 6, "target": "_blank", "classes": ["external"],
        "children": []
      }
    ]
  }
]
```

- **`label()`** is the item's own title when it is not blank (a custom navigation label), otherwise the linked post's title or the linked term's name, otherwise `''`. It matches the label WordPress shows.
- **`instance()`** resolves by `_menu_item_type`:
  - `post_type` gives the post as its registered class (`Page` for pages, otherwise `Post`);
  - `taxonomy` gives the `Taxonomy` row of the term in the item's taxonomy (category, tag, a custom taxonomy, WooCommerce `product_cat`...) with its term loaded;
  - `custom` gives the item as a `CustomLink`;
  - any other type (`post_type_archive`, for example), or a target that no longer exists, gives `null`.
- **What `tree()` shows.** An item is shown when its own status is `publish` and it is a custom link, links to a post that exists and is not in the trash, or links to a term that exists. An item linking to a draft post still shows, as in WordPress. Private posts are treated the same way, but that case has not been checked against a real WordPress install. A published item of any other type (`post_type_archive`, for example) is kept; its `instance()` is null. An item whose parent is hidden, or that sits on a corrupt parent loop, moves to the top level, after the others. WordPress 4.4 still lists an item whose target page is in the trash; 4.9 and later hide it, and `tree()` hides it on every version.
- **Queries.** `tree()` runs at most 4 queries, whatever the number of items: the items, their meta, the linked posts and the linked terms. It runs 2 when the menu was loaded with its items (the default). After it, `label()`, `instance()` and `parent` on every node run no query. Reading a parent's own parent (`$item->parent->parent`) does run one, and raises Laravel's lazy-loading error under `Model::preventLazyLoading()`.
- **The `parent` relation** can be read (`$item->parent`, `parent()->first()`) and eager-loaded (`with('parent')`). Because the parent's ID is stored in meta (`_menu_item_menu_item_parent`), not in a column, query and write helpers such as `has('parent')`, `whereHas('parent')` and `parent()->associate()` do not work.
- **Coming from Corcel:** `foreach ($menu->items as $item) { $item->instance(); }` still runs one query per item. Use `tree()`, which loads every target in two batched queries.
- **`location()`** reads the active theme's `nav_menu_locations` (options `stylesheet` and `theme_mods_<stylesheet>`) when the query is built.

### Several WordPress databases

Models use the connection named in `pressbridge.connection` (default `wordpress`; set it to `null` to use your app's default connection). Point one model class, or one query, at another database:

```php
class ShopPost extends Post
{
    protected $connection = 'wordpress_shop';
}

Post::on('wordpress_blog')->published()->get();
```

Related models load from the same database as the model they belong to. To read tables with a different prefix on the same connection, set `protected ?string $tablePrefix = 'wp_2_';` on the model.

If the connection does not exist, the first query throws `Stallyons\PressBridge\Exceptions\ConnectionNotConfigured`, which names the missing connection.

### Without Laravel

```php
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;

Database::connect([
    'host'     => '127.0.0.1',
    'database' => 'wordpress',
    'username' => 'root',
    'password' => '',
    'prefix'   => 'wp_',
]);

$count = Post::published()->count();
```

Call `Database::connect($params, 'shop')` again to add a second database under another name.

Coming from Corcel? See [Moving from Corcel](docs/moving-from-corcel.md).

## Compatibility

| PressBridge | Laravel | PHP | Status |
|---|---|---|---|
| 2.x | 9, 10, 11, 12, 13 | 8.0 – 8.5 | Active |
| 1.x | 5.1 – 8 | 5.5.9 – 8.1 | Planned. Bug and security fixes only. These Laravel versions no longer get upstream security updates. |

Laravel 9 and 10 no longer get upstream security fixes either, and recent Composer versions may refuse to install them because of published security advisories. PressBridge still supports them, but upgrading Laravel is the safer path.

| Platform | Versions tested |
|---|---|
| WordPress | 4.4 → 7.1 |
| WooCommerce | 3.x posts storage and 8.2+ HPOS |
| ACF | free (Pro field types to follow) |
| Databases | MySQL 5.7 / 8.4, MariaDB 10.11 / 11 |

## Coming from Corcel?

Read **[Moving from Corcel](docs/moving-from-corcel.md)**. It's mostly a find-and-replace of `Corcel\` with `Stallyons\PressBridge\`, or you can turn on the Corcel aliases and change nothing.

### Moving from Corcel without code changes

With the Corcel aliases on, your existing `Corcel\...` class names keep working: `new \Corcel\Model\Post` gives a `Stallyons\PressBridge\Model\Post`, and `use \Corcel\Traits\HasMetaFields;` in your own models uses PressBridge's meta trait.

In Laravel, turn on the switch in `config/pressbridge.php`:

```php
'compat' => [
    'corcel_aliases' => true,
],
```

This also keeps the `corcel` auth driver in `config/auth.php` working.

If you listed `Corcel\Laravel\CorcelServiceProvider` by hand in `config/app.php` or `bootstrap/providers.php`, delete that line before you remove Corcel. Laravel builds its provider list before any provider runs, so the aliases can't cover it and the app fails with "class not found". PressBridge's own provider is auto-discovered, so nothing replaces the line.

Without Laravel, register the aliases yourself, once, after Composer's autoloader:

```php
use Stallyons\PressBridge\Compat\CorcelAliases;

CorcelAliases::register();
```

How the aliases behave:

- **Loaded only when used.** A `Corcel\...` class is aliased the first time your code asks for it, so the aliases cost nothing at boot.
- **Classes and traits.** `Corcel\Model\...`, `Corcel\WooCommerce\...`, `Corcel\Laravel\...`, `Corcel\Concerns\...`, `Corcel\Database`, `Corcel\Shortcode` and `Corcel\Corcel` (now `Stallyons\PressBridge\PressBridge`) map to the same names under `Stallyons\PressBridge\`. So Corcel 7+'s `Corcel\Concerns\Aliases`, `MetaFields`, `OrderScopes` and `Shortcodes` work as they are. The older trait names from before Corcel 7 work too: `Corcel\Traits\AliasesTrait`, `HasMetaFields`, `OrderedTrait` and `ShortcodesTrait`. `Corcel\Model\Collection\MetaCollection` maps to `Model\Meta\MetaCollection`.
- **Off while Corcel is installed.** If `jgrossi/corcel` is still in your `vendor/` folder, nothing is aliased, so the two packages never fight over a class name. Every console boot logs a warning that tells you to remove Corcel or turn the switch off. That includes `schedule:run` and each queue worker start.
- **Not aliased yet.** These have no PressBridge counterpart yet, so code that uses them gets the usual "class not found" error until they arrive:
  - Corcel's ACF classes and `Corcel\Concerns\AdvancedCustomFields` (formerly `Corcel\Traits\HasAcfFields`);
  - `Corcel\Concerns\CustomTimestamps` (formerly `Corcel\Traits\TimestampsTrait`);
  - the WooCommerce traits `Corcel\WooCommerce\Traits\AddressesTrait` and `HasRelationsThroughMeta`.
- **Morph maps.** The aliases don't change what is stored in the database. Polymorphic rows saved with the type `Corcel\Model\Post` won't match the PressBridge class, so register a morph map for them, for example `Relation::morphMap(['Corcel\Model\Post' => \Stallyons\PressBridge\Model\Post::class])`.

Treat the aliases as a bridge: move your code to the `Stallyons\PressBridge\` names when you can. They may be removed in a future major release.

## Doctor

`pressbridge:doctor` checks your setup and prints a table you can paste into a bug report:

```bash
php artisan pressbridge:doctor
php artisan pressbridge:doctor --connection=wordpress_shop
```

Without `--connection`, it checks the connection PressBridge models use. It reports:

| Check | What it shows |
|---|---|
| Connection | The connection name, its driver and how long `select 1` took (including connecting) |
| Table prefix | The prefix, and on a multisite sub-site (`wp_2_`) the base prefix its users and network tables use |
| Core tables | Which of the 12 core WordPress tables are missing or unreadable (either one fails) |
| Multisite | Whether the database holds a network, and which network tables it has |
| WordPress | The `db_version` option, whether any WordPress 6.8+ `$wp$` hashes exist, and `auth.wordpress_version` |
| ACF | How many ACF field groups the site has |
| WooCommerce | The WooCommerce version, the order storage the store uses (`hpos` or `posts`), `woocommerce.order_storage`, and whether order sync is on |
| Password hashes | How many users have each hash format; it warns about legacy MD5 hashes and unknown formats |
| Corcel aliases | Whether `compat.corcel_aliases` is on; it warns when Corcel is still installed |

The doctor only reads. It never prints password hashes, email addresses, option values (other than version numbers and yes/no settings), hosts, user names, passwords or error messages. When something fails, it shows the error type and code only, for example `QueryException (code 1045): could not connect`. The hash formats are counted inside the database, so no hash ever leaves it.

**Exit codes:** `0` when no check fails (warnings are fine), `1` when at least one does. You can use it in a deploy script.

Without Laravel, run the same checks in PHP:

```php
use Stallyons\PressBridge\Diagnostics\Doctor;

$report = (new Doctor)->run(); // or ->run('shop')

foreach ($report->checks() as $check) {
    echo $check->name(), ': ', $check->status(), ', ', $check->detail(), PHP_EOL;
}

exit($report->passed() ? 0 : 1);
```

## Roadmap

| Version | Scope |
|---|---|
| 2.0 | Core models, every password format, application passwords, WooCommerce including HPOS, roles, menus |
| 2.1 | ACF built in, Gutenberg block rendering, `rendered_content`, `pressbridge:from-corcel` |
| 2.2 | Multisite, WooCommerce product writes |
| 1.0 | Legacy line for Laravel 5.1 – 8 |

## Testing

```bash
composer test
```

The suite runs against real WordPress database fixtures from WordPress 4.4 to 7.1.

### Performance and compatibility testing

Two opt-in suites stay out of `composer test`.

**Benchmarks** hold the common read paths to fixed budgets, counted on a real fixture database:

| Check | Budget |
|---|---|
| 100 posts with `with('meta')` | at most 3 queries |
| A menu tree | at most 4 queries cold, 2 warm |
| WooCommerce orders with `withDetails()` | the same number of queries for one order as for all of them (HPOS and posts storage) |
| Password checks through PressBridge | fails only when the median of 15 runs is over the plain PHP primitive by more than 25% and more than 2 ms |

```bash
PRESSBRIDGE_BENCHMARKS=1 PRESSBRIDGE_REQUIRE_DB=1 composer benchmarks
```

**Round-trip:** WordPress itself reads back the data PressBridge writes, on 4.4, 5.9, 6.8 and 7.1. PressBridge writes posts (with dates in a non-UTC site time zone), meta, a featured image, terms and their counts, a comment with meta, a password and an option; then WP-CLI, running real WordPress in its own Docker container, reads each one back and must see the same values, and must accept the password.

```bash
composer roundtrip 7.1                     # needs Docker; starts the database and the WP-CLI container
composer roundtrip 7.1 -- --db=mysql:8.4   # another local database service
```

Benchmarks run on one CI cell; the round-trip runs as its own job (4.4, 5.9, 6.8, 7.1) on every push to `develop` and on manual runs.

## Contributing

Contributions are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md) and our [Code of Conduct](CODE_OF_CONDUCT.md).

## Security

Please report vulnerabilities privately; see [SECURITY.md](SECURITY.md). Don't open public issues for security problems.

## Credits

- Built and maintained by [Stallyons Technologies](https://github.com/stallyons)
- Inspired by and API-compatible with [Corcel](https://github.com/corcel/corcel) by Junior Grossi and contributors (MIT); see [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)
- [All contributors](https://github.com/stallyons/pressbridge/graphs/contributors)

## License

The MIT License (MIT). See [LICENSE](LICENSE).

PressBridge is an independent project and is not affiliated with or endorsed by the WordPress Foundation, Automattic, WooCommerce or WP Engine (ACF). WordPress® and WooCommerce® are trademarks of their respective owners.
