<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Closure;
use Illuminate\Contracts\Database\Eloquent\Castable;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Database\Eloquent\CastsInboundAttributes;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use ReflectionClass;
use RuntimeException;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\MetaRelation;
use Stallyons\PressBridge\Support\AcfKeyPattern;
use Stallyons\PressBridge\Support\MetaQuery;
use Stallyons\PressBridge\Support\Serialization;
use WeakMap;

/**
 * Meta of a WordPress object (post, term, user, comment), read through
 * $model->meta, $model->fields or getMeta(). The using class names its meta
 * model in a $metaClass property and the meta table's foreign key in
 * $metaForeignKey, or overrides metaClass() and metaForeignKey().
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
trait MetaFields
{
    /**
     * Casts applied when meta is read through the model ($post->price or
     * getMeta('price')), by meta key or meta alias. Any type $casts takes,
     * except the encrypted and hashed casts. $post->meta stays raw.
     *
     * @var array<string, string>
     */
    protected $metaCasts = [];

    /**
     * Other names for meta keys ('cost' => 'price'). Entries of parent
     * classes are inherited; a subclass entry wins.
     *
     * @var array<string, string>
     */
    protected static $metaAliases = [];

    /** @var array<class-string, array<string, string>> */
    private static array $resolvedMetaAliases = [];

    /** @var array<class-string, array<string, bool>> */
    private static array $metaCastSupport = [];

    /**
     * The key lists of the withMeta() eager loads, by their constraint.
     *
     * @var WeakMap<Closure, list<string>|null>|null
     */
    private static ?WeakMap $metaKeyLoads = null;

    /**
     * The native return type stays HasMany so models can override it.
     *
     * @return MetaRelation<Meta, $this>
     */
    public function meta(): HasMany
    {
        $instance = $this->newRelatedInstance($this->metaClass());

        /** @var MetaRelation<Meta, $this> $relation */
        $relation = new MetaRelation($instance->newQuery(), $this, $instance->qualifyColumn($this->metaForeignKey()), $this->getKeyName());

        return $relation;
    }

    /**
     * Corcel's other name for meta(). Reading $model->fields gives the same
     * collection as $model->meta.
     *
     * @return MetaRelation<Meta, $this>
     */
    public function fields(): HasMany
    {
        return $this->meta();
    }

    /**
     * $model->fields reads the loaded meta unless fields itself was loaded.
     *
     * @param  string  $key
     * @return mixed
     */
    public function getRelationValue($key)
    {
        if ($key === 'fields' && ! $this->relationLoaded('fields')) {
            $key = 'meta';
        }

        return parent::getRelationValue($key);
    }

    /**
     * The value of the first meta row with this key, or null. A meta alias
     * reads its meta key, and a meta cast ($metaCasts, or a $casts entry on
     * a key that is not a column or attribute) is applied.
     */
    public function getMeta(string $key): mixed
    {
        [$metaKey, $castKey, $type] = $this->resolveMetaRead($key);
        $value = $this->getRawMeta($metaKey);

        return $type === null ? $value : $this->castMetaValue($this->newMetaCastProbe($castKey, $type), $castKey, $value);
    }

    /**
     * The unserialized value of the first meta row with exactly this key,
     * or null: no alias, no cast.
     */
    public function getRawMeta(string $key): mixed
    {
        $meta = $this->getRelationValue('meta');

        return $meta instanceof MetaCollection ? $meta->__get($key) : null;
    }

    /**
     * Eager-loads meta for every model of the result in one query: all of
     * it with no keys, or only the rows with the given keys. Reading a key
     * that was not loaded loads the model's whole meta once (or throws
     * LazyLoadingViolationException when lazy loading is prevented).
     * Several calls on one query add up; with('meta') loads everything.
     * A meta alias loads its target key.
     *
     * @param  Builder<static>  $query
     * @param  string|array<array-key, mixed>|null  $keys
     */
    public function scopeWithMeta(Builder $query, string|array|null $keys = null): void
    {
        $keys = $keys === null ? null : array_values(array_unique(array_map(
            fn (string $key): string => $this->queryMetaKey($key),
            $this->eagerMetaKeys($keys)
        )));
        $loads = self::$metaKeyLoads ??= new WeakMap;
        $eagerLoads = $query->getEagerLoads();
        $current = $eagerLoads['meta'] ?? null;

        if ($current instanceof Closure) {
            if (! $loads->offsetExists($current)) {
                // A plain with('meta') loads everything; a custom constraint is left as it is.
                return;
            }

            $previous = $loads[$current];
            $keys = $previous === null || $keys === null
                ? null
                : array_values(array_unique(array_merge($previous, $keys)));
        }

        $constraint = static function ($relation) use ($keys): void {
            if ($relation instanceof MetaRelation) {
                $relation->onlyKeys($keys);
            }
        };

        // Set directly: with() wraps constraints, and the key list is found by this one.
        $loads[$constraint] = $keys;
        $eagerLoads['meta'] = $constraint;
        $query->setEagerLoads($eagerLoads);
    }

    /**
     * Loads all of this model's meta after a read missed a partial load and
     * returns it. Lazy loading rules apply as for any relation.
     *
     * @internal Called by MetaCollection.
     *
     * @return MetaCollection<array-key, Meta>
     */
    public function resolveMissingMeta(): MetaCollection
    {
        if ($this->preventsLazyLoading) {
            $this->handleLazyLoadingViolation('meta');
        }

        $this->load('meta');
        $meta = $this->getRelation('meta');

        return $meta instanceof MetaCollection ? $meta : new MetaCollection;
    }

    /**
     * Sets a meta value the way WordPress's update_*_meta does: every row with
     * the key gets the value, or one row is inserted when there is none. Pass
     * an array of key => value pairs to save several. Always true on success,
     * even when the value did not change; false when a model event cancelled
     * an update or an insert (pairs before it stay written).
     *
     * Every key and value is checked before the first query: an empty key,
     * a list instead of key => value pairs, or a value that cannot be stored
     * (a closure, a resource) throws InvalidArgumentException and nothing
     * is written.
     *
     * @param  string|array<string, mixed>  $key
     */
    public function saveMeta(string|array $key, mixed $value = null): bool
    {
        $this->requireSavedForMeta();

        $pairs = $this->metaPairs($key, $value);

        try {
            foreach ($pairs as [$name, $stored]) {
                $rows = $this->meta()->where('meta_key', $name)->get();

                if ($rows->isEmpty()) {
                    if (! $this->meta()->create(['meta_key' => $name, 'meta_value' => $stored])->exists) {
                        return false;
                    }

                    continue;
                }

                foreach ($rows as $row) {
                    $row->meta_value = $stored;

                    if (! $row->save()) {
                        return false;
                    }
                }
            }
        } finally {
            $this->forgetLoadedMeta();
        }

        return true;
    }

    /**
     * Adds a meta row even when the key exists (WordPress's add_*_meta with
     * unique = false). An array of key => value pairs adds one row each.
     * Keys and values are checked first, as in saveMeta(). Throws
     * RuntimeException when a model event cancels an insert (rows added
     * before it stay written).
     *
     * @param  string|array<string, mixed>  $key
     * @return Meta|Collection<int, Meta>
     */
    public function createMeta(string|array $key, mixed $value = null): Meta|Collection
    {
        $this->requireSavedForMeta();

        $pairs = $this->metaPairs($key, $value);

        try {
            if (is_array($key)) {
                $created = new Collection;

                foreach ($pairs as [$name, $stored]) {
                    $created->push($this->createMetaRow($name, $stored));
                }

                return $created;
            }

            return $this->createMetaRow($pairs[0][0], $pairs[0][1]);
        } finally {
            $this->forgetLoadedMeta();
        }
    }

    /**
     * Inserts one meta row; throws when the insert did not happen (a
     * creating or saving listener returned false), so callers never get an
     * unsaved row back.
     */
    private function createMetaRow(string $name, mixed $stored): Meta
    {
        $row = $this->meta()->create(['meta_key' => $name, 'meta_value' => $stored]);

        if (! $row->exists) {
            throw new RuntimeException(sprintf('The meta row "%s" was not saved: a model event cancelled it.', $name));
        }

        return $row;
    }

    /**
     * Deletes every meta row with the key, or only those whose stored value
     * equals the storage form of $value. As in WordPress, a null, '' or
     * false $value means no value filter. Returns the number of rows deleted.
     */
    public function deleteMeta(string $key, mixed $value = null): int
    {
        $this->requireSavedForMeta();
        $this->checkMetaKey($key);

        $query = $this->meta()->where('meta_key', $key);

        if ($value !== null && $value !== '' && $value !== false) {
            $query->where('meta_value', Serialization::toStorage($value));
        }

        try {
            return (int) $query->delete();
        } finally {
            $this->forgetLoadedMeta();
        }
    }

    /**
     * Models that have a meta row for the key, optionally with a value test.
     * $meta is a key, or an array of keys and key => value pairs that must all
     * hold. A null value only tests that the key exists.
     *
     * Operators: = != <> > >= < <= LIKE, NOT LIKE, IN, NOT IN, BETWEEN,
     * NOT BETWEEN, EXISTS, NOT EXISTS. The key is matched exactly, except with
     * LIKE and NOT LIKE, where a key containing % is matched with LIKE. An
     * array value with = means IN, with != means NOT IN. The negative
     * operators match a model with at least one row for the key whose value
     * does not match. $cast (NUMERIC, DECIMAL, DECIMAL(p,s), SIGNED, UNSIGNED,
     * DATE, DATETIME, TIME, CHAR) is applied to the stored value; numeric
     * casts need numeric values. Anything invalid throws
     * InvalidArgumentException before the query changes. A meta alias
     * stands for its target key, except with LIKE and NOT LIKE (the key
     * may be a pattern there).
     *
     * @param  Builder<static>  $query
     * @param  string|array<array-key, mixed>  $meta
     */
    public function scopeHasMeta(Builder $query, string|array $meta, mixed $value = null, string $operator = '=', ?string $cast = null): void
    {
        $operator = MetaQuery::operator($operator);
        $cast = MetaQuery::cast($cast);
        $like = $operator === 'LIKE' || $operator === 'NOT LIKE';
        $conditions = [];

        if (is_array($meta)) {
            if ($value !== null) {
                throw new InvalidArgumentException('Pass the values inside the array, or a single key with a value, not both.');
            }

            $listed = 0;

            foreach ($meta as $key => $item) {
                if (is_int($key)) {
                    // PHP turns numeric string keys into integers: only the next automatic index is a list entry.
                    if ($key !== $listed++) {
                        throw new InvalidArgumentException(sprintf('Meta key "%s" cannot be used in an array form: pass numeric keys one at a time.', $key));
                    }

                    if (! is_string($item)) {
                        throw new InvalidArgumentException('A meta key in a list must be a string.');
                    }

                    $conditions[] = [$item, $operator === 'NOT EXISTS' ? 'NOT EXISTS' : 'EXISTS', null, $like];

                    continue;
                }

                $conditions[] = array_merge([$key], $this->metaCondition($operator, $item, $cast), [$like]);
            }
        } else {
            $conditions[] = array_merge([$meta], $this->metaCondition($operator, $value, $cast), [$like]);
        }

        foreach ($conditions as [$key, $op, $operand, $like]) {
            $key = $like ? $key : $this->queryMetaKey($key);
            $likeKey = $like && str_contains($key, '%');
            $test = $this->metaTest(static function (Builder $related) use ($key, $likeKey): void {
                $related->where($related->qualifyColumn('meta_key'), $likeKey ? 'like' : '=', $key);
            }, $op, $operand, $cast);

            if ($op === 'NOT EXISTS') {
                $query->whereDoesntHave('meta', $test);
            } else {
                $query->whereHas('meta', $test);
            }
        }
    }

    /**
     * hasMeta() for one ACF key pattern: a * in $pattern stands for a row
     * index (see AcfKeyPattern), every other character is literal. No meta
     * alias and no cast. Used by whereAcf().
     *
     * @internal
     *
     * @param  Builder<static>  $query
     */
    public function scopeHasMetaPattern(Builder $query, string $pattern, mixed $value = null, string $operator = '='): void
    {
        [$op, $operand] = $this->metaCondition(MetaQuery::operator($operator), $value, null);
        $test = $this->metaTest(static function (Builder $related) use ($pattern): void {
            AcfKeyPattern::apply($related, $related->qualifyColumn('meta_key'), $pattern);
        }, $op, $operand, null);

        if ($op === 'NOT EXISTS') {
            $query->whereDoesntHave('meta', $test);
        } else {
            $query->whereHas('meta', $test);
        }
    }

    /**
     * The whereHas() constraint of one meta condition: $matchKey restricts
     * the meta key, then the value test of $op runs on the (cast) value.
     *
     * @param  callable(Builder<Meta>): void  $matchKey
     */
    private function metaTest(callable $matchKey, string $op, mixed $operand, ?string $cast): Closure
    {
        return function (Builder $related) use ($matchKey, $op, $operand, $cast): void {
            $matchKey($related);

            if ($op === 'EXISTS' || $op === 'NOT EXISTS') {
                return;
            }

            $column = MetaQuery::castExpression(
                $related->getQuery()->getGrammar(),
                $this->metaDriverName($related),
                $related->qualifyColumn('meta_value'),
                $cast,
            );

            match ($op) {
                'IN' => $related->whereIn($column, $operand),
                'NOT IN' => $related->whereNotIn($column, $operand),
                'BETWEEN' => $related->whereBetween($column, $operand),
                'NOT BETWEEN' => $related->whereNotBetween($column, $operand),
                'LIKE' => $related->where($column, 'like', $operand),
                'NOT LIKE' => $related->where($column, 'not like', $operand),
                default => $related->where($column, $op, $operand),
            };
        };
    }

    /**
     * Models with no meta row for the key (or for any of the keys).
     *
     * @param  Builder<static>  $query
     * @param  string|array<int, mixed>  $meta
     */
    public function scopeDoesntHaveMeta(Builder $query, string|array $meta): void
    {
        $keys = is_array($meta) ? array_values($meta) : [$meta];

        foreach ($keys as $key) {
            if (! is_string($key)) {
                throw new InvalidArgumentException('A meta key must be a string.');
            }
        }

        foreach ($keys as $key) {
            $query->hasMeta($key, null, 'NOT EXISTS');
        }
    }

    /**
     * Same as hasMeta(): the models that have the meta key, optionally with a
     * value, an operator and a cast. Reads like a where clause, so
     * Term::whereMeta('color', 'blue') matches what hasMeta() would.
     *
     * @param  Builder<static>  $query
     * @param  string|array<array-key, mixed>  $meta
     */
    public function scopeWhereMeta(Builder $query, string|array $meta, mixed $value = null, string $operator = '=', ?string $cast = null): void
    {
        $query->hasMeta($meta, $value, $operator, $cast);
    }

    /**
     * hasMeta() with LIKE: the value is compared with the wildcards you give.
     *
     * @param  Builder<static>  $query
     * @param  string|array<array-key, mixed>  $meta
     */
    public function scopeHasMetaLike(Builder $query, string|array $meta, mixed $value = null): void
    {
        $query->hasMeta($meta, $value, 'LIKE');
    }

    /**
     * Orders by the value of a meta key, with models that have no value for
     * the key last in either direction. When a model has several rows for the
     * key, the first one (lowest meta_id) is used. Chain it for several keys.
     * A meta alias orders by its target key.
     * $cast is one of the casts hasMeta() takes, for example NUMERIC.
     *
     * @param  Builder<static>  $query
     */
    public function scopeOrderByMeta(Builder $query, string $key, string $direction = 'asc', ?string $cast = null): void
    {
        $direction = strtolower($direction);

        if ($direction !== 'asc' && $direction !== 'desc') {
            throw new InvalidArgumentException(sprintf('The order direction "%s" is not valid: use "asc" or "desc".', $direction));
        }

        $cast = MetaQuery::cast($cast);
        $key = $this->queryMetaKey($key);
        $base = $query->getQuery();
        $alias = 'pb_m'.(count($base->orders ?? []) + 1);

        $related = $this->meta()->getRelated();
        $sub = $base->newQuery()
            ->from($related->getTable().' as '.$alias)
            ->whereColumn($alias.'.'.$this->metaForeignKey(), $this->getQualifiedKeyName())
            ->where($alias.'.meta_key', $key)
            ->select(MetaQuery::castExpression(
                $base->getGrammar(),
                $this->metaDriverName($related),
                $alias.'.meta_value',
                $cast,
            ))
            ->orderBy($alias.'.meta_id')
            ->limit(1);

        // Grammar-compiled SQL; the values stay in the bindings.
        /** @var literal-string&non-falsy-string $nullsLast */
        $nullsLast = '('.$sub->toSql().') is null';
        $query->orderByRaw($nullsLast, $sub->getBindings());
        $query->orderBy($sub, $direction);
    }

    /**
     * Checks one operator and value for a meta query and returns the operator
     * to run with the value ready to bind.
     *
     * @return array{string, mixed}
     */
    private function metaCondition(string $operator, mixed $value, ?string $cast): array
    {
        if ($operator === 'EXISTS' || $operator === 'NOT EXISTS' || $value === null) {
            return [$operator === 'NOT EXISTS' ? 'NOT EXISTS' : 'EXISTS', null];
        }

        if (is_array($value) && ($operator === '=' || $operator === '!=')) {
            $operator = $operator === '=' ? 'IN' : 'NOT IN';
        }

        switch ($operator) {
            case 'IN':
            case 'NOT IN':
                $list = is_array($value) ? array_values($value) : [$value];
                $this->checkMetaScalars($list, $operator);

                return [$operator, MetaQuery::coerce($list, $cast)];
            case 'BETWEEN':
            case 'NOT BETWEEN':
                if (! is_array($value) || count($value) !== 2) {
                    throw new InvalidArgumentException(sprintf('%s needs exactly two values.', $operator));
                }

                $pair = array_values($value);
                $this->checkMetaScalars($pair, $operator);

                return [$operator, MetaQuery::coerce($pair, $cast)];
            default:
                if (is_array($value)) {
                    throw new InvalidArgumentException(sprintf('The "%s" operator takes a single value, not an array.', $operator));
                }

                $this->checkMetaScalars([$value], $operator);

                return [$operator, MetaQuery::coerce($value, $cast)];
        }
    }

    /**
     * @param  Builder<Meta>|Model  $related
     */
    private function metaDriverName(Builder|Model $related): string
    {
        $connection = $related->getConnection();

        return $connection instanceof Connection ? $connection->getDriverName() : '';
    }

    /**
     * @param  array<int, mixed>  $values
     */
    private function checkMetaScalars(array $values, string $operator): void
    {
        foreach ($values as $item) {
            if (! is_scalar($item)) {
                throw new InvalidArgumentException(sprintf('The "%s" operator needs scalar values.', $operator));
            }
        }
    }

    /**
     * Keys checked and values in their storage form, before any query runs.
     *
     * @param  string|array<array-key, mixed>  $key
     * @return list<array{string, string}>
     */
    private function metaPairs(string|array $key, mixed $value): array
    {
        if (! is_array($key)) {
            $this->checkMetaKey($key);

            return [[$key, Serialization::toStorage($value)]];
        }

        $pairs = [];

        foreach ($key as $name => $item) {
            // PHP turns numeric string keys into integers: those cannot be told apart from a list.
            if (! is_string($name)) {
                throw new InvalidArgumentException('Meta keys must be strings: pass key => value pairs, not a list (save numeric keys one at a time).');
            }

            $this->checkMetaKey($name);
            $pairs[] = [$name, Serialization::toStorage($item)];
        }

        return $pairs;
    }

    /**
     * The checked, de-duplicated keys of a withMeta() call.
     *
     * @param  string|array<array-key, mixed>  $keys
     * @return list<string>
     */
    private function eagerMetaKeys(string|array $keys): array
    {
        $list = is_array($keys) ? array_values($keys) : [$keys];

        if ($list === []) {
            throw new InvalidArgumentException('withMeta() needs at least one meta key, or none at all to load all meta.');
        }

        foreach ($list as $key) {
            if (! is_string($key) || $key === '' || $key === '0') {
                throw new InvalidArgumentException(sprintf(
                    'Meta keys must be non-empty strings, %s given.',
                    is_scalar($key) || $key === null ? var_export($key, true) : get_debug_type($key),
                ));
            }
        }

        return array_values(array_unique($list));
    }

    /**
     * WordPress refuses empty meta keys ('' and '0').
     */
    private function checkMetaKey(string $key): void
    {
        if ($key === '' || $key === '0') {
            throw new InvalidArgumentException('A meta key cannot be empty.');
        }
    }

    private function requireSavedForMeta(): void
    {
        if (! $this->exists || $this->getKey() === null) {
            throw new LogicException('Save the model before writing its meta.');
        }
    }

    private function forgetLoadedMeta(): void
    {
        $this->unsetRelation('meta');
        $this->unsetRelation('fields');
    }

    /**
     * @return class-string<Meta>
     */
    protected function metaClass(): string
    {
        $class = $this->metaSetting('metaClass');

        if (! is_string($class) || ! is_a($class, Meta::class, true)) {
            throw new LogicException(sprintf('%s must name its meta model in $metaClass.', static::class));
        }

        return $class;
    }

    protected function metaForeignKey(): string
    {
        $key = $this->metaSetting('metaForeignKey');

        if (! is_string($key) || $key === '') {
            throw new LogicException(sprintf('%s must name its meta foreign key in $metaForeignKey.', static::class));
        }

        return $key;
    }

    /**
     * A meta setting property of the using class, when it declares one.
     */
    private function metaSetting(string $name): mixed
    {
        return get_object_vars($this)[$name] ?? null;
    }

    /**
     * The meta key a query scope uses for a key: a meta alias's target, or
     * the key itself.
     */
    private function queryMetaKey(string $key): string
    {
        return $this->metaAliases()[$key] ?? $key;
    }

    /**
     * Whether $model->$key may fall back to meta: the model exists and the
     * key is not an attribute, table column, accessor, method, relation or
     * declared property, nor a $casts entry the meta read cannot use.
     * Classes with aliases also rule those out (see Post).
     */
    protected function usesMetaFallback(mixed $key): bool
    {
        return $this->exists && is_string($key) && $this->readsMetaKey($key);
    }

    /**
     * Whether the key is a column of the model's table. Models that know
     * their columns override this, so a column is never read from meta.
     */
    protected function isTableColumn(string $key): bool
    {
        return false;
    }

    /**
     * The model's attribute aliases (name => column), when it has any.
     *
     * @return array<string, string>
     */
    protected function attributeAliases(): array
    {
        return [];
    }

    /**
     * The meta key an attribute alias reads, when its target is not a
     * column or attribute but a meta key.
     */
    private function aliasedMetaKey(string $name): ?string
    {
        $target = $this->attributeAliases()[$name] ?? null;

        return $target !== null && $this->readsMetaKey($target) ? $target : null;
    }

    /**
     * Whether a $casts entry for the key applies to meta: the key has a
     * $casts entry of a type the meta read supports and is not an
     * attribute, column, accessor, mutator, method or relation.
     */
    private function castsMetaKey(string $key): bool
    {
        return $this->metaCastFromCasts($key) !== null;
    }

    /**
     * The meta aliases of this class and its parents, checked: a meta alias
     * needs a target other than itself and must not shadow a column, an
     * attribute alias, an accessor or a method.
     *
     * @return array<string, string>
     */
    private function metaAliases(): array
    {
        if (isset(self::$resolvedMetaAliases[static::class])) {
            return self::$resolvedMetaAliases[static::class];
        }

        $aliases = [];
        $classes = array_reverse(array_merge([static::class], array_values(class_parents(static::class) ?: [])));

        foreach ($classes as $class) {
            $reflection = new ReflectionClass($class);

            if (! $reflection->hasProperty('metaAliases')) {
                continue;
            }

            $property = $reflection->getProperty('metaAliases');

            if ($property->getDeclaringClass()->getName() !== $class || ! $property->isStatic()) {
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

        $checked = [];

        foreach ($aliases as $alias => $target) {
            $alias = (string) $alias;

            if (! is_string($target) || $target === '' || $target === $alias) {
                throw new LogicException(sprintf(
                    'The meta alias "%s" on %s needs a meta key other than itself as its target.',
                    $alias,
                    static::class
                ));
            }

            $shadowed = match (true) {
                $this->isTableColumn($alias) => 'the column',
                array_key_exists($alias, $this->attributeAliases()) => 'the attribute alias',
                $this->hasGetMutator($alias) || $this->hasAttributeMutator($alias) => 'the accessor',
                method_exists($this, $alias) => 'the method',
                default => null,
            };

            if ($shadowed !== null) {
                throw new LogicException(sprintf(
                    'The meta alias "%s" on %s shadows %s "%s": give the meta alias another name.',
                    $alias,
                    static::class,
                    $shadowed,
                    $alias
                ));
            }

            $checked[$alias] = $target;
        }

        return self::$resolvedMetaAliases[static::class] = $checked;
    }

    /**
     * Whether the key can name meta: it is not an attribute, table column,
     * accessor, method, relation or declared property, and any $casts entry
     * for it applies to meta.
     */
    private function readsMetaKey(string $key): bool
    {
        if ($key === ''
            || array_key_exists($key, $this->attributes)
            || $this->isTableColumn($key)
            || method_exists($this, $key)
            || property_exists($this, $key)
            || $this->relationLoaded($key)
            || $this->hasGetMutator($key)
            || $this->hasAttributeMutator($key)) {
            return false;
        }

        return ! array_key_exists($key, $this->getCasts()) || $this->castsMetaKey($key);
    }

    /**
     * Resolves a read: the meta key to fetch, the key whose cast applies and
     * its cast type (null: no cast). The cast type is checked here, before
     * anything is fetched.
     *
     * @return array{string, string, string|null}
     */
    private function resolveMetaRead(string $name): array
    {
        $metaKey = $this->metaAliases()[$name] ?? $this->aliasedMetaKey($name) ?? $name;

        foreach ($name === $metaKey ? [$name] : [$name, $metaKey] as $key) {
            $type = $this->metaCastFor($key);

            if ($type !== null) {
                return [$metaKey, $key, $type];
            }
        }

        return [$metaKey, $metaKey, null];
    }

    /**
     * The cast type of a key's $metaCasts entry, or of its meta-eligible
     * $casts entry. A $metaCasts entry of an unsupported type throws.
     */
    private function metaCastFor(string $key): ?string
    {
        if (array_key_exists($key, $this->metaCasts)) {
            return $this->checkedMetaCast($key, $this->metaCasts[$key]);
        }

        return $this->metaCastFromCasts($key);
    }

    /**
     * A $metaCasts type, checked: a subclass may declare any value.
     */
    private function checkedMetaCast(string $key, mixed $type): string
    {
        if (! is_string($type) || ! $this->supportsMetaCast($key, $type)) {
            throw new InvalidArgumentException(sprintf(
                'The meta cast for "%s" has the unsupported type "%s": use a cast type that $casts takes, other than encrypted and hashed.',
                $key,
                is_string($type) ? $type : get_debug_type($type)
            ));
        }

        return $type;
    }

    private function metaCastFromCasts(string $key): ?string
    {
        $casts = $this->getCasts();

        if (! isset($casts[$key])) {
            return null;
        }

        $type = $casts[$key];

        if (array_key_exists($key, $this->attributes)
            || $this->isTableColumn($key)
            || method_exists($this, $key)
            || $this->relationLoaded($key)
            || $this->hasGetMutator($key)
            || $this->hasAttributeMutator($key)
            || $this->hasSetMutator($key)
            || $this->hasAttributeSetMutator($key)) {
            return null;
        }

        return $this->supportsMetaCast($key, $type) ? $type : null;
    }

    /**
     * Whether the meta read supports the cast type: not encrypted, hashed,
     * an unknown type or a class that is neither a cast nor a backed enum.
     * The answer depends only on the class and the type, so it is kept.
     */
    private function supportsMetaCast(string $key, string $type): bool
    {
        $cached = self::$metaCastSupport[static::class][$type] ?? null;

        if ($cached !== null) {
            return $cached;
        }

        $probe = $this->newMetaCastProbe($key, $type);
        $normalized = $probe->getCastType($key);

        if (str_starts_with($normalized, 'encrypted') || $normalized === 'hashed') {
            $supported = false;
        } elseif (in_array($normalized, static::$primitiveCastTypes, true)) {
            $supported = true;
        } else {
            $class = $probe->parseCasterClass($type);
            $supported = class_exists($class) && (is_subclass_of($class, 'BackedEnum')
                || is_subclass_of($class, CastsAttributes::class)
                || is_subclass_of($class, CastsInboundAttributes::class)
                || is_subclass_of($class, Castable::class));
        }

        return self::$metaCastSupport[static::class][$type] = $supported;
    }

    /**
     * A throwaway copy of this model whose only cast is $type on $key, so
     * Laravel's own cast code runs on a meta value without touching this
     * model's casts, attributes or cast cache. A new one for every read.
     */
    private function newMetaCastProbe(string $key, string $type): Model
    {
        $probe = clone $this;
        $probe->casts = [$key => $type];

        return $probe;
    }

    /**
     * Casts a meta value with the probe's cast. '' under a date or enum
     * cast is null. Class casts get this model, the key, the value as read
     * and this model's attributes. Arrays that WordPress serialized are
     * already decoded: array and json casts keep them, collection wraps them.
     */
    private function castMetaValue(Model $probe, string $key, mixed $value): mixed
    {
        // WordPress stores '' for "no value": date and enum casts read it as null
        // (Laravel would give the current time, or throw a ValueError).
        if ($value === '' && ($probe->isEnumCastable($key) || in_array($probe->getCastType($key), [
            'date', 'datetime', 'custom_datetime', 'immutable_date', 'immutable_datetime', 'immutable_custom_datetime', 'timestamp',
        ], true))) {
            return null;
        }

        if ($probe->isClassCastable($key) && ! $probe->isEnumCastable($key)) {
            $caster = $probe->resolveCasterClass($key);

            return $caster instanceof CastsInboundAttributes
                ? $value
                : $caster->get($this, $key, $value, $this->attributes);
        }

        if (is_array($value) && $probe->isJsonCastable($key)) {
            $type = $probe->getCastType($key);

            if ($type === 'collection') {
                return new Collection($value);
            }

            if ($type !== 'object') {
                return $value;
            }

            $value = json_encode($value, JSON_PRESERVE_ZERO_FRACTION);
        }

        return $probe->castAttribute($key, $value);
    }
}
