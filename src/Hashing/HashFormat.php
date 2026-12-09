<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Hashing;

use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Stallyons\PressBridge\Model as PressBridgeModel;
use Stallyons\PressBridge\Support\ContainerConfig;
use Throwable;

/**
 * Chooses the hash format new passwords are written in: one the site's own
 * WordPress can verify. A "$wp$2y$" hash on a site older than 6.8 would lock
 * the user out of WordPress, so wp-bcrypt is chosen only when the site is
 * known to run 6.8 or later.
 *
 * What the users table showed is remembered in this process and, when the
 * app has a cache store, in that store too, so it holds across requests.
 */
final class HashFormat
{
    private const FORMAT_KEY = 'pressbridge.auth.hash_format';

    private const VERSION_KEY = 'pressbridge.auth.wordpress_version';

    /** Seconds a "no wp-bcrypt hash here" answer is kept. */
    private const NEGATIVE_TTL = 300;

    /** Seconds a "wp-bcrypt hashes here" answer is kept in the app's cache store. */
    private const POSITIVE_STORE_TTL = 86400;

    /** Prefix of the app cache keys. */
    private const STORE_PREFIX = 'pressbridge.hash_format.';

    /**
     * Connections, databases and table prefixes known to hold a wp-bcrypt
     * hash. Kept for the life of the process: a site never goes back.
     *
     * @var array<string, true>
     */
    private static array $wpBcryptSites = [];

    /**
     * Connections, databases and table prefixes found without a wp-bcrypt
     * hash, each with the clock time the answer expires. Kept for a short
     * while only, so a site that upgrades to 6.8 is noticed within minutes,
     * while a run of failed logins doesn't scan the users table each time.
     *
     * @var array<string, float>
     */
    private static array $phpassSites = [];

    /** @var (callable(): float)|null */
    private static $clock = null;

    /**
     * The format for new hashes in the model's users table.
     *
     * @return WordPressHasher::FORMAT_*|string
     */
    public static function for(Model $model): string
    {
        $configured = self::fromConfig();

        if ($configured !== null) {
            return $configured;
        }

        return self::tableHoldsWpBcrypt($model)
            ? WordPressHasher::FORMAT_WP_BCRYPT
            : WordPressHasher::FORMAT_PHPASS;
    }

    /**
     * The format for() would return, when it is known without looking at
     * the users table (from config or a remembered answer); otherwise null.
     *
     * @return WordPressHasher::FORMAT_*|string|null
     */
    public static function known(Model $model): ?string
    {
        $configured = self::fromConfig();

        if ($configured !== null) {
            return $configured;
        }

        $key = self::siteKey($model);

        // No database to look at: for() answers phpass without a query.
        if ($key === null) {
            return WordPressHasher::FORMAT_PHPASS;
        }

        $cached = self::cached($key);

        if ($cached === null) {
            return null;
        }

        return $cached ? WordPressHasher::FORMAT_WP_BCRYPT : WordPressHasher::FORMAT_PHPASS;
    }

    /**
     * A hasher that writes the format chosen for the model's site (see for()).
     */
    public static function hasherFor(Model $model): WordPressHasher
    {
        return new WordPressHasher(self::for($model));
    }

    /**
     * Forgets what this process learned from the users tables. The app's
     * cache store is left alone; see forget().
     */
    public static function flush(): void
    {
        self::$wpBcryptSites = [];
        self::$phpassSites = [];
    }

    /**
     * Forgets the answer for the model's users table, in this process and in
     * the app's cache store: after upgrading a site to WordPress 6.8, for
     * example.
     */
    public static function forget(Model $model): void
    {
        $key = self::siteKey($model);

        if ($key === null) {
            return;
        }

        unset(self::$wpBcryptSites[$key], self::$phpassSites[$key]);

        $store = self::store();

        if ($store === null) {
            return;
        }

        try {
            $store->forget(self::storeKey($key));
        } catch (Throwable $e) {
            // The store is unavailable: there is nothing kept there to forget.
        }
    }

    /**
     * Replaces the monotonic clock (seconds) used to expire a cached
     * negative answer; null restores it. For tests.
     *
     * @internal
     *
     * @param  (callable(): float)|null  $clock
     */
    public static function setClock(?callable $clock): void
    {
        self::$clock = $clock;
    }

    private static function now(): float
    {
        if (self::$clock !== null) {
            return (self::$clock)();
        }

        return hrtime(true) / 1e9;
    }

