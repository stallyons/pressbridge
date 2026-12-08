<?php

declare(strict_types=1);

namespace Stallyons\PressBridge;

use Illuminate\Database\Capsule\Manager as Capsule;

/**
 * Connects PressBridge models to a WordPress database without Laravel.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
final class Database
{
    private const DEFAULTS = [
        'driver' => 'mysql',
        'host' => '127.0.0.1',
        'charset' => 'utf8mb4',
        'collation' => 'utf8mb4_unicode_ci',
        'prefix' => 'wp_',
    ];

    private static ?Capsule $capsule = null;

    /**
     * Register a database connection. Models use the one named "wordpress"
     * unless they set $connection. Call again with another name to add a
     * second WordPress database.
     *
     * @param  array<string, mixed>  $params
     */
    public static function connect(array $params, string $name = Model::DEFAULT_CONNECTION): Capsule
    {
        $first = self::$capsule === null;
        $capsule = self::$capsule ??= new Capsule;

        $capsule->addConnection(array_merge(self::DEFAULTS, $params), $name);

        if ($first) {
            $capsule->getDatabaseManager()->setDefaultConnection($name);
            $capsule->setAsGlobal();
            $capsule->bootEloquent();
        }

        return $capsule;
    }

    /**
     * Forget the connections made by connect().
     *
     * @internal
     */
    public static function reset(): void
    {
        self::$capsule = null;
    }
}
