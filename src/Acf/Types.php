<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use Illuminate\Container\Container;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Stallyons\PressBridge\Support\Serialization;
use Throwable;

/**
 * The ACF field types: which caster turns a stored value into the value
 * `$model->acf` returns. Built-in types are registered here; custom ones
 * through Acf::registerType(). An unknown type returns the value as stored.
 *
 * @internal
 */
final class Types
{
    /** Corcel's typed-helper aliases, after snake-casing, plus `flexible`. */
    private const ALIASES = [
        'img' => 'image',
        'boolean' => 'true_false',
        'post' => 'post_object',
        'term' => 'taxonomy',
        'editor' => 'wysiwyg',
        'embed' => 'oembed',
        'flexible' => 'flexible_content',
    ];

    /** @var array<string, callable|string>|null null until first use, then the defaults plus registrations */
    private static ?array $casters = null;

    /** @var array<string, true> the types whose caster was registered (not built in) */
    private static array $registered = [];

    /**
     * Registers the caster for a type, replacing any earlier one (built-in
     * types included). A caster is a callable taking ($raw, $field, $owner,
     * $reader), or the name of a class implementing FieldType, resolved
     * through the container on first use.
     *
     * @throws InvalidArgumentException when the caster is neither
     */
    public static function register(string $type, callable|string $caster): void
    {
        if (is_string($caster) && ! is_subclass_of($caster, FieldType::class) && ! is_callable($caster)) {
            throw new InvalidArgumentException(sprintf(
                'The caster for ACF type "%s" must be a callable or a class implementing %s; got "%s".',
                $type,
                FieldType::class,
                $caster
            ));
        }

        self::casters();
        self::$casters[$type] = $caster;
        self::$registered[$type] = true;
    }

    /**
     * Whether the type's caster is PressBridge's own (not registered).
     */
    public static function isBuiltIn(string $type): bool
    {
        return self::has($type) && ! isset(self::$registered[$type]);
    }

    /**
     * Whether a caster is registered for the type.
     */
    public static function has(string $type): bool
    {
        return isset(self::casters()[$type]);
    }

    /**
     * The value typed by the type's caster, or $raw unchanged for an unknown
     * type. A registered caster gets the definition without the reader's
     * internal keys.
     *
     * @param  mixed  $raw  the stored value, already unserialized safely, or null when the row is missing
     * @param  array<array-key, mixed>|null  $field  the field definition, or null when none was found
     */
    public static function cast(string $type, mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): mixed
    {
        $caster = self::casters()[$type] ?? null;

        if ($caster === null) {
            return $raw;
        }

        if ($field !== null && isset(self::$registered[$type])) {
            unset($field[ContainerTypes::PATH], $field[ContainerTypes::BUDGET], $field[ContainerTypes::ROWS], $field[FieldDefinitions::CLONE_CHAIN], $field[FieldDefinitions::EXPANDED]);
        }

        return self::resolve($type, $caster)($raw, $field, $owner, $reader);
    }

    /**
     * Forgets custom types and restores the built-in casters.
     */
    public static function reset(): void
    {
        self::$casters = null;
        self::$registered = [];
    }

    /**
     * The type a typed-helper method name stands for: snake case
     * (`datePicker` is `date_picker`), plus Corcel's aliases.
     */
    public static function normalise(string $method): string
    {
        $type = Str::snake($method);

        return self::ALIASES[$type] ?? $type;
    }

    /**
     * @return array<string, callable|string>
     */
    private static function casters(): array
    {
        return self::$casters ??= self::defaults();
    }

    /**
     * A callable for the caster; a class name is resolved once and kept.
     */
    private static function resolve(string $type, callable|string $caster): callable
    {
        if (is_string($caster) && is_subclass_of($caster, FieldType::class)) {
            $instance = Container::getInstance()->make($caster);

            if (! $instance instanceof FieldType) {
                throw new InvalidArgumentException(sprintf(
                    'The caster for ACF type "%s" resolved to %s, which does not implement %s.',
                    $type,
                    get_debug_type($instance),
                    FieldType::class
                ));
            }

            $caster = [$instance, 'cast'];
            self::$casters[$type] = $caster;
        }

        if (! is_callable($caster)) {
            return static fn (mixed $raw): mixed => $raw;
        }

        return $caster;
    }

