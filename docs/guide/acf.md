# ACF fields

[Back to the docs index](../README.md)

PressBridge reads Advanced Custom Fields (ACF, the free plugin) values straight from the database, typed by each field's definition. There is no extra package to install, and the public names are the ones `corcel/acf` used, so Corcel code keeps working. ACF Pro field types are not supported yet: see [Limits](#limits).

## Reading fields

Every post model (`Post`, `Page`, `Attachment`, your own post types, WooCommerce products), `Term`, `Taxonomy` (`Category`, `Tag` and your own), `User` and `Comment` has `->acf`:

```php
$post->acf->subtitle;                 // "A short subtitle"
$post->acf->hero->url;                // an image field: Field\Image
$post->acf->related;                  // a relationship field: Collection of posts, in stored order
$post->acf->event_date;               // a date picker: Carbon at 00:00:00, or null when empty
$post->acf->details->venue;           // a group field: its sub-field "venue"
```

A field is read by its name. ACF stores the value in a meta row named after the field and a reference row `_{name}` holding the field key (`field_…`). Without that reference row the name isn't an ACF field and reads as `null`, as in Corcel. With it, the value is typed by the field's definition (see [Field types](#field-types)).

**Typed helpers** name the type to cast as, whatever the definition says. For most types they skip the definition lookup. The container helpers `group()`, `repeater()` and `flexibleContent()` (also `flexible()`) still use the definition the reference row names, for their sub-fields and layouts; without one, `repeater()` and `flexible()` build their rows from the stored names. The method is the type in camelCase, plus Corcel's short names (`img`, `boolean`, `post`, `term`, `editor`, `embed`):

```php
$post->acf->text('subtitle');
$post->acf->image('hero');            // or ->img('hero')
$post->acf->datePicker('event_date');
$post->acf->number('capacity');
$post->acf->postObject('landing');    // the post model, even for a page_link field
```

A helper called without a field name throws `Stallyons\PressBridge\Acf\Exception\MissingFieldNameException` (Corcel's class name). A method that names no known type throws `BadMethodCallException`.

**Other reader methods:**

```php
$post->acf->get('subtitle');          // the same as $post->acf->subtitle
$post->acf->raw('capacity');          // "42": the stored value, unserialized safely, no cast
$post->acf->has('subtitle');          // true when the reference row exists
$post->acf->definition('subtitle');   // the field definition array, or null
$post->acf->all();                    // every ACF field on the model, by name, typed
isset($post->acf->subtitle);          // true when the value isn't null
```

`all()` leaves a group's sub-fields out: they are read through their group. When a definition can't be found, `all()` returns that field's raw value, and a group's sub-fields then show up as their own top-level keys (`details_venue`), because nothing says they belong to a group.

The reader behind `->acf` is `Stallyons\PressBridge\Acf\AdvancedCustomFields`, the class name Corcel used. The models get `->acf` from the trait `Stallyons\PressBridge\Concerns\AdvancedCustomFields` (`getAcfAttribute()`).

## Field types

| Type | Returns | Empty or missing |
|---|---|---|
| text, textarea, email, url, password, wysiwyg, oembed, color_picker | The string as stored | `null` when there is no value row; `''` stays `''` |
| number, range | `int`, or `float` when the stored value has a decimal part | `null` for `''` |
| true_false | `bool` | `false` |
| select, radio, button_group | The stored value (a string); with "multiple", an array of strings | `null` / `[]` |
| checkbox | An array of strings | `[]` |
| link | An array (`title`, `url`, `target`) | `null` |
| google_map | An array (`address`, `lat`, `lng`, `zoom`, and whatever else is stored) | `null` |
| image | `Field\Image`: `url`, `width`, `height`, `filename`, `description`, `mime_type`, the `attachment` model, `size($name, $useOriginalFallback = false)`; as a string, its URL | `null` |
| file | `Field\File`: `url`, `title`, `filename`, `description`, `caption`, `mime_type`, the `attachment` model; as a string, its URL | `null` |
| post_object | The post model (its registered post type class); with "multiple", a Collection in stored order | `null` / empty Collection |
| relationship | A Collection of post models in stored order; posts that no longer exist are skipped | Empty Collection |
| page_link | WordPress's plain link: `{home}/?page_id={id}` for a page, `{home}/?p={id}` for other post types (`home` from the options table). A stored URL (an archive link) comes back as is. With "multiple", an array | `null` |
| taxonomy | A Collection of `Term` models in stored order; a single `Term` when the field shows a select or radio list | Empty Collection / `null` |
| user | The `User` model; with "multiple", a Collection | `null` / empty Collection |
| date_picker | `Carbon` at 00:00:00 | `null` (not "now") |
| date_time_picker | `Carbon` | `null` |
| time_picker | `Carbon` today at the stored time | `null` |
| group | `Value\Group` (see below) | A group whose sub-fields are `null` |
| repeater | A Collection of `Stallyons\PressBridge\Acf\Value\Row`, keys `0..n-1`, rows from the stored row count; each row reads like a group and `$row->index()` gives its row number | Empty Collection (where `get_field()` gives `false`, `""` or `null`) |
| flexible_content | A Collection of `Stallyons\PressBridge\Acf\Value\Layout`, one per stored layout, keyed by row number. Rows hidden in the admin are left out and keep their gap in the keys, as in `get_field()` (`->values()` renumbers them) | Empty Collection |
| clone | `Value\Group` of the cloned fields' values, keyed by the **source** field names, in both display modes (see below) | A group whose sub-fields are `null` |
| gallery | `Field\Gallery`: a Collection of the attachments in stored order, `Field\Image` for an image and `Field\File` for any other file; attachments that no longer exist are skipped (see below) | Empty `Gallery` |
| any type, never saved on this object or options post_id (no `_{name}` reference row) | `null`, where `get_field()` builds an empty value from the field group (`false`, `""`, or a group of empty sub-fields) | `null` |

**Unknown types return the raw value.** A type PressBridge doesn't know (a third-party add-on's type), or a field whose definition can't be found, returns the stored value, safely unserialized: never an exception, and never an object built from serialized data.

**Options pages.** `Acf::options()` reads the fields ACF stores in the options table for an options page: `Acf::options()->footer_text` (post_id `options`, which `option` shares), `Acf::options('acme_settings')->phone` for a custom or sub-page post_id, and `Acf::options('options', 'wordpress')` to name the connection. Fields read as on posts. The reader loads all of the post_id's rows in one query on its first read, so keep it to read several fields. Numeric post_ids (`12`, `term_3`, `user_1`) are refused: read those through `$post->acf`, `$term->acf` and so on. A short post_id also loads the rows of longer post_ids that start with it (`pbp` loads `pbp_custom_…`), as ACF names them `{post_id}_{name}`: values are unaffected, it only adds rows and extra `all()` keys.

**Dates and times are site-local wall time.** ACF stores them without a timezone, so they come back as Carbon in your app's default timezone with no conversion.

**Values are typed, not formatted.** PressBridge does not run WordPress, so a field's "return format", wysiwyg filters and "new lines" setting are not applied: a select returns the stored value, not its label; a wysiwyg returns the stored HTML; an image returns `Field\Image`, whatever the return format says.

**Groups.** A group comes back as `Stallyons\PressBridge\Acf\Value\Group`. Each sub-field is typed by its own definition, read from the `{group}_{sub}` meta row. Read sub-fields as properties (`$group->venue`), as array keys (`$group['venue']`), by looping over it, or with `toArray()` / `json_encode()`. `toArray()` keeps the typed values as they are: an image sub-field is still a `Field\Image` and a post object still a model. A group is read-only.

**Flexible content.** Each `Value\Layout` is a repeater row (`$layout->heading`, `$layout['heading']`, `$layout->index()`) that also knows its layout: `$layout->layout()` and `$layout->getType()` give the layout name. `toArray()` and `json_encode()` start with `acf_fc_layout` (the layout name), then the sub-field values, the keys `get_field()` gives; looping over a layout (`foreach`) gives only the sub-field values. A row whose layout was deleted from the field keeps its place, with its name and no values. For code written for Corcel's ACF add-on, `$layout->type` gives the layout name and `$layout->fields` a `Value\Group` of its values, unless the layout has a sub-field named `type` or `fields`: a sub-field always wins, while `layout()` always gives the name.

**Clones.** A clone field, in seamless or group display, comes back as a `Value\Group` keyed by the names of the fields it clones (`$post->acf->seo->meta_title`), never by the prefixed names. Without "prefix field names", the cloned fields are stored under their own names, so they also read directly (`$post->acf->meta_title`), and two such clones of the same field on one post share one value: the last one saved, as in `get_field()`. In a repeater row, a flexible layout or a group, a seamless clone's fields sit directly in the row (`$row->meta_title`; with prefixed names, `$row->seo_meta_title`, as `get_field()` gives them), while a group-display clone is a `Value\Group` under the clone's name (`$row->seo->meta_title`). Definitions work from the database and from local JSON, whether the JSON holds the clones expanded (as ACF writes them) or only the clone settings. A clone that clones itself, directly or through other fields, stops at the repeat instead of looping, and one field value expands at most a few hundred clones within clones (beyond one per stored row), so such a definition can't make a read or `json_encode()` run away. Clone values serialize (for the cache or queued jobs) as plain values.

**Images and files** come back as `Stallyons\PressBridge\Acf\Field\Image` and `Stallyons\PressBridge\Acf\Field\File`, Corcel's class names. `$image->size('medium')` gives the image at a size recorded in the attachment metadata; an unknown size gives the thumbnail, or the original image when the second argument is `true`. `echo $image` prints its URL.

**Galleries** come back as `Stallyons\PressBridge\Acf\Field\Gallery`, a Collection, so `foreach`, `count()`, `->first()` and `->map()` work as on any Collection. Each item is a `Field\Image` when the attachment's MIME type is `image/*`, else a `Field\File` (a PDF, a text file): Corcel's ACF add-on left those out. The attachments and their meta load in two queries (per 1,000 attachments). For code written for Corcel, `$gallery->get()` with no argument returns the gallery itself; `$gallery->get(0)` is the first item.

## Terms, taxonomies, users and comments

```php
$term->acf->color;                    // termmeta
$category->acf->color;                // a Taxonomy reads its term's fields
$user->acf->twitter;                  // usermeta, under the plain field name
$comment->acf->rating;                // commentmeta
```

## Loading fields for many posts

The reader reads from the model's `meta` relation. Eager-load it, and reading any number of plain fields (text, number, select, date and so on) on every post runs no extra queries:

```php
$posts = Post::published()->with('meta')->get();

foreach ($posts as $post) {
    echo $post->acf->subtitle, $post->acf->capacity;
}
```

Terms, taxonomies, users and comments load the same way: `Category::with('meta')->get()`, `Term::with('meta')`, `User::with('meta')`, `Comment::with('meta')`.

Every read needs two rows: the value and its `_{name}` reference row. To load only some keys, name both: `Post::withMeta(['subtitle', '_subtitle'])`. A partial `withMeta('subtitle')` on its own makes each post run a query for the reference row, and throws `LazyLoadingViolationException` under `Model::preventLazyLoading()`. When in doubt, use `with('meta')`.

Field definitions are read once per process (see below). A field that points at other rows (image, file, post object, relationship, taxonomy, user, page link), read on its own, runs one query each time it is read (one `whereIn` for a list), and none when it holds no ID. An image or file loads its attachment's meta with it (a second query), and a page link that found its posts runs a second query for the `home` option.

Inside a group, repeater, flexible content or clone value, these rows load once per type for the whole value: one query for all the attachments (plus one for their meta), one for all the posts, one for the terms and one for the users, however many rows or sub-fields point at them. A repeater of 25 rows with an image and a relationship in each costs 3 queries. Rows of the value that point at the same post, attachment, term or user share one model instance, as Eloquent's eager loading does, so a change to that model in your code shows in every row of the value that holds it. Every row's targets load when the value is read, even if your code then uses only some rows. Containers that a clone copies are built when they are read, and their targets load then.

## Linked posts are not filtered by status

Post object, relationship and page link fields return the posts they point at whatever their status, as Corcel did: drafts, private posts and trashed posts come back too. Filter them when that matters:

```php
$post->acf->related->where('post_status', 'publish');
```

## Querying posts by field

`Post::whereAcf()` filters posts by a field's stored value. The field name is the meta key; a group's sub-field is `group_sub`.

```php
Post::whereAcf('color', 'green')->get();          // "=" with two arguments
Post::whereAcf('capacity', '>', 40)->get();       // any hasMeta() operator, same meaning
Post::whereAcf('related', 'contains', 42)->get(); // an ID in a stored list
```

`contains` takes an ID of 1 or more (an integer, a string of digits or a model) and finds it in a relationship, taxonomy, user or multiple post object list, whether it is stored as `"42"` or `42`. 142 never matches 42.

- **MySQL and MariaDB:** `contains` looks for digit IDs in lists of IDs, and only matches list values, never list positions. A list that holds a non-digit value before the ID doesn't match.
- **SQLite:** `contains N` can also match any list with more than N entries, whatever its values, because it can't tell a value from a list position. PressBridge uses SQLite for fast tests only; WordPress runs on MySQL or MariaDB.

Other operators follow `hasMeta()`: `!=` matches posts that have the field with another value, not posts without it.

A `*` in the name stands for a row number, so you can filter on a repeater or flexible content sub-field in any row. Nested rows work too, and so does every operator, `contains` included:

```php
Post::whereAcf('team_*_name', 'Ann')->get();                // any row of the team repeater
Post::whereAcf('sections_*_entries_*_text', 'like', '%sale%')->get();
Post::whereAcf('team_*_links', 'contains', 42)->get();
```

Every other character of the name is matched as it is. ACF field names can't contain `*`, so names without one work exactly as before. The wildcard needs MySQL, MariaDB or SQLite; other databases throw `InvalidArgumentException`. On SQLite a `*` is a digit followed by anything, so `team_*_name` also matches `team_0_x_name`.

## Where field definitions come from

To know a field's type, PressBridge looks up its definition by field key (`field_…`) in three places, in this order:

1. **The database:** the `acf-field` posts ACF writes when you build field groups in the admin. All of them are read in one query the first time a definition is needed, then kept for the process, per connection and table prefix (each multisite site has its own).
2. **Local JSON:** the field-group files ACF saves to an `acf-json` folder (one group per file), and files from ACF's Tools export (a list of groups in one file). Only `*.json` files are read; a missing folder or a file that isn't valid JSON is skipped.
3. **PHP groups:** field groups you register in code, in the same array shape as ACF's local field groups.

Point PressBridge at your JSON folders in `config/pressbridge.php`:

```php
'acf' => [
    'json_paths' => [base_path('../wordpress/wp-content/themes/my-theme/acf-json')],
],
```

Without Laravel, or to register groups in code, use the `Acf` class:

```php
use Stallyons\PressBridge\Acf\Acf;

Acf::useJsonPaths(['/var/www/wordpress/wp-content/themes/my-theme/acf-json']);

Acf::registerFieldGroup([
    'key' => 'group_event',
    'title' => 'Event',
    'fields' => [
        ['key' => 'field_event_date', 'name' => 'event_date', 'type' => 'date_picker'],
    ],
]);

Acf::flush();             // forget cached definitions (long-running workers, tests)
Acf::forgetFieldGroups(); // also forget the groups registered above (tests)
```

`Acf::flush()` makes the next read see field groups changed in the admin or in local JSON. Groups registered with `Acf::registerFieldGroup()` stay registered, so a worker can flush without losing the groups a service provider registered at boot. `Acf::forgetFieldGroups()` removes those too, for test teardown.

When `json_paths` in the config lists folders, it wins over `Acf::useJsonPaths()`. `php artisan pressbridge:doctor` shows how many field definitions PressBridge finds and whether each JSON folder exists (see [Doctor](doctor.md)).

## Custom field types

Register a caster for your own type, or replace a built-in one. It receives the stored value (already unserialized, or `null` when there is no value row), the field definition, the model and the reader:

```php
use Illuminate\Database\Eloquent\Model;
use Stallyons\PressBridge\Acf\Acf;

Acf::registerType('table', fn ($raw, ?array $field, Model $owner) => json_decode((string) $raw, true));
```

Or give the name of a class implementing `FieldType`; in Laravel it is resolved through the container, so its constructor can take dependencies:

```php
use Stallyons\PressBridge\Acf\FieldType;

Acf::registerType('table', TableType::class);
```

A registered type works as a typed helper too: `$post->acf->table('prices')`. The registry is process-wide. `Acf::resetTypes()` forgets custom types and restores the built-in ones (for tests).

## Turning the reader off

In Laravel, set `pressbridge.acf.enabled` to `false`. Without Laravel, call `Acf::enable(false)`; the config key wins when it is set. With the reader off, reading `->acf` throws `Stallyons\PressBridge\Acf\Exception\AcfDisabled`.

## Limits

- **ACF Pro types are not supported yet.** Repeater, flexible content, clone and gallery fields, and options pages, return their raw stored values for now (options page values live in the options table: read them with `Option::get()`). Support needs an ACF Pro licence for the test fixtures and is planned for a later release.
- **Values are not formatted the way WordPress formats them for display**: no return formats, no wysiwyg filters, no "new lines" conversion, no shortcodes in text fields.
- **Reading only.** Writing ACF values isn't supported, as in Corcel.
- **A `*` in `whereAcf()` matches stored rows.** A row past the repeater's row count, left behind by a direct database edit, or a flexible content row hidden in the admin, can still match. The query also can't tell you which row matched. Rows saved through ACF are fine: ACF deletes rows when a repeater shrinks.
- **Location rules are ignored.** A value is read whenever its reference row exists, wherever the field group applies.
