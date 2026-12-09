<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Hashing;

use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Stallyons\PressBridge\Model as PressBridgeModel;
use Stallyons\PressBridge\Support\ContainerConfig;

/**
 * Chooses the hash format new passwords are written in: one the site's own
 * WordPress can verify. A "$wp$2y$" hash on a site older than 6.8 would lock
 * the user out of WordPress, so wp-bcrypt is chosen only when the site is
 * known to run 6.8 or later.
 */
final class HashFormat
{
    private const FORMAT_KEY = 'pressbridge.auth.hash_format';

    private const VERSION_KEY = 'pressbridge.auth.wordpress_version';

    /** Seconds a "no wp-bcrypt hash here" answer is kept. */
    private const NEGATIVE_TTL = 300;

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
        $config = ContainerConfig::repository();

        $configured = $config === null ? null : $config->get(self::FORMAT_KEY);
        $format = self::normalizeFormat($configured);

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

        return self::tableHoldsWpBcrypt($model)
            ? WordPressHasher::FORMAT_WP_BCRYPT
            : WordPressHasher::FORMAT_PHPASS;
    }

    public static function hasherFor(Model $model): WordPressHasher
    {
        return new WordPressHasher(self::for($model));
    }

    /**
     * Forgets what was learned from the users tables.
     */
    public static function flush(): void
    {
        self::$wpBcryptSites = [];
        self::$phpassSites = [];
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

    private static function tableHoldsWpBcrypt(Model $model): bool
    {
        // No database set up at all: nothing to look at, so the format every WordPress can read.
        if ($model::getConnectionResolver() === null) {
            return false;
        }

        try {
            $connection = $model->getConnection();
        } catch (InvalidArgumentException $e) {
            // The users connection is not configured (older Illuminate throws this exact class,
            // newer ones a subclass): there is nothing to look at.
            return false;
        }

        $prefix = $model instanceof PressBridgeModel ? $model->getTablePrefix() : $connection->getTablePrefix();
        $key = $connection->getName()."\0".$connection->getDatabaseName()."\0".$prefix;

        if (isset(self::$wpBcryptSites[$key])) {
            return true;
        }

        if (isset(self::$phpassSites[$key]) && self::now() < self::$phpassSites[$key]) {
            return false;
        }

        if (! $model->newModelQuery()->where('user_pass', 'like', '$wp$%')->exists()) {
            self::$phpassSites[$key] = self::now() + self::NEGATIVE_TTL;

            return false;
        }

        unset(self::$phpassSites[$key]);
        self::$wpBcryptSites[$key] = true;

        return true;
    }
}
