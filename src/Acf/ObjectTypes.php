<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\Support\Prefetch;
use Stallyons\PressBridge\Acf\Value\Group;
use Stallyons\PressBridge\Model as PressBridgeModel;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Support\SiteOptions;

/**
 * The casters of the ACF types that point at other rows (image, file,
 * post_object, relationship, page_link, taxonomy, user) and of groups.
 *
 * Targets are read from the owner's connection and table prefix and are not
 * filtered by status: one query per field value for the targets, plus one
 * for the attachment's meta on an image or file, and the home option on a
 * page link. Lists keep the stored order and skip IDs that no longer exist.
 * Within a container value, the targets of all its rows are loaded first
 * (see Prefetch) and the casters read them from there.
 *
 * @internal
 */
final class ObjectTypes
{
    /** The taxonomy field appearances that hold one term. */
    private const SINGLE_TERM_APPEARANCES = ['select', 'radio'];

    /**
     * The most IDs one query binds: well under the bound parameter limits
     * of SQLite (32,766) and MySQL / MariaDB (65,535).
     */
    private const CHUNK = 1000;

    /** The class each built-in object type reads its targets as. */
    private const TARGETS = [
        'image' => Attachment::class,
        'file' => Attachment::class,
        'gallery' => Attachment::class,
        'post_object' => Post::class,
        'relationship' => Post::class,
        'page_link' => Post::class,
        'taxonomy' => Term::class,
        'user' => User::class,
    ];

    /** The types that hold one target, never a list. */
    private const SINGLE = ['image', 'file'];

    /**
     * The target class and IDs a stored value of a built-in object type
     * points at (the IDs its caster would look up), or null for any other
     * type.
     *
     * @return array{class-string<PressBridgeModel>, list<int>}|null
     */
    public static function targets(string $type, mixed $raw): ?array
    {
        $class = self::TARGETS[$type] ?? null;

        if ($class === null || ! Types::isBuiltIn($type)) {
            return null;
        }

        if (in_array($type, self::SINGLE, true) && is_array($raw)) {
            return [$class, []];
        }

        return [$class, self::ids($raw)];
    }

    /**
     * @return array<string, callable>
     */
    public static function casters(): array
    {
        return [
            'image' => static function (mixed $raw, ?array $field, Model $owner): ?Image {
                $attachment = self::attachment($owner, $raw);

                return $attachment === null ? null : new Image($attachment);
            },
            'file' => static function (mixed $raw, ?array $field, Model $owner): ?File {
                $attachment = self::attachment($owner, $raw);

                return $attachment === null ? null : new File($attachment);
            },
            'post_object' => static fn (mixed $raw, ?array $field, Model $owner): mixed => self::oneOrMany(
                $raw,
                self::multiple($raw, $field),
                static fn (array $ids): Collection => self::find($owner, Post::class, 'ID', $ids)
            ),
            'relationship' => static fn (mixed $raw, ?array $field, Model $owner): Collection => self::find($owner, Post::class, 'ID', self::ids($raw)),
            'page_link' => static fn (mixed $raw, ?array $field, Model $owner): mixed => self::pageLink($raw, $field, $owner),
            'taxonomy' => static function (mixed $raw, ?array $field, Model $owner): mixed {
                $single = $field === null
                    ? is_scalar($raw)
                    : in_array($field['field_type'] ?? null, self::SINGLE_TERM_APPEARANCES, true);

                return self::oneOrMany($raw, ! $single, static fn (array $ids): Collection => self::find($owner, Term::class, 'term_id', $ids));
            },
            'user' => static fn (mixed $raw, ?array $field, Model $owner): mixed => self::oneOrMany(
                $raw,
                self::multiple($raw, $field),
                static fn (array $ids): Collection => self::find($owner, User::class, 'ID', $ids)
            ),
            'group' => static fn (mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): mixed => ContainerTypes::nested(
                $raw,
                static fn (): Group => self::group($field, $owner, $reader)
            ),
        ];
    }

