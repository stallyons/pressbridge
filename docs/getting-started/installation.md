---
title: Installation
description: Install PressBridge with Composer and connect it to your WordPress database, in Laravel or in plain PHP.
---

# Installation

PressBridge 2.x needs PHP 8.0 or later and Laravel 9 to 13, or no framework at all.

## Install the package

```bash
composer require stallyons/pressbridge
```

In Laravel, the service provider is discovered automatically. You don't need to register it.

## Publish the config (optional)

Publishing the config is optional. Every key you leave out keeps its default:

```bash
php artisan vendor:publish --tag=pressbridge-config
```

This writes `config/pressbridge.php`. See [Configuration](../reference/configuration.md) for every key.

## Add the `wordpress` connection

PressBridge models use the database connection named `wordpress`, unless you set another one in `pressbridge.connection`.

Point it at your WordPress database in `.env`:

```ini
WP_DB_HOST=127.0.0.1
WP_DB_PORT=3306
WP_DB_DATABASE=wordpress
WP_DB_USERNAME=root
WP_DB_PASSWORD=
WP_DB_PREFIX=wp_
```

Then add the connection to the `connections` array in `config/database.php`:

```php
'wordpress' => [
    'driver'   => 'mysql',
    'host'     => env('WP_DB_HOST', '127.0.0.1'),
    'port'     => env('WP_DB_PORT', '3306'),
    'database' => env('WP_DB_DATABASE', 'wordpress'),
    'username' => env('WP_DB_USERNAME', 'root'),
    'password' => env('WP_DB_PASSWORD', ''),
    'prefix'   => env('WP_DB_PREFIX', 'wp_'),
    'charset'  => 'utf8mb4',
    'collation'=> 'utf8mb4_unicode_ci',
    'strict'   => false,
],
```

Keep `'strict' => false` on this connection. WordPress stores `0000-00-00 00:00:00` in date columns that have no date (a draft's `post_date_gmt`, for example). MySQL's strict mode rejects that value, so saving such a post would fail. WordPress itself turns those SQL modes off for its own connections.

To use several WordPress databases, or a different table prefix per model, see [Connections](../guides/connections.md).

## Install without Laravel

Run the same `composer require`, then connect once at startup and use the models:

```php
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;

Database::connect([
    'host'     => '127.0.0.1',
    'database' => 'wordpress',
    'username' => 'root',
    'password' => '',
    'prefix'   => 'wp_',
]);

echo Post::published()->count();
```

`Database::connect()` registers the connection under the name `wordpress`. It uses `utf8mb4` and turns strict mode off for you.

## Check the setup

In Laravel, run the doctor. It checks the connection, the table prefix, the core tables and more, and never prints secrets:

```bash
php artisan pressbridge:doctor
```

See [Doctor](../guides/doctor.md) for every check, and how to run them without Laravel.

## Next steps

- [Quick start](quickstart.md): list your WordPress posts from a Laravel route.
- [Moving from Corcel](../moving-from-corcel.md): switch an app that uses Corcel today.
