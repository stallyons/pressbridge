---
sidebar_position: 2
title: ACF Pro fields
description: "Read ACF Pro repeater, flexible content, clone and gallery fields, options pages and ACF block values with PressBridge."
---

# ACF Pro fields

[Back to the docs index](../index.md) · [ACF fields](acf.md)

PressBridge reads the ACF Pro field types (repeater, flexible content, clone and gallery), options pages and ACF block values straight from the database, typed by each field's definition. They read like the [ACF (free) fields](acf.md): through `$model->acf`, with the same definitions, typed helpers and custom types. There is nothing extra to install or turn on.

ACF Pro 6.8.13 is tested: the test fixtures are built by ACF Pro 6.8.13 itself, and the tests compare every value with what `get_field()` returned on that site.

- [Repeater](#repeater)
- [Flexible content](#flexible-content)
- [Clone](#clone)
- [Gallery](#gallery)
- [Empty and missing values](#empty-and-missing-values)
- [Options pages](#options-pages)
- [ACF blocks](#acf-blocks)
- [Querying rows with `whereAcf()`](#querying-rows-with-whereacf)
- [Queries](#queries)
- [Differences from `get_field()`](#differences-from-get_field)
- [Coming from PressBridge 2.0](#coming-from-pressbridge-20)

| Type | Returns |
|---|---|
| repeater | `Illuminate\Support\Collection` of `Stallyons\PressBridge\Acf\Value\Row`, keys `0..n-1` |
| flexible_content | `Collection` of `Stallyons\PressBridge\Acf\Value\Layout`, keyed by row number |
| clone (seamless or group display) | `Stallyons\PressBridge\Acf\Value\Group`, keyed by the cloned fields' own names |
| gallery | `Stallyons\PressBridge\Acf\Field\Gallery`, a Collection of `Field\Image` and `Field\File` |

All of them are read-only. Each sub-field inside them is typed by its own definition, as a top-level field is: a number is an `int` or `float`, an image a `Field\Image`, a relationship a Collection of posts. Containers nest to any depth you will meet (repeaters in flexible layouts in groups, and so on); past 32 levels a value comes back raw.

## Repeater

```php
$team = $post->acf->team;               // Collection of Value\Row

foreach ($team as $member) {
    echo $member->name;                 // a text sub-field
    echo $member->photo?->url;          // an image sub-field: Field\Image
    echo $member->index();              // the row number: 0, 1, 2...
}

$team->first()->name;
$team[0]['name'];                       // array access works too
$post->acf->repeater('team');           // the typed helper
```

The rows come from the row count ACF stores under the field's name, in order. Rows past that count (left behind by a direct database edit) are never read. A count larger than the model's meta can hold (a corrupt or hand-edited count) is cut down: all the repeaters within one value, nested ones included, build no more rows in all than the model has meta rows, so a bad count can't make a read hang.

A `Row` reads like a [group](acf.md#field-types): sub-fields as properties (`$row->name`) or array keys (`$row['name']`), `foreach` over its values, `isset()`, and `index()` for its row number.

**`toArray()` is shallow.** `$row->toArray()` and `$team->toArray()` give arrays of the sub-field values, but the values keep their types: an image sub-field is still a `Field\Image`, a relationship still a Collection of posts, a nested repeater still a Collection of `Row`. So `$team->toArray()[0]['name']` works as it did with `corcel/acf`. `json_encode($team)` (or returning the value from a Laravel route) gives plain JSON data all the way down.

## Flexible content

```php
foreach ($post->acf->sections as $section) {    // Collection of Value\Layout
    echo match ($section->layout()) {           // the layout name, e.g. "hero"
        'hero' => '<h2>'.e($section->heading).'</h2>',
        'quote' => '<blockquote>'.e($section->text).'</blockquote>',
        default => '',
    };
}

$post->acf->flexibleContent('sections');        // the typed helper, also ->flexible('sections')
```

A `Layout` is a row (`$layout->heading`, `$layout['heading']`, `$layout->index()`) that also knows its layout: `$layout->layout()` and `$layout->getType()` give its name, and so does `$layout['acf_fc_layout']`.

- **Hidden rows.** A row hidden (disabled) in the admin is left out, as `get_field()` leaves it out, and the other rows keep their row numbers as keys: with row 1 hidden, the keys are `0, 2, 3`. Call `->values()` to number them `0..n-1`.
- **Deleted layouts.** A row whose layout was later removed from the field keeps its place, with its name and no values.
- **Looping versus `toArray()`.** `foreach ($layout as $name => $value)` gives only the sub-field values. `$layout->toArray()` and `json_encode($layout)` start with `acf_fc_layout` (the layout name), then the sub-field values: the keys `get_field()` gives. `toArray()` is shallow, as for [repeater rows](#repeater).
- **`type` and `fields`.** For code written for Corcel's ACF add-on, `$layout->type` gives the layout name and `$layout->fields` a `Value\Group` of the values (`$layout->fields->heading`). When the layout has a sub-field named `type` or `fields`, that sub-field wins: `$layout->type` is then the sub-field's value. `layout()` and `getType()` always give the name, so prefer them.

## Clone

A clone field comes back as a `Value\Group` keyed by the names of the fields it clones, in both display modes (seamless and group) and with or without "prefix field names":

```php
$post->acf->seo->meta_title;            // the clone "seo" clones a field named "meta_title"
$post->acf->seo['meta_title'];
$post->acf->clone('seo');               // the typed helper
```

- **Seamless clones without prefixed names** store the cloned fields under their own names, so those fields also read directly: `$post->acf->meta_title`. Two such clones of the same field on one post share one stored value, the last one saved, as in `get_field()`.
- **Inside a repeater row, a flexible layout or a group**, a seamless clone's fields sit directly in the row (`$row->meta_title`; with prefixed names `$row->seo_meta_title`, as `get_field()` gives them), and a group-display clone is a `Value\Group` under the clone's name (`$row->seo->meta_title`).
- **Definitions** are read from the database and from local JSON, whether the JSON holds the clones expanded (as ACF writes them) or only the clone settings.
- **Loops are bounded.** A clone that clones itself, directly or through other fields, stops at the repeat. One field value expands at most a few hundred clones within clones (beyond one per stored row), so no definition can make a read or `json_encode()` run away.
- **Serializing.** Clone values serialize (for the cache or queued jobs) as plain values.

## Gallery

```php
$gallery = $post->acf->photos;          // Field\Gallery, a Collection

foreach ($gallery as $item) {
    echo $item->url;                    // Field\Image for images, Field\File for anything else
}

$gallery->count();
$gallery->first()?->size('medium');
$post->acf->gallery('photos');          // the typed helper
```

The items are in the order the editor saved them. An attachment whose MIME type is `image/*` is a `Field\Image`; any other file (a PDF, a text file) is a `Field\File`, which Corcel's ACF add-on left out. Attachments that no longer exist are skipped. For code written for Corcel, `$gallery->get()` with no argument returns the gallery itself; `$gallery->get(0)` is the first item, as on any Collection.

## Empty and missing values

PressBridge returns something you can loop over where `get_field()` returns `false`, `""` or `null`, so `foreach` and `->isEmpty()` always work.

| Case | PressBridge | `get_field()` |
|---|---|---|
| Repeater saved with no rows | Empty Collection | `false` |
| Flexible content saved with no rows | Empty Collection | `false` |
| Gallery saved empty | Empty `Gallery` | `false` |
| Clone whose fields are all empty | A `Group` whose values are `null` | A group of empty values |
| Relationship (and other list fields) saved empty | Empty Collection | `""` |
| Sub-field with no stored row, inside a repeater row or layout | `null` | `""` |
| Field never saved on this post, term, user, comment or options post_id (no `_{name}` reference row) | `null` | An empty value built from the field group (`false`, `""` or a group of empty values) |
| Repeater count larger than the rows stored | Rows up to the count, their missing sub-fields `null` | Rows up to the count |

Test for "no rows" with `->isEmpty()`, not `=== false`. A field that was never saved has no reference row, so PressBridge can't tell that it is an ACF field and reads `null`, as in 2.0. The typed helpers still give the empty container: `$post->acf->repeater('team')` is an empty Collection and `$post->acf->gallery('photos')` an empty `Gallery`.

## Options pages

ACF stores an options page's fields in the options table, not in post meta. `Acf::options()` reads them:

```php
use Stallyons\PressBridge\Acf\Acf;

$options = Acf::options();                    // post_id "options"
$options->footer_text;
$options->social_links;                       // a repeater: Collection of Row
$options->all();

Acf::options('acme_settings')->phone;         // a custom or sub-page post_id
Acf::options('options', 'wordpress_blog');    // another connection; its table prefix applies
```

Fields read as they do on posts, with the same types, helpers and definitions.

- **`options` and `option`** are the same post_id in ACF: both read the same rows.
- **Custom post_ids.** An options page or sub-page registered with its own `post_id` stores its fields under that post_id; pass it to `Acf::options()`.
- **One query per reader.** The reader loads all of its post_id's rows in one query on its first read. Keep it in a variable to read several fields, as above.
- **Refused post_ids.** An empty post_id, or one with characters other than letters, digits, `_` and `-`, throws `InvalidArgumentException`. So do post_ids that name a post, term, user or comment: a number (`12`), or lowercase letters and underscores followed by `_` and a number (`term_3`, `user_1`, `footer_2`), because ACF reads that shape as an object ID and stores those values in meta. Read those through `$post->acf`, `$term->acf` and so on. To use a name like `footer_2` for an options page, give it a capital letter or no trailing number (`Footer_2` and `footer_two` are accepted).
- **Prefix overlap.** ACF names an options row `{post_id}_{field}`, so a short post_id's rows share a start with a longer post_id's: `Acf::options('acme')` also loads the rows of `acme_extra`. Values are unaffected (each field is still found by its full name); it only adds rows to the query and can add extra keys to `all()`.
- **A field never saved under this post_id** reads `null` (see [Empty and missing values](#empty-and-missing-values)).
- `whereAcf()` filters posts, so it doesn't apply to options.

## ACF blocks

In a [block renderer](content.md#acf-blocks), `$context->acf($block)` gives the block's fields, typed as post fields are:

```php
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\BlockRenderer;
use Stallyons\PressBridge\Blocks\RenderContext;

final class TeamBlock implements BlockRenderer
{
    public function render(Block $block, RenderContext $context): string
    {
        $fields = $context->acf($block);

        return view('blocks.team', [
            'heading' => $fields->heading,      // a string
            'members' => $fields->members,      // a repeater: Collection of Row, ->photo a Field\Image
            'photos' => $fields->photos,        // a gallery: Field\Gallery
        ])->render();
    }
}
```

The values come from the block's `data` attribute (`$block->attrs['data']`), where ACF stores each field with its `_{name}` reference, in the same flattened shape as meta rows (`members_0_name`). Definitions and linked posts and attachments are read on the rendered post's connection. Reading the block's fields runs no meta query.

**Data without references.** Block data saved without the `_{name}` reference keys (for example written by a script, in a nested shape) has nothing that says which field it is, so it reads as `null`, where `get_field()` inside the block returns the stored value. The value stays available: `$fields->raw('members')` or `$block->attrs['data']['members']`.

## Querying rows with `whereAcf()`

A `*` in the field name passed to `Post::whereAcf()` stands for a row number, so you can filter posts on a repeater or flexible content sub-field in any row. Nested rows work too, and so does every operator, `contains` included:

```php
Post::whereAcf('team_*_name', 'Ann')->get();                // any row of the team repeater
Post::whereAcf('sections_*_entries_*_text', 'like', '%sale%')->get();
Post::whereAcf('team_*_links', 'contains', 42)->get();
```

- Every other character of the name is matched as it is. ACF field names can't contain `*`, so names without one work exactly as before.
- Write one `*` for each row number. `**` is not a wider wildcard: on MySQL and MariaDB it needs a row number of two or more digits (rows 10 and up).
- The wildcard needs MySQL, MariaDB or SQLite; other databases throw `InvalidArgumentException`. On SQLite a `*` is a digit followed by anything, so `team_*_name` also matches `team_0_x_name`. PressBridge uses SQLite for fast tests only.
- **It matches stored rows.** A row past the repeater's row count, left behind by a direct database edit, or a flexible content row hidden in the admin, can still match. The query also can't tell you which row matched. Rows saved through ACF are fine: ACF deletes rows when a repeater shrinks.

## Queries

- **Meta.** Values come from the model's `meta` relation. With `Post::with('meta')`, reading repeater, flexible content and clone values of plain fields on a whole collection runs no meta queries. Without it, each model loads its meta once, as for any field. With `withMeta()`, list every key the value stores (each row's sub-fields and their `_` reference keys) and reading it runs no meta query either. A repeater whose stored count is larger than the rows loaded loads the rest of the model's meta once, to check the count.
- **Large values.** Each stored value is found through an index of the model's meta keys, so reading a repeater or flexible content value takes time in line with its number of rows.
- **Linked rows.** Inside one repeater, flexible content, clone or group value, the images, files, galleries, posts, terms and users its rows point at load once per type for the whole value: one query for the attachments (plus one for their meta), one for the posts, one for the terms and one for the users. A repeater of 25 rows with an image and a relationship in each costs 3 queries, whatever the number of rows. A gallery loads in two queries (attachments, then their meta), per 1,000 attachments.
- **Shared instances.** Rows of one value that point at the same post, attachment, term or user share one model instance, as Eloquent's eager loading does. A change you make to that model shows in every row of the value that holds it. Two separate reads (`$post->acf->team` twice) build separate values.
- **Options.** One query per `Acf::options()` reader for all its fields.
- **Definitions.** All field definitions are read in one query per connection and kept for the process, as for ACF (free) fields.

Values are built when you read the field, and nothing is cached on the model.

## Differences from `get_field()`

PressBridge does not run WordPress, so a few results differ from what `get_field()` returns on the site:

| Case | PressBridge | `get_field()` |
|---|---|---|
| Empty repeater, flexible content or gallery | Empty Collection (or empty `Gallery`) | `false` |
| Relationship saved empty | Empty Collection | `""` |
| Field never saved (no reference row) | `null` | An empty value from the field group |
| Missing sub-field in a row | `null` | `""` |
| Block data without `_{name}` references | `null`; `raw()` keeps the value | The stored value |
| Repeater and flexible rows | `Row` and `Layout` objects (property and array access) | Arrays |
| Flexible layout name | `layout()`, `getType()`, `['acf_fc_layout']` | `['acf_fc_layout']` |
| Images, files and gallery items | `Field\Image` / `Field\File`, whatever the return format | Depends on the return format (array, URL or ID) |
| Other display settings (wysiwyg filters, select labels, "new lines") | Not applied: values are typed, not formatted | Applied |

## Coming from PressBridge 2.0

PressBridge 2.0 returned the raw stored value for these types: the row count for a repeater, the list of layout names for flexible content, an empty string for a clone and the list of IDs for a gallery. They now come back typed. To keep the 2.0 value for a field, read it raw, or register a type that returns the raw value:

```php
$post->acf->raw('team');                                   // "3": the stored row count

Acf::registerType('repeater', fn ($raw) => $raw);           // every repeater returns its raw value again
```

A type registered with `Acf::registerType()` always wins over the built-in one. See [Custom field types](acf.md#custom-field-types).