    /**
     * Whether the field holds a list: its "multiple" setting, or, without a
     * definition, whether the stored value is a list.
     *
     * @param  array<array-key, mixed>|null  $field
     */
    private static function multiple(mixed $raw, ?array $field): bool
    {
        if ($field === null) {
            return is_array($raw);
        }

        $multiple = $field['multiple'] ?? null;

        return is_scalar($multiple) && (bool) $multiple;
    }

    /**
     * A Collection of the stored targets, or the first target (null when
     * there is none).
     *
     * @template TModel of Model
     *
     * @param  callable(list<int>): Collection<int, TModel>  $find
     * @return Collection<int, TModel>|TModel|null
     */
    private static function oneOrMany(mixed $raw, bool $many, callable $find): mixed
    {
        $ids = self::ids($raw);

        if ($many) {
            return $find($ids);
        }

        return $ids === [] ? null : $find([$ids[0]])->first();
    }

    /**
     * The positive integer IDs in a stored value (a single ID or a list),
     * in stored order. Anything else is skipped.
     *
     * @return list<int>
     */
    private static function ids(mixed $raw): array
    {
        $ids = [];

        foreach (is_array($raw) ? $raw : [$raw] as $value) {
            $id = self::id($value);

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        return $ids;
    }

    private static function id(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value > 0 ? $value : null;
        }

        if (is_string($value) && preg_match('/\A\s*\d+\s*\z/', $value) === 1) {
            $id = filter_var(trim($value), FILTER_VALIDATE_INT);

            return is_int($id) && $id > 0 ? $id : null;
        }

        return null;
    }

    /**
     * The rows with these IDs, in the given order; missing IDs are skipped.
     * Read on the owner's connection and table prefix, with no status filter,
     * CHUNK distinct IDs per query (plus one query per relation in $with).
     * Rows the current prefetch holds for the owner's connection and prefix
     * (with the $with relations loaded) are taken from it, and IDs it knows
     * to be missing are not queried.
     *
     * @template TModel of PressBridgeModel
     *
     * @param  class-string<TModel>  $class
     * @param  list<int>  $ids
     * @param  list<string>  $with  relations to eager-load with the rows
     * @return Collection<int, TModel>
     */
    private static function find(Model $owner, string $class, string $key, array $ids, array $with = []): Collection
    {
        $model = self::target($owner, $class);

        if ($ids === []) {
            return $model->newCollection();
        }

        $found = [];
        $unknown = [];
        $prefetch = Prefetch::current();
        $prefetch = $prefetch !== null && $prefetch->serves($owner) ? $prefetch : null;

        foreach (array_values(array_unique($ids)) as $id) {
            $hit = $prefetch?->lookup($class, $id);

            if ($hit instanceof $class && self::loaded($hit, $with)) {
                $found[$id] = $hit;
            } elseif ($hit !== false) {
                $unknown[] = $id;
            }
        }

        $found += self::byId($owner, $class, $key, $unknown, $with);
        $ordered = [];

        foreach ($ids as $id) {
            if (isset($found[$id])) {
                $ordered[] = $found[$id];
            }
        }

        return $model->newCollection($ordered);
    }

    /**
     * The rows with these distinct IDs, keyed by ID; missing IDs are left
     * out. Read on the owner's connection and table prefix, with no status
     * filter, CHUNK IDs per query (plus one query per relation in $with);
     * no query when there are no IDs.
     *
     * @template TModel of PressBridgeModel
     *
     * @param  class-string<TModel>  $class
     * @param  list<int>  $ids
     * @param  list<string>  $with  relations to eager-load with the rows
     * @return array<int, TModel>
     */
    public static function byId(Model $owner, string $class, string $key, array $ids, array $with = []): array
    {
        $model = self::target($owner, $class);
        $found = [];

        // Chunked so a huge stored list stays under the drivers' bound
        // parameter limits; each chunk eager-loads its own relations.
        foreach (array_chunk($ids, self::CHUNK) as $chunk) {
            foreach ($model->newQuery()->with($with)->whereIn($key, $chunk)->get() as $row) {
                $id = self::id($row->getAttribute($key));

                if ($id !== null) {
                    $found[$id] = $row;
                }
            }
        }

        return $found;
    }

