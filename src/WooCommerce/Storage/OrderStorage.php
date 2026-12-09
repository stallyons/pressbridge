<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Storage;

use DateTimeZone;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use InvalidArgumentException;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Support\ContainerConfig;
use Stallyons\PressBridge\Support\SiteOptions;
use Throwable;

/**
 * Decides where a site keeps its WooCommerce orders: in its own order
 * tables ("hpos") or as posts ("posts").
 *
 * The setting pressbridge.woocommerce.order_storage (or useStorage()) can name the
 * storage. Otherwise ("auto") the site's option
 * woocommerce_custom_orders_table_enabled decides: "yes" means hpos, any
 * other value or no option means posts.
 *
 * What a site's options showed (the storage, its price decimals and its
 * timezone) is
 * remembered per connection, database and table prefix for TTL seconds, in
 * this process and, when the app has a cache store, in that store too. A
 * site that switches storage is noticed within that time.
 */
final class OrderStorage
{
    /** Seconds an answer is kept, whichever storage it names. */
    public const TTL = 300;

    public const HPOS = 'hpos';

    public const POSTS = 'posts';

    private const CONFIG_KEY = 'pressbridge.woocommerce.order_storage';

    private const STORAGE_OPTION = 'woocommerce_custom_orders_table_enabled';

    private const DECIMALS_OPTION = 'woocommerce_price_num_decimals';

    private const TIMEZONE_OPTION = 'timezone_string';

    private const OFFSET_OPTION = 'gmt_offset';

    /** The largest UTC offset, in minutes, a site timezone can have. */
    private const MAX_OFFSET_MINUTES = 14 * 60;

    /** Shown when the option is missing or not a whole number. */
    private const DEFAULT_DECIMALS = 2;

    /** Prefix of the app cache keys. */
    private const STORE_PREFIX = 'pressbridge.order_storage.';

    /**
     * Per connection, database and prefix: the storage the options name,
     * the price decimals, the timezone name, and the clock time the answer
     * expires.
     *
     * @var array<string, array{string, int, string, float}>
     */
    private static array $sites = [];

    private static ?string $override = null;

    /** @var (callable(): float)|null */
    private static $clock = null;

    /**
     * The order store of the context model's site (its connection and
     * table prefix).
     */
    public static function for(Model $context): OrderStore
    {
        $configured = self::$override ?? self::fromConfig();
        [$detected, $decimals, $timezone] = self::site($context);
        $timezone = new DateTimeZone($timezone);

        return ($configured ?? $detected) === self::HPOS
            ? new HposStore($decimals, $timezone)
            : new PostsStore($decimals, $timezone);
    }

    /**
     * Names the storage without Laravel config ("hpos" or "posts"; "auto"
     * or null goes back to the setting). Wins over the setting.
     */
    public static function useStorage(?string $storage): void
    {
        $storage = $storage === null ? 'auto' : self::normalize($storage, 'OrderStorage::useStorage()');

        self::$override = $storage === 'auto' ? null : $storage;
    }

    /**
     * Forgets what this process learned from the sites' options. The app's
     * cache store and useStorage() are left alone; see forget() and reset().
     */
    public static function flush(): void
    {
        self::$sites = [];
    }

    /**
     * flush(), and drops the storage named with useStorage().
     */
    public static function reset(): void
    {
        self::flush();
        self::$override = null;
    }

