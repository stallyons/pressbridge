# ACF fields

[Back to the docs index](../README.md)

## Where field definitions come from

To know a field's type, PressBridge looks up its definition by field key (`field_…`) in three places, in this order:

1. **The database:** the `acf-field` posts ACF writes when you build field groups in the admin. All of them are read in one query the first time a definition is needed, then kept for the process, per connection and table prefix (each multisite site has its own).
2. **Local JSON:** the field-group files ACF saves to an `acf-json` folder. Only `*.json` files with a `fields` list are read; a missing folder or a file that isn't valid JSON is skipped.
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

Acf::flush(); // forget cached definitions and registered groups (long-running workers, tests)
```

When `json_paths` in the config lists folders, it wins over `Acf::useJsonPaths()`.

## Field types

Each field's value is typed by its definition's `type`. Dates and times are site-local wall time: they come back as Carbon in your app's default timezone, with no conversion. An empty date is `null`, not "now". A type PressBridge doesn't know (including ACF Pro types for now) returns the stored value, safely unserialized. The reader behind `$post->acf` is `Stallyons\PressBridge\Acf\AdvancedCustomFields`, the same class name Corcel used; a typed helper called without a field name throws `MissingFieldNameException`.

Images and files come back as `Stallyons\PressBridge\Acf\Field\Image` and `Stallyons\PressBridge\Acf\Field\File` (Corcel's class names): `url`, `filename`, `mime_type`, the `attachment` model, and `$image->size('medium')` for a recorded size. Post object, relationship, taxonomy and user fields come back as models (relationships and multiple values as a Collection, in stored order); a page link is the plain `{home}/?page_id=` or `{home}/?p=` URL. These targets are not filtered by status: drafts and trashed posts come back too. A group comes back as `Stallyons\PressBridge\Acf\Value\Group`: read its sub-fields as properties, array keys or with `toArray()`.

`Post` (and every class extending it), `Term`, `Taxonomy` (`Category`, `Tag` and your own), `User` and `Comment` get `->acf` from the trait `Stallyons\PressBridge\Concerns\AdvancedCustomFields`. Set `pressbridge.acf.enabled` to `false` to turn the reader off; reading `->acf` then throws `AcfDisabled`.

### Custom field types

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

The registry is process-wide. `Acf::resetTypes()` forgets custom types and restores the built-in ones (for tests).

## Querying posts by field

`Post::whereAcf()` filters posts by a field's stored value. The field name is the meta key; a group's sub-field is `group_sub`.

```php
Post::whereAcf('pb_select', 'green')->get();             // "=" with two arguments
Post::whereAcf('pb_number', '>', 40)->get();             // any hasMeta() operator, same meaning
Post::whereAcf('pb_relationship', 'contains', 42)->get(); // an ID in a serialized list
```

`contains` takes an ID of 1 or more (an integer, a string of digits or a model) and finds it in a relationship, taxonomy, user or multiple post object list, whether stored as `"42"` or `42`; 142 never matches 42. On MySQL and MariaDB only list values match. On SQLite an integer ID can also match a list position: `contains 2` matches any list of three or more entries stored as integers. Other operators follow `hasMeta()`: `!=` matches posts that have the field with another value, not posts without it.
