<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Compat;

use Closure;
use Composer\Autoload\ClassLoader;
use Composer\InstalledVersions;
use ReflectionClass;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Concerns\OrderScopes;
use Stallyons\PressBridge\Concerns\Shortcodes;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\PressBridge;

/**
 * Lets code written for Corcel keep its Corcel\... class names. Once
 * registered, an autoloader aliases each Corcel class to its PressBridge class
 * the first time it is used. Corcel classes PressBridge does not have stay
 * undefined.
 *
 * Laravel apps turn this on with compat.corcel_aliases; plain PHP apps call
 * CorcelAliases::register() themselves.
 */
final class CorcelAliases
{
    private const PREFIX = 'Corcel\\';

    private const TARGET_PREFIX = 'Stallyons\\PressBridge\\';

    /**
     * Corcel classes whose PressBridge name differs, keyed in lower case.
     * A null target has no PressBridge counterpart. Corcel 7+ names its
     * traits Corcel\Concerns\..., which the prefix rule already maps.
     */
    private const EXPLICIT = [
        'corcel\\corcel' => PressBridge::class,
        'corcel\\laravel\\corcelserviceprovider' => PressBridgeServiceProvider::class,
        'corcel\\model\\collection\\metacollection' => MetaCollection::class,
        // Corcel's trait names before 7.0.
        'corcel\\traits\\aliasestrait' => Aliases::class,
        'corcel\\traits\\hasmetafields' => MetaFields::class,
        'corcel\\traits\\orderedtrait' => OrderScopes::class,
        'corcel\\traits\\shortcodestrait' => Shortcodes::class,
        // Once the ACF concern exists, Corcel\Concerns\AdvancedCustomFields
        // and the older Corcel\Traits\HasAcfFields each need an entry here
        // if its PressBridge name differs.
        'corcel\\woocommerce\\traits\\addressestrait' => null,
    ];

    private const CORCEL_PACKAGE = 'jgrossi/corcel';

    private static bool $registered = false;

    private static ?Closure $detector = null;

    /**
     * Start aliasing Corcel class names. Returns false, and registers
     * nothing, when Corcel itself (jgrossi/corcel) is installed. Safe to
     * call again.
     */
    public static function register(): bool
    {
        if (self::$registered) {
            return true;
        }

        if (self::corcelInstalled()) {
            return false;
        }

        spl_autoload_register(static function (string $class): void {
            self::load($class);
        }, true, true);

        self::$registered = true;

        return true;
    }

    /**
     * The PressBridge class, interface or trait a Corcel class name aliases
     * to, or null when there is none.
     */
    public static function map(string $corcelClass): ?string
    {
        $corcelClass = ltrim($corcelClass, '\\');

        if (strncasecmp($corcelClass, self::PREFIX, strlen(self::PREFIX)) !== 0 || strlen($corcelClass) === strlen(self::PREFIX)) {
            return null;
        }

        $key = strtolower($corcelClass);
        $target = array_key_exists($key, self::EXPLICIT)
            ? self::EXPLICIT[$key]
            : self::TARGET_PREFIX.substr($corcelClass, strlen(self::PREFIX));

        if ($target === null) {
            return null;
        }

        if (! class_exists($target) && ! interface_exists($target) && ! trait_exists($target)) {
            return null;
        }

        return $target;
    }

    /**
     * Whether Corcel is installed. Its Composer package is jgrossi/corcel
     * (its add-ons are corcel/acf and corcel/woocommerce). Never autoloads
     * a Corcel class, which would trigger the aliases.
     */
    public static function corcelInstalled(): bool
    {
        if (self::$detector !== null) {
            return (bool) (self::$detector)();
        }

        if (class_exists(InstalledVersions::class)) {
            return InstalledVersions::isInstalled(self::CORCEL_PACKAGE);
        }

        if (class_exists(ClassLoader::class, false)) {
            $file = (new ReflectionClass(ClassLoader::class))->getFileName();

            return $file !== false && self::installedInVendorDir(dirname($file, 2));
        }

        return false;
    }

    /**
     * Whether Corcel's package folder exists in a Composer vendor folder.
     *
     * @internal
     */
    public static function installedInVendorDir(string $vendorDir): bool
    {
        return is_dir($vendorDir.'/'.self::CORCEL_PACKAGE);
    }

    /**
     * Replace Corcel detection, for tests. Null restores the default.
     */
    public static function detectUsing(?callable $detector): void
    {
        self::$detector = $detector === null ? null : Closure::fromCallable($detector);
    }

    private static function load(string $class): void
    {
        $target = self::map($class);

        if ($target !== null) {
            class_alias($target, $class);
        }
    }
}