    /**
     * The format the configuration decides (hash_format, then
     * wordpress_version), or null when it leaves the choice to the table.
     */
    private static function fromConfig(): ?string
    {
        $config = ContainerConfig::repository();

        $format = self::normalizeFormat($config === null ? null : $config->get(self::FORMAT_KEY));

        if ($format !== 'auto') {
            return $format;
        }

        $version = $config === null ? null : $config->get(self::VERSION_KEY);

        if (is_string($version) || is_int($version) || is_float($version)) {
            $version = trim((string) $version);

            if ($version !== '') {
                return version_compare($version, '6.8', '>=')
                    ? WordPressHasher::FORMAT_WP_BCRYPT
                    : WordPressHasher::FORMAT_PHPASS;
            }
        }

        return null;
    }

    /**
     * @param  mixed  $configured
     */
    private static function normalizeFormat($configured): string
    {
        if ($configured === null) {
            return 'auto';
        }

        $format = is_string($configured) ? strtolower(trim($configured)) : null;

        if ($format === 'auto' || $format === WordPressHasher::FORMAT_WP_BCRYPT || $format === WordPressHasher::FORMAT_PHPASS) {
            return $format;
        }

        throw new InvalidArgumentException(
            'The setting '.self::FORMAT_KEY.' must be "auto", "wp-bcrypt" or "phpass".'
        );
    }

    /**
     * The connection, database and table prefix of the model's users table,
     * or null when there is no database to look at.
     */
    private static function siteKey(Model $model): ?string
    {
        if ($model::getConnectionResolver() === null) {
            return null;
        }

        try {
            $connection = $model->getConnection();
        } catch (InvalidArgumentException $e) {
            // The users connection is not configured (older Illuminate throws this exact class,
            // newer ones a subclass): there is nothing to look at.
            return null;
        }

        $prefix = $model instanceof PressBridgeModel ? $model->getTablePrefix() : $connection->getTablePrefix();

        return $connection->getName()."\0".$connection->getDatabaseName()."\0".$prefix;
    }

    private static function tableHoldsWpBcrypt(Model $model): bool
    {
        $key = self::siteKey($model);

        // No database set up at all: nothing to look at, so the format every WordPress can read.
        if ($key === null) {
            return false;
        }

        $cached = self::cached($key);

        if ($cached !== null) {
            return $cached;
        }

        $holds = $model->newModelQuery()->where('user_pass', 'like', '$wp$%')->exists();
        self::remember($key, $holds);

        return $holds;
    }

    /**
     * The remembered answer: from this process first, then from the app's
     * cache store (copied into this process). Null when neither has one.
     */
    private static function cached(string $key): ?bool
    {
        if (isset(self::$wpBcryptSites[$key])) {
            return true;
        }

        if (isset(self::$phpassSites[$key]) && self::now() < self::$phpassSites[$key]) {
            return false;
        }

        $store = self::store();

        if ($store === null) {
            return null;
        }

        try {
            $stored = $store->get(self::storeKey($key));
        } catch (Throwable $e) {
            return null;
        }

        if (! is_array($stored)) {
            return null;
        }

        $format = $stored[0] ?? null;
        $until = $stored[1] ?? null;

        if ($format === WordPressHasher::FORMAT_WP_BCRYPT) {
            self::$wpBcryptSites[$key] = true;

            return true;
        }

        // A negative answer carries its expiry, so a copy never outlives the original.
        if ($format === WordPressHasher::FORMAT_PHPASS && is_int($until) && $until > time()) {
            self::$phpassSites[$key] = self::now() + ($until - time());

            return false;
        }

        return null;
    }

    private static function remember(string $key, bool $holdsWpBcrypt): void
    {
        if ($holdsWpBcrypt) {
            unset(self::$phpassSites[$key]);
            self::$wpBcryptSites[$key] = true;
            $value = [WordPressHasher::FORMAT_WP_BCRYPT, null];
            $ttl = self::POSITIVE_STORE_TTL;
        } else {
            self::$phpassSites[$key] = self::now() + self::NEGATIVE_TTL;
            $value = [WordPressHasher::FORMAT_PHPASS, time() + self::NEGATIVE_TTL];
            $ttl = self::NEGATIVE_TTL;
        }

        $store = self::store();

        if ($store === null) {
            return;
        }

        try {
            $store->put(self::storeKey($key), $value, $ttl);
        } catch (Throwable $e) {
            // The store is unavailable: this process still remembers the answer.
        }
    }

    /**
     * The app's cache store, resolved when needed, or null when none is
     * bound or it can't be built.
     */
    private static function store(): ?CacheRepository
    {
        try {
            $container = Container::getInstance();

            if (! $container->bound(CacheRepository::class)) {
                return null;
            }

            /** @var mixed $store whatever the app bound; checked below */
            $store = $container->make(CacheRepository::class);
        } catch (Throwable $e) {
            return null;
        }

        return $store instanceof CacheRepository ? $store : null;
    }

    private static function storeKey(string $key): string
    {
        return self::STORE_PREFIX.sha1($key);
    }
}
