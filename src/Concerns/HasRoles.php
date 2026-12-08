<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Stallyons\PressBridge\Support\RuntimeCapabilities;
use Stallyons\PressBridge\Support\Serialization;
use Stallyons\PressBridge\Support\SiteOptions;

/**
 * Reads WordPress roles and primitive capabilities: the role definitions in
 * the <prefix>user_roles option and the user's own entries in the
 * <prefix>capabilities usermeta row.
 *
 * assignRole() and removeRole() write the capabilities row and the
 * <prefix>user_level row the way WordPress leaves them.
 *
 * Only primitive capabilities are answered. Meta capabilities (edit_post
 * with an ID), plugin filters and super admins need WordPress itself and are
 * not covered. Capabilities WordPress decides from its configuration are
 * denied (see RuntimeCapabilities). On any doubt (missing or malformed data)
 * the answer is "no".
 */
trait HasRoles
{
    /**
     * The role definitions read for this instance, by connection and table
     * prefix.
     *
     * @var array<string, array<string, array{name: string, capabilities: array<string, bool>}>>
     */
    private array $loadedRoleDefinitions = [];

    /**
     * The usermeta key of the user's roles and own capabilities.
     */
    protected function capabilitiesKey(): string
    {
        return $this->getTablePrefix().'capabilities';
    }

