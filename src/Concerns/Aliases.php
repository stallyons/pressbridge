<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use ReflectionClass;

/**
 * Friendly attribute names (such as "title") for WordPress columns (such as
 * "post_title"). Subclasses add their own with a static $aliases array or
 * with addAlias(); aliases are inherited.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
trait Aliases
{
    /** @var array<class-string, array<string, string>> */
    private static array $resolvedAliases = [];

    /**
     * The aliases of this class and its parents (child entries win).
     *
     * @return array<string, string>
     */
    public static function getAliases(): array
    {
        if (isset(self::$resolvedAliases[static::class])) {
            return self::$resolvedAliases[static::class];
        }

        $aliases = [];
        $classes = array_reverse(array_merge([static::class], array_values(class_parents(static::class) ?: [])));

        foreach ($classes as $class) {
            $reflection = new ReflectionClass($class);

            if (! $reflection->hasProperty('aliases')) {
                continue;
            }

            $property = $reflection->getProperty('aliases');

            if ($property->getDeclaringClass()->getName() !== $class) {
                continue;
            }

            if (PHP_VERSION_ID < 80100) {
                $property->setAccessible(true);
            }

            $value = $property->getValue();

            if (is_array($value)) {
                $aliases = array_merge($aliases, $value);
            }
        }

        return self::$resolvedAliases[static::class] = $aliases;
    }

    public static function addAlias(string $alias, string $column): void
    {
        static::$aliases[$alias] = $column;
        self::$resolvedAliases = [];
    }

    /**
     * @param  string  $key
     * @return mixed
     */
    public function getAttribute($key)
    {
        $column = $this->aliasedColumn($key);

        return parent::getAttribute($column ?? $key);
    }

    /**
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    public function setAttribute($key, $value)
    {
        if (! $this->hasSetMutator($key) && ! $this->hasAttributeSetMutator($key)) {
            // An accessor only changes how the alias reads: writes still go to the column.
            $column = $this->aliasedColumn($key, false);

            if ($column !== null) {
                return parent::setAttribute($column, $value);
            }
        }

        return parent::setAttribute($key, $value);
    }

    /**
     * Lets aliases be listed in $appends.
     *
     * @param  string  $key
     * @param  mixed  $value
     * @return mixed
     */
    protected function mutateAttribute($key, $value)
    {
        if ($this->hasGetMutator($key)) {
            return parent::mutateAttribute($key, $value);
        }

        return $this->getAttribute($key);
    }

    /**
     * The column an alias stands for, when the key is not a real attribute
     * and, for reads, has no accessor of its own.
     */
    private function aliasedColumn(mixed $key, bool $reading = true): ?string
    {
        if (! is_string($key) || array_key_exists($key, $this->attributes)) {
            return null;
        }

        $column = static::getAliases()[$key] ?? null;

        if ($column === null) {
            return null;
        }

        if ($reading && ($this->hasGetMutator($key) || $this->hasAttributeMutator($key))) {
            return null;
        }

        return $column;
    }
}
