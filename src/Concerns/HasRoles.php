<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use Stallyons\PressBridge\Support\Serialization;
use Stallyons\PressBridge\Support\SiteOptions;

/**
 * Reads WordPress roles and primitive capabilities: the role definitions in
 * the <prefix>user_roles option and the user's own entries in the
 * <prefix>capabilities usermeta row.
 *
 * Only primitive capabilities are answered. Meta capabilities (edit_post
 * with an ID), plugin filters and super admins need WordPress itself and are
 * not covered. On any doubt (missing or malformed data) the answer is "no".
 */
trait HasRoles
{
    /**
     * The role definitions read for this instance, once loaded.
     *
     * @var array<string, array{name: string, capabilities: array<string, bool>}>|null
     */
    private ?array $loadedRoleDefinitions = null;

    /**
     * The usermeta key of the user's roles and own capabilities.
     */
    protected function capabilitiesKey(): string
    {
        return $this->getTablePrefix().'capabilities';
    }

    /**
     * The roles defined in the <prefix>user_roles option, by role name. A
     * missing or malformed option defines no roles. Read once per instance.
     *
     * @return array<string, array{name: string, capabilities: array<string, bool>}>
     */
    public function roleDefinitions(): array
    {
        if ($this->loadedRoleDefinitions !== null) {
            return $this->loadedRoleDefinitions;
        }

        $stored = SiteOptions::get($this, $this->getTablePrefix().'user_roles');
        $option = $stored === null ? null : Serialization::maybeUnserialize($stored);
        $definitions = [];

        foreach (is_array($option) ? $option : [] as $role => $definition) {
            // Only a definition with a name is a role; anything else grants nothing.
            if (! is_array($definition) || ! array_key_exists('name', $definition) || $definition['name'] === null) {
                continue;
            }

            $definitions[(string) $role] = [
                'name' => is_string($definition['name']) ? $definition['name'] : (string) $role,
                'capabilities' => self::grants($definition['capabilities'] ?? null),
            ];
        }

        return $this->loadedRoleDefinitions = $definitions;
    }

    /**
     * The defined roles the user holds, in stored order. A role the user
     * holds that is no longer defined is left out.
     *
     * @return array<int, string>
     */
    public function roles(): array
    {
        $definitions = $this->roleDefinitions();
        $roles = [];

        foreach ($this->ownCapabilities() as $name => $granted) {
            if ($granted && isset($definitions[$name])) {
                // A numeric role name comes back from the array as an int.
                $roles[] = (string) $name;
            }
        }

        return $roles;
    }

    /**
     * Whether the user holds any of the given roles.
     */
    public function hasRole(string ...$roles): bool
    {
        return array_intersect($roles, $this->roles()) !== [];
    }

    /**
     * The user's capabilities: the capabilities of each role held, a later
     * role overriding an earlier one, then the user's own entries (role names
     * included) overriding them all.
     *
     * @return array<string, bool>
     */
    public function capabilities(): array
    {
        $definitions = $this->roleDefinitions();
        $capabilities = [];

        foreach ($this->roles() as $role) {
            foreach ($definitions[$role]['capabilities'] as $capability => $granted) {
                $capabilities[$capability] = $granted;
            }
        }

        foreach ($this->ownCapabilities() as $capability => $granted) {
            $capabilities[$capability] = $granted;
        }

        return $capabilities;
    }

    /**
     * Whether the user has a primitive capability (or holds a role of that
     * name). Unknown capabilities are denied.
     */
    public function hasCapability(string $capability): bool
    {
        return $this->capabilities()[$capability] ?? false;
    }

    /**
     * Users holding any of the given roles, matched on the role entry stored
     * as true in their capabilities row.
     *
     * @param  Builder<static>  $query
     * @param  string|array<array-key, mixed>  $roles  role names; anything else throws
     *
     * @throws InvalidArgumentException for a role name that is not a string
     */
    public function scopeRole(Builder $query, string|array $roles): void
    {
        $roles = (array) $roles;

        foreach ($roles as $role) {
            if (! is_string($role)) {
                throw new InvalidArgumentException(sprintf('A role name must be a string, %s given.', get_debug_type($role)));
            }
        }

        if ($roles === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $model = $query->getModel();
        $key = $model->capabilitiesKey();
        $usersKey = $model->getQualifiedKeyName();

        $query->whereExists(static function (QueryBuilder $meta) use ($roles, $key, $usersKey): void {
            $meta->from('usermeta')
                ->whereColumn('usermeta.user_id', $usersKey)
                ->where('usermeta.meta_key', $key)
                ->where(static function (QueryBuilder $match) use ($roles): void {
                    foreach ($roles as $role) {
                        self::whereHoldsRole($match, $role);
                    }
                });
        });
    }

    /**
     * ORs a case-sensitive match of "s:<length>:"<role>";b:1;" anywhere in
     * the serialized capabilities, with LIKE wildcards in the role escaped.
     */
    private static function whereHoldsRole(QueryBuilder $match, string $role): void
    {
        $needle = serialize($role).'b:1;';
        $pattern = '%'.strtr($needle, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
        $column = $match->getGrammar()->wrap('usermeta.meta_value');
        $connection = $match->getConnection();

        switch ($connection instanceof Connection ? $connection->getDriverName() : '') {
            case 'mysql':
            case 'mariadb':
                // Compared as bytes, so the column's case- and accent-insensitive collation is not used.
                $match->orWhereRaw("{$column} LIKE CAST(? AS BINARY) ESCAPE '!'", [$pattern]);

                break;
            case 'sqlite':
                // SQLite's LIKE ignores ASCII case; instr() does not.
                $match->orWhereRaw("({$column} LIKE ? ESCAPE '!' AND instr({$column}, ?) > 0)", [$pattern, $needle]);

                break;
            default:
                $match->orWhereRaw("{$column} LIKE ? ESCAPE '!'", [$pattern]);
        }
    }

    /**
     * The user's own entries, from the capabilities row with the lowest id.
     * Anything but an array of entries counts as none.
     *
     * @return array<string, bool>
     */
    private function ownCapabilities(): array
    {
        return self::grants($this->getRawMeta($this->capabilitiesKey()));
    }

    /**
     * A stored capabilities array as name => granted. Only a truthy scalar
     * grants; arrays, objects and null deny.
     *
     * @return array<string, bool>
     */
    private static function grants(mixed $stored): array
    {
        $grants = [];

        foreach (is_array($stored) ? $stored : [] as $name => $value) {
            $grants[(string) $name] = is_scalar($value) && (bool) $value;
        }

        return $grants;
    }
}
