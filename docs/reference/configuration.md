---
title: Configuration
description: Every key in config/pressbridge.php, with its default value and what it controls.
---

# Configuration

In Laravel, PressBridge reads `config/pressbridge.php`. Publish it with:

```bash
php artisan vendor:publish --tag=pressbridge-config
```

Every key you leave out keeps its default. Keyed sections such as `auth` merge key by key, so a file that sets only `auth.hash_format` keeps the other `auth` defaults. Lists such as `content.pipeline` and `post_types` replace the default as a whole.

If the app has no `config/pressbridge.php` but has a Corcel `config/corcel.php`, PressBridge reads that file's `connection`, `post_types`, `shortcodes` and `shortcode_parser` keys instead. See [Moving from Corcel](../moving-from-corcel.md#moving-from-corcel-without-code-changes).

Without Laravel there is no config file. Each section below names the method that takes its place.

## Keys

| Key | Default | Usage |
|---|---|---|
| `connection` | `'wordpress'` | The connection from `config/database.php` that models use, unless a model sets `$connection`. `null` uses the app's default connection. See [Connections](../guides/connections.md). |
| `post_types` | `[]` | Post type classes, for example `'video' => App\Models\Video::class`. Each class must extend `Post`. Without Laravel: `Post::registerPostType()`. See [Post types](../guides/posts.md#post-types). |
| `shortcodes` | `[]` | Shortcode handlers, for example `'gallery' => App\Shortcodes\Gallery::class`. Each class implements `Stallyons\PressBridge\Shortcode`. Without Laravel: `Post::addShortcode()`. See [Shortcodes](../guides/posts.md#shortcodes). |
| `shortcode_parser` | `RegularParser::class` | The parser that finds shortcodes: a class name or a parser instance. `WordpressParser` follows WordPress's grammar more closely. |
| `auth.hash_format` | `'auto'` | The format of new password hashes: `'auto'`, `'wp-bcrypt'` or `'phpass'`. See [Passwords](../guides/users-and-auth.md#passwords). |
| `auth.wordpress_version` | `null` | The WordPress version that shares your users table, as a string such as `'6.8'`, never a number. Lets `auto` pick the format that version writes. |
| `auth.rehash_on_login` | `false` | Upgrades a user's old hash to the site's format after a successful login. Laravel's own `hashing.rehash_on_login` is not needed. |
| `auth.application_passwords.update_last_used` | `false` | Records `last_used` and `last_ip`, at most once a day, when the `pressbridge-app-password` guard accepts an application password. It writes to the WordPress usermeta table. |
| `auth.application_passwords.require_https` | `true` | Refuses application passwords sent over plain HTTP, except in the `local` environment. See [API access with application passwords](../guides/users-and-auth.md#api-access-with-application-passwords). |
| `capabilities.allow` | `[]` | Capabilities that WordPress grants only when its own configuration allows them, such as `'unfiltered_html'`. Listed ones follow the stored grants. See [Roles and capabilities](../guides/users-and-auth.md#roles-and-capabilities). |
| `acf.enabled` | `true` | Turns the ACF reader on. When `false`, reading `$model->acf` throws `AcfDisabled`. Without Laravel: `Acf::enable(false)`. |
| `acf.json_paths` | `[]` | Folders of ACF local JSON. Definitions are read from the database first, then from these folders. Without Laravel: `Acf::useJsonPaths()`. See [Where field definitions come from](../guides/acf.md#where-field-definitions-come-from). |
| `woocommerce.order_storage` | `'auto'` | Where orders are read from: `'auto'`, `'hpos'` or `'posts'`. `auto` follows the store's `woocommerce_custom_orders_table_enabled` option. Without Laravel: `OrderStorage::useStorage()`. |
| `woocommerce.lookup_table` | `true` | Product filters read WooCommerce's `wc_product_meta_lookup` table when the site has it. `false` reads the product meta, which applies sale dates at query time. See [Fast product filters](../guides/woocommerce.md#fast-product-filters). |
| `blocks.renderers` | `[]` | Block renderers by block name or namespace, for example `'acf/*' => App\Blocks\AcfBlocks::class`. Use class names: closures break `config:cache`. Without Laravel: `Blocks::registerRenderer()`. See [Renderers](../guides/content.md#renderers). |
| `content.pipeline` | `['blocks', 'shortcodes', 'autop']` | The steps that build `$post->rendered_content`, in order. Without Laravel: `Pipeline::useSteps()`. See [The content pipeline](../guides/content.md#the-content-pipeline). |
| `media.base_url` | `null` | A CDN or uploads base URL: a string for every connection, or `['connection' => 'url']`. When set, the site options are not read. Without Laravel: `Attachment::useUploadBaseUrl()`. See [Upload base URL (CDN)](../guides/media.md#upload-base-url-cdn). |
| `compat.corcel_aliases` | `false` | Lets existing `Corcel\...` class names and the `corcel` auth driver keep working. Without Laravel: `CorcelAliases::register()`. |

## The published file

```php
<?php

use Thunder\Shortcode\Parser\RegularParser;

return [
    'connection' => 'wordpress',
    'post_types' => [],
    'shortcodes' => [],
    'shortcode_parser' => RegularParser::class,

    'auth' => [
        'hash_format' => 'auto',
        'wordpress_version' => null,
        'rehash_on_login' => false,
        'application_passwords' => [
            'update_last_used' => false,
            'require_https' => true,
        ],
    ],

    'capabilities' => [
        'allow' => [],
    ],

    'acf' => [
        'enabled' => true,
        'json_paths' => [],
    ],

    'woocommerce' => [
        'order_storage' => 'auto',
        'lookup_table' => true,
    ],

    'blocks' => [
        'renderers' => [],
    ],

    'content' => [
        'pipeline' => ['blocks', 'shortcodes', 'autop'],
    ],

    'media' => [
        'base_url' => null,
    ],

    'compat' => [
        'corcel_aliases' => false,
    ],
];
```

The published file also carries a comment above each key.