    /**
     * A model of the class on the owner's connection and table prefix.
     *
     * @template TModel of PressBridgeModel
     *
     * @param  class-string<TModel>  $class
     * @return TModel
     */
    private static function target(Model $owner, string $class): PressBridgeModel
    {
        $model = new $class;
        $model->setConnection($owner->getConnectionName());

        if ($owner instanceof PressBridgeModel) {
            $model->setTablePrefix($owner->getTablePrefix());
        }

        return $model;
    }

    /**
     * Whether every relation in $with is loaded on the model.
     *
     * @param  list<string>  $with
     */
    private static function loaded(Model $model, array $with): bool
    {
        foreach ($with as $relation) {
            if (! $model->relationLoaded($relation)) {
                return false;
            }
        }

        return true;
    }

    /**
     * The attachments a stored list of IDs points to, in stored order,
     * missing IDs skipped, with their meta: two queries per 1,000 distinct
     * IDs, none when the list holds no ID.
     *
     * @return Collection<int, Attachment>
     */
    public static function attachments(Model $owner, mixed $raw): Collection
    {
        return self::find($owner, Attachment::class, 'ID', self::ids($raw), ['meta']);
    }

    private static function attachment(Model $owner, mixed $raw): ?Attachment
    {
        $id = self::ids(is_array($raw) ? null : $raw)[0] ?? null;

        if ($id === null) {
            return null;
        }

        $attachment = self::find($owner, Attachment::class, 'ID', [$id])->first();

        return $attachment instanceof Attachment ? $attachment : null;
    }

    /**
     * WordPress's plain link to each stored post ({home}/?page_id= for
     * pages, {home}/?p= otherwise); a non-numeric stored value (an archive
     * URL) as is. Missing posts are skipped.
     *
     * @param  array<array-key, mixed>|null  $field
     * @return string|list<string>|null
     */
    private static function pageLink(mixed $raw, ?array $field, Model $owner): string|array|null
    {
        $values = is_array($raw) ? array_values($raw) : [$raw];
        $ids = [];

        foreach ($values as $value) {
            $id = self::id($value);

            if ($id !== null) {
                $ids[] = $id;
            }
        }

        $posts = [];

        foreach (self::find($owner, Post::class, 'ID', $ids) as $post) {
            $posts[(int) $post->getAttribute('ID')] = $post;
        }

        $home = $posts === [] ? '' : self::home($owner);
        $links = [];

        foreach ($values as $value) {
            $id = self::id($value);

            if ($id !== null) {
                if (isset($posts[$id])) {
                    $query = $posts[$id]->getAttribute('post_type') === 'page' ? 'page_id' : 'p';
                    $links[] = $home.'/?'.$query.'='.$id;
                }
            } elseif (is_string($value) && trim($value) !== '' && ! is_numeric($value)) {
                $links[] = $value;
            }
        }

        return self::multiple($raw, $field) ? $links : ($links[0] ?? null);
    }

    private static function home(Model $owner): string
    {
        $home = $owner instanceof PressBridgeModel ? SiteOptions::get($owner, 'home') : null;

        return rtrim($home ?? '', '/');
    }

    /**
     * The group's sub-field values, read from the {group}_{sub} rows. Each
     * is typed by the definition its reference row names; when that does
     * not resolve, by the sub-field definition the group holds. A container
     * inside a group reads its rows by the full prefix ({outer}_{inner}_{sub});
     * a seamless clone puts its fields in the group (read at {group}_{source}
     * without a prefix).
     *
     * @param  array<array-key, mixed>|null  $field
     */
    private static function group(?array $field, Model $owner, AdvancedCustomFields $reader): Group
    {
        $name = $field['name'] ?? null;
        $subFields = $field['sub_fields'] ?? null;
        $values = [];

        if (! is_string($name) || $name === '' || ! is_array($subFields)) {
            return new Group($values);
        }

        return new Group(ContainerTypes::rowValues($subFields, $name.'_', $owner, $reader, $field ?? []));
    }
}
