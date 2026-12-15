---
title: Meta
description: Read, write, cast, eager-load and query post, user, term and comment meta with PressBridge.
---

# Meta

[Back to the docs index](../index.md)

Read, write, cast and query post meta. Users, terms and comments use the same meta API.

The rows are `PostMeta`, `UserMeta`, `TermMeta` and `CommentMeta` models, all extending `Meta`. The `meta()` relation is a `MetaRelation`, a Laravel `HasMany` that also remembers which keys `withMeta()` loaded (see [Eager loading](#eager-loading)).

## Meta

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
- Casts are meant for reads. A bulk `update()` or `delete()` through `hasMeta(..., $cast)` puts the cast in the write's WHERE clause, and with MySQL strict mode a value that cannot be cast (an empty `''` price, say) raises an error instead of a warning. `Database::connect()` turns strict mode off, and the [connection in the installation steps](../getting-started/installation.md#add-the-wordpress-connection) keeps `'strict' => false`. For bulk writes, `pluck('ID')` first, then `whereIn('ID', ...)->update(...)`.

Notes:
- Objects are never created from stored meta. Store arrays instead of objects.
- `$post->meta` is a collection whose property access reads meta keys, so `$post->meta->map->value` does not work. Use `$post->meta->map(fn ($m) => $m->value)`.
- Reading an unknown attribute such as `$post->subtitle` loads the post's meta once. When looping over many posts, use `Post::withMeta(['price', 'color'])` (only the keys you read) or `Post::with('meta')` to avoid one query per post. With `Model::preventLazyLoading()` on, Laravel throws for posts loaded as part of a multi-row result; a post fetched on its own (such as with `find()`) still loads its meta lazily.
- Writing meta on a post that is not saved yet throws a `LogicException`.
- Meta keys must be non-empty strings (WordPress refuses `''` and `'0'`). Keys and values are checked before anything is written, so an invalid pair in `saveMeta([...])` or `createMeta([...])` throws an `InvalidArgumentException` and writes nothing. Numeric keys such as `'5'` must be saved one at a time, because PHP turns them into integer array keys.
- If a model event cancels a meta write (a `creating`, `saving` or `updating` listener returns `false`), `saveMeta()` returns `false` and `createMeta()` throws a `RuntimeException`. Pairs written before the cancelled one stay written; wrap the call in a transaction to make it all-or-nothing.

### Meta casts and aliases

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

### Eager loading

```php
Post::withMeta()->get();                        // all meta of every post, in one extra query
Post::withMeta(['price', 'color'])->get();      // only those keys
```

- Reading a key that was not loaded loads all of that post's meta once (one query per post). If you will read keys outside the list across many posts, use `withMeta()` with no keys or `with('meta')` instead. With `Model::preventLazyLoading()` on, Laravel throws instead, for posts loaded as part of a multi-row result; a post fetched on its own (such as with `find()`) loads it lazily.
- Iterating `$post->meta` or counting it sees only the loaded rows; `$post->meta->isComplete()` tells you whether that is everything.
- `with(['meta' => fn ($q) => ...])` returns exactly the rows the closure selects.
- `loadMissing('meta')` keeps a partial load as it is; `with('meta')` loads everything.
- Repeated `withMeta()` calls merge their keys, and `with('meta')` after `withMeta` loads all meta. Collections derived from a partial one (`->where()`, `->filter()`) only hold the loaded rows and do not load the rest.