    /**
     * The built-in casters: the scalar types here, the object types (image,
     * file, post_object, relationship, page_link, taxonomy, user) and groups
     * from ObjectTypes, and the containers (repeater, flexible content,
     * clone, gallery) from ContainerTypes.
     *
     * @return array<string, callable>
     */
    private static function defaults(): array
    {
        $text = static fn (mixed $raw): mixed => $raw;
        $number = static fn (mixed $raw): int|float|null => self::number($raw);
        $choice = static fn (mixed $raw, ?array $field): mixed => self::truthy($field['multiple'] ?? null)
            ? self::strings($raw)
            : self::single($raw);
        $array = static fn (mixed $raw): ?array => is_array($raw) ? $raw : null;

        return [
            'text' => $text,
            'textarea' => $text,
            'email' => $text,
            'url' => $text,
            'password' => $text,
            'wysiwyg' => $text,
            'oembed' => $text,
            'color_picker' => $text,
            'number' => $number,
            'range' => $number,
            'true_false' => static fn (mixed $raw): bool => self::truthy($raw),
            'select' => $choice,
            'radio' => $choice,
            'button_group' => $choice,
            'checkbox' => static fn (mixed $raw): array => self::strings($raw),
            'link' => $array,
            'google_map' => $array,
            'date_picker' => static fn (mixed $raw): ?Carbon => self::date('!Ymd', $raw),
            'date_time_picker' => static fn (mixed $raw): ?Carbon => self::date('!Y-m-d H:i:s', $raw),
            'time_picker' => static fn (mixed $raw): ?Carbon => self::date('H:i:s', $raw),
        ] + ObjectTypes::casters() + ContainerTypes::casters();
    }

    private static function number(mixed $raw): int|float|null
    {
        if (is_int($raw) || is_float($raw)) {
            return $raw;
        }

        if (! is_string($raw) || ! is_numeric($raw)) {
            return null;
        }

        $value = trim($raw);

        return preg_match('/\A[+-]?\d+\z/', $value) === 1 && filter_var($value, FILTER_VALIDATE_INT) !== false
            ? (int) $value
            : (float) $value;
    }

    private static function truthy(mixed $raw): bool
    {
        return is_scalar($raw) && (bool) $raw;
    }

    /**
     * A single choice: the stored scalar, or null when empty or missing.
     */
    private static function single(mixed $raw): mixed
    {
        return $raw === '' ? null : $raw;
    }

    /**
     * A list of choices as strings. A plain string is one choice; a string
     * that only looks serialized (it failed to unserialize) is no choice.
     *
     * @return list<string>
     */
    private static function strings(mixed $raw): array
    {
        if (is_array($raw)) {
            $values = [];
            foreach ($raw as $value) {
                if (is_scalar($value)) {
                    $values[] = (string) $value;
                }
            }

            return $values;
        }

        if (is_scalar($raw) && ! is_bool($raw) && $raw !== '' && ! Serialization::isSerialized($raw, false)) {
            return [(string) $raw];
        }

        return [];
    }

    /**
     * A stored date or time in the app's default timezone, as wall time (no
     * conversion). Null when empty or not in the expected format. A format
     * without "!" takes today's date.
     */
    private static function date(string $format, mixed $raw): ?Carbon
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $value = trim($raw);

        try {
            $date = Carbon::createFromFormat($format, $value, date_default_timezone_get());
        } catch (Throwable) {
            return null;
        }

        if (! $date instanceof Carbon || $date->format(ltrim($format, '!')) !== $value) {
            return null;
        }

        return $date;
    }
}