    /**
     * The roles defined in the <prefix>user_roles option, by role name. A
     * missing or malformed option defines no roles. Read once per instance,
     * connection and table prefix.
     *
     * @return array<string, array{name: string, capabilities: array<string, bool>}>
     */
    public function roleDefinitions(): array
    {
        $key = ($this->getConnectionName() ?? '')."\0".$this->getTablePrefix();

        if (isset($this->loadedRoleDefinitions[$key])) {
            return $this->loadedRoleDefinitions[$key];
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

        return $this->loadedRoleDefinitions[$key] = $definitions;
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
     * included) overriding them all. Last, the capabilities WordPress decides
     * at run time are set to false: do_not_allow always, the configuration-
     * dependent ones unless listed in pressbridge.capabilities.allow, and on
     * a multisite database the ones WordPress keeps for super admins.
     *
     * @return array<string, bool>
     */
    public function capabilities(): array
    {
        return $this->withoutRuntimeCapabilities(self::merged($this->ownCapabilities(), $this->roleDefinitions()));
    }

    /**
     * The capabilities of each defined role held, in stored order (a later
     * role overriding an earlier one), then the user's own entries
     * overriding them all.
     *
     * @param  array<string, bool>  $own
     * @param  array<string, array{name: string, capabilities: array<string, bool>}>  $definitions
     * @return array<string, bool>
     */
    private static function merged(array $own, array $definitions): array
    {
        $capabilities = [];

        foreach ($own as $role => $held) {
            if ($held && isset($definitions[$role])) {
                foreach ($definitions[$role]['capabilities'] as $capability => $granted) {
                    $capabilities[$capability] = $granted;
                }
            }
        }

        foreach ($own as $capability => $granted) {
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
     * Gives the user a defined role, appended after the entries already
     * stored. A role already held leaves the capabilities row as it is.
     *
     * @throws InvalidArgumentException for a role that is not defined
     * @throws LogicException for a user that is not saved
     * @throws RuntimeException when a meta row cannot be saved (nothing is written)
     */
    public function assignRole(string $role): static
    {
        return $this->writeRole($role, true);
    }

    /**
     * Takes a role from the user, also one whose definition was deleted
     * from the site. A role not held leaves the capabilities row as it is;
     * user_level is rewritten either way.
     *
     * @throws LogicException for a user that is not saved
     * @throws RuntimeException when a meta row cannot be saved (nothing is written)
     */
    public function removeRole(string $role): static
    {
        return $this->writeRole($role, false);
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
        $connection = $match->getConnection();
        // The SQL stays a fixed string: the subquery's only table is usermeta,
        // and an unqualified column name binds to the innermost query first.

        switch ($connection instanceof Connection ? $connection->getDriverName() : '') {
            case 'mysql':
            case 'mariadb':
                // Compared as bytes, so the column's case- and accent-insensitive collation is not used.
                $match->orWhereRaw("meta_value LIKE CAST(? AS BINARY) ESCAPE '!'", [$pattern]);

                break;
            case 'sqlite':
                // SQLite's LIKE ignores ASCII case; instr() does not.
                $match->orWhereRaw("(meta_value LIKE ? ESCAPE '!' AND instr(meta_value, ?) > 0)", [$pattern, $needle]);

                break;
            default:
                $match->orWhereRaw("meta_value LIKE ? ESCAPE '!'", [$pattern]);
        }
    }

    /**
     * In one transaction: locks the user's capabilities rows, sets or unsets
     * the role in the lowest one (or inserts one), then rewrites
     * <prefix>user_level from the roles held. Other entries keep their
     * stored values and order. A save that is cancelled (by an observer,
     * for example) throws, which rolls the whole write back.
     */
    private function writeRole(string $role, bool $assign): static
    {
        if (! $this->exists || $this->getKey() === null) {
            throw new LogicException('Save the user before changing its roles.');
        }

        $definitions = $this->roleDefinitions();

        // Removing grants nothing, so a held role whose definition is gone can still be removed.
        if ($assign && ! isset($definitions[$role])) {
            throw new InvalidArgumentException(sprintf('The role "%s" is not defined.', $role));
        }

        try {
            $this->getConnection()->transaction(function () use ($role, $assign, $definitions): void {
                $rows = $this->meta()
                    ->where('meta_key', $this->capabilitiesKey())
                    ->orderBy('umeta_id')
                    ->lockForUpdate()
                    ->get();
                $row = $rows->first();
                $stored = $row === null ? null : $row->getAttribute('value');
                $entries = is_array($stored) ? $stored : [];
                $held = self::grants($entries)[$role] ?? false;

                if ($assign && ! $held) {
                    $entries[$role] = true;
                } elseif (! $assign && $held) {
                    unset($entries[$role]);
                }

                $value = serialize($entries);

                if ($row === null) {
                    // A removal from a user without a row has nothing to write.
                    if ($assign && ! $this->meta()->create(['meta_key' => $this->capabilitiesKey(), 'meta_value' => $value])->exists) {
                        throw new RuntimeException("The user's capabilities row could not be saved.");
                    }
                } elseif ($row->getAttribute('meta_value') !== $value) {
                    $row->setAttribute('meta_value', $value);

                    if (! $row->save()) {
                        throw new RuntimeException("The user's capabilities row could not be saved.");
                    }
                }

                if (! $this->saveMeta($this->getTablePrefix().'user_level', self::userLevel($entries, $definitions))) {
                    throw new RuntimeException("The user's user_level row could not be saved.");
                }
            });
        } finally {
            $this->unsetRelation('meta');
            $this->unsetRelation('fields');
        }

        return $this;
    }

    /**
     * The highest level_N among the user's granted capabilities (the roles'
     * and the user's own, merged as in capabilities()), or 0.
     *
     * @param  array<array-key, mixed>  $entries
     * @param  array<string, array{name: string, capabilities: array<string, bool>}>  $definitions
     */
    private static function userLevel(array $entries, array $definitions): int
    {
        $level = 0;

        foreach (self::merged(self::grants($entries), $definitions) as $capability => $granted) {
            if ($granted && preg_match('/^level_(\d+)$/D', $capability, $match) === 1) {
                $level = max($level, (int) $match[1]);
            }
        }

        return $level;
    }

    /**
     * Sets to false the granted capabilities that WordPress would deny at run
     * time. The multisite check runs only when one of its capabilities is
     * still granted.
     *
     * @param  array<string, bool>  $capabilities
     * @return array<string, bool>
     */
    private function withoutRuntimeCapabilities(array $capabilities): array
    {
        $allowed = self::allowedRuntimeCapabilities();
        $denied = RuntimeCapabilities::ALWAYS_DENIED;

        foreach (RuntimeCapabilities::RUNTIME as $capability) {
            if (! in_array($capability, $allowed, true)) {
                $denied[] = $capability;
            }
        }

        foreach ($denied as $capability) {
            if ($capabilities[$capability] ?? false) {
                $capabilities[$capability] = false;
            }
        }

        $granted = array_filter(RuntimeCapabilities::MULTISITE_DENIED, static fn (string $capability): bool => $capabilities[$capability] ?? false);

        if ($granted !== [] && RuntimeCapabilities::isMultisite($this->getConnection(), $this->getTablePrefix())) {
            foreach ($granted as $capability) {
                $capabilities[$capability] = false;
            }
        }

        return $capabilities;
    }

    /**
     * The names in pressbridge.capabilities.allow (none without a Laravel
     * config).
     *
     * @return list<string>
     */
    private static function allowedRuntimeCapabilities(): array
    {
        $allowed = static::config()?->get('pressbridge.capabilities.allow');

        return is_array($allowed) ? array_values(array_filter($allowed, 'is_string')) : [];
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
