---
title: Connections
description: Connect PressBridge to several WordPress databases, or use it in plain PHP without Laravel.
---

# Connections

[Back to the docs index](../index.md)

Several WordPress databases, and PressBridge without Laravel.

## Several WordPress databases

Models use the connection named in `pressbridge.connection` (default `wordpress`; set it to `null` to use your app's default connection). Point one model class, or one query, at another database:

```php
class ShopPost extends Post
{
    protected $connection = 'wordpress_shop';
}

Post::on('wordpress_blog')->published()->get();
```

Related models load from the same database as the model they belong to. To read tables with a different prefix on the same connection, set `protected ?string $tablePrefix = 'wp_2_';` on the model.

If the connection does not exist, the first query throws `Stallyons\PressBridge\Exceptions\ConnectionNotConfigured`, which names the missing connection.

## Without Laravel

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

$count = Post::published()->count();
```

Call `Database::connect($params, 'shop')` again to add a second database under another name.

Coming from Corcel? See [Moving from Corcel](../moving-from-corcel.md).