    /**
     * Forgets the answer for the model's site, in this process and in the
     * app's cache store: after switching the site's order storage, for
     * example.
     */
    public static function forget(Model $context): void
    {
        $key = self::siteKey($context);
        unset(self::$sites[$key]);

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
     * Replaces the monotonic clock (seconds) used to expire answers; null
     * restores it. For tests.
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
     * The storage the setting names, or null for "auto" (or no setting).
     */
    private static function fromConfig(): ?string
    {
        $config = ContainerConfig::repository();

        if ($config === null) {
            return null;
        }

        /** @var mixed $value */
        $value = $config->get(self::CONFIG_KEY);

        if ($value === null) {
            return null;
        }

        $storage = self::normalize($value, 'The setting '.self::CONFIG_KEY);

        return $storage === 'auto' ? null : $storage;
    }

    /**
     * @param  mixed  $value
     */
    private static function normalize($value, string $what): string
    {
        $storage = is_string($value) ? strtolower(trim($value)) : null;

        if ($storage === 'auto' || $storage === self::HPOS || $storage === self::POSTS) {
            return $storage;
        }

        throw new InvalidArgumentException($what.' must be "auto", "hpos" or "posts".');
    }

    /**
     * The storage the site's options name, its price decimals and its
     * timezone name.
     *
     * @return array{string, int, string}
     */
    private static function site(Model $context): array
    {
        $key = self::siteKey($context);
        $cached = self::cached($key);

        if ($cached !== null) {
            return $cached;
        }

        $options = SiteOptions::many($context, [self::STORAGE_OPTION, self::DECIMALS_OPTION, self::TIMEZONE_OPTION, self::OFFSET_OPTION]);
        $answer = [
            ($options[self::STORAGE_OPTION] ?? null) === 'yes' ? self::HPOS : self::POSTS,
            self::decimals($options[self::DECIMALS_OPTION] ?? null),
            self::timezone($options[self::TIMEZONE_OPTION] ?? null, $options[self::OFFSET_OPTION] ?? null),
        ];
        self::remember($key, $answer);

        return $answer;
    }

    private static function decimals(?string $value): int
    {
        $value = $value === null ? '' : trim($value);

        return ctype_digit($value) ? (int) $value : self::DEFAULT_DECIMALS;
    }

    /**
     * The site's timezone name: a valid named zone, else the UTC offset in
     * hours (fractions allowed: 5.5 is "+05:30"), else "UTC".
     */
    private static function timezone(?string $zone, ?string $offset): string
    {
        $zone = $zone === null ? '' : trim($zone);

        if ($zone !== '' && self::isZoneName($zone)) {
            return $zone;
        }

        $offset = $offset === null ? '' : trim($offset);

        if (! is_numeric($offset)) {
            return 'UTC';
        }

        $minutes = (int) round((float) $offset * 60);

        if ($minutes === 0 || abs($minutes) > self::MAX_OFFSET_MINUTES) {
            return 'UTC';
        }

        return sprintf('%s%02d:%02d', $minutes < 0 ? '-' : '+', intdiv(abs($minutes), 60), abs($minutes) % 60);
    }

    private static function isZoneName(string $zone): bool
    {
        return in_array($zone, DateTimeZone::listIdentifiers(DateTimeZone::ALL_WITH_BC), true);
    }

    private static function siteKey(Model $context): string
    {
        $connection = $context->getConnection();

        return $connection->getName()."\0".$connection->getDatabaseName()."\0".$context->getTablePrefix();
    }

    /**
     * The remembered answer: from this process first, then from the app's
     * cache store (copied into this process). Null when neither has one.
     *
     * @return array{string, int, string}|null
     */
    private static function cached(string $key): ?array
    {
        if (isset(self::$sites[$key])) {
            [$storage, $decimals, $timezone, $until] = self::$sites[$key];

            if (self::now() < $until) {
                return [$storage, $decimals, $timezone];
            }

            unset(self::$sites[$key]);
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

        $storage = $stored[0] ?? null;
        $decimals = $stored[1] ?? null;
        $timezone = $stored[2] ?? null;
        $until = $stored[3] ?? null;

        if (($storage !== self::HPOS && $storage !== self::POSTS) || ! is_int($decimals) || $decimals < 0) {
            return null;
        }

        // Only a name timezone() could have produced: DateTimeZone accepts it.
        if (! is_string($timezone) || ! (self::isZoneName($timezone) || preg_match('/^[+-][0-9]{2}:[0-9]{2}$/', $timezone) === 1)) {
            return null;
        }

        // The stored answer carries its expiry, so a copy never outlives the original.
        if (! is_int($until) || $until <= time()) {
            return null;
        }

        self::$sites[$key] = [$storage, $decimals, $timezone, self::now() + ($until - time())];

        return [$storage, $decimals, $timezone];
    }

    /**
     * @param  array{string, int, string}  $answer
     */
    private static function remember(string $key, array $answer): void
    {
        self::$sites[$key] = [$answer[0], $answer[1], $answer[2], self::now() + self::TTL];

        $store = self::store();

        if ($store === null) {
            return;
        }

        try {
            $store->put(self::storeKey($key), [$answer[0], $answer[1], $answer[2], time() + self::TTL], self::TTL);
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
