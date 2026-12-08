<?php

declare(strict_types=1);

namespace Stallyons\PressBridge;

use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Events\Dispatcher;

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
        'strict' => false,
    ];

    private static ?Capsule $capsule = null;

    private static bool $ownsDispatcher = false;

    /**
     * Register a database connection. Models use the one named "wordpress"
     * unless they set $connection, so register that name first. Call again
     * with another name to add a second WordPress database, or with the same
     * name to replace a connection.
     *
     * @param  array<string, mixed>  $params
     */
    public static function connect(array $params, string $name = Model::DEFAULT_CONNECTION): Capsule
    {
        $first = self::$capsule === null;
        $capsule = self::$capsule ??= new Capsule;

        $capsule->addConnection(array_merge(self::DEFAULTS, $params), $name);
        $capsule->getDatabaseManager()->purge($name);

        if ($first) {
            $capsule->getDatabaseManager()->setDefaultConnection($name);
            $capsule->setAsGlobal();

            if (class_exists(Dispatcher::class) && Model::getEventDispatcher() === null) {
                $capsule->setEventDispatcher(new Dispatcher(new Container));
                self::$ownsDispatcher = true;
            }

            $capsule->bootEloquent();
        }

        return $capsule;
    }

    /**
     * Close and forget the connections made by connect().
     *
     * @internal
     */
    public static function reset(): void
    {
        if (self::$ownsDispatcher) {
            Model::unsetEventDispatcher();
            self::$ownsDispatcher = false;
        }

        // Close the connections so the server sees them go now, not when PHP
        // gets round to collecting the objects.
        if (self::$capsule !== null) {
            $manager = self::$capsule->getDatabaseManager();

            foreach (array_keys($manager->getConnections()) as $name) {
                $manager->purge($name);
            }
        }

        self::$capsule = null;
        Model::unsetConnectionResolver();
    }
}
