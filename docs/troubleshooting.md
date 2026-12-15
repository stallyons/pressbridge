---
title: Troubleshooting
description: Causes and fixes for the errors and surprises PressBridge users meet most often.
---

# Troubleshooting

Start with the doctor. It checks the connection, the table prefix, the core tables, multisite, ACF, WooCommerce and the password hash formats, and never prints secrets:

```bash
php artisan pressbridge:doctor
```

Without Laravel, see [Doctor](guides/doctor.md) to run the same checks in PHP.

## Connection and setup

### `ConnectionNotConfigured: PressBridge connection [wordpress] is not defined`

Models use the connection named in `pressbridge.connection`, which is `wordpress` by default, and your app has no such connection. Add it to `config/database.php` (see [Installation](getting-started/installation.md#add-the-wordpress-connection)), or set `connection` in `config/pressbridge.php` to a connection you have. `null` uses your app's default connection.

### Saving a post fails on a `0000-00-00 00:00:00` date

WordPress stores `0000-00-00 00:00:00` in date columns that have no date, and MySQL's strict mode rejects that value. Set `'strict' => false` on the `wordpress` connection. `Database::connect()` already does this.

### Composer refuses to install on Laravel 9 or 10

Recent Composer versions may refuse Laravel 9 and 10 because of published security advisories. PressBridge still supports them, but upgrading Laravel is the safer path. See [Compatibility](reference/compatibility.md).

## Moving from Corcel

### `compat.corcel_aliases` has no effect

The aliases are off while `jgrossi/corcel` is still in `vendor/`: nothing is aliased, the `corcel` auth driver is not added, and every console boot logs a warning. Remove Corcel with `composer remove jgrossi/corcel`.

### "Class not found" for `CorcelServiceProvider` after removing Corcel

Delete the `Corcel\Laravel\CorcelServiceProvider` line from `config/app.php` or `bootstrap/providers.php`. The aliases can't cover it, and PressBridge's own provider is discovered automatically. See [Moving from Corcel](moving-from-corcel.md#moving-from-corcel-without-code-changes).

## Passwords and logins

### Users can't log in to WordPress after PressBridge set their password

A `$wp$2y$` hash locks users out of WordPress before 6.8. With `hash_format` set to `auto`, PressBridge writes it only when the site is known to run 6.8 or later, for example because the users table already holds a `$wp$` hash. A site downgraded below 6.8, or restored from an older backup, can still hold such rows. Set `pressbridge.auth.wordpress_version` to the site's version, or `hash_format` to `phpass`. See [Passwords](guides/users-and-auth.md#passwords).

### Application passwords are always refused

Check each of these:

- The request uses HTTPS. Plain HTTP is refused outside the `local` environment. Behind a proxy that ends TLS, configure Laravel's `TrustProxies` so the request reports HTTPS.
- The client sends an application password, not the user's account password.
- On WordPress 6.8+, `ext-sodium` or `paragonie/sodium_compat` is installed. Without either, the `$generic$` hashes those sites write are refused.

See [API access with application passwords](guides/users-and-auth.md#api-access-with-application-passwords).

### An API request fails with "Route [login] not defined"

Laravel redirects guests to the `login` route unless the client asks for JSON. Send `Accept: application/json`, or set up `bootstrap/app.php` so API routes always answer with a 401. See [401 responses for every client](guides/users-and-auth.md#api-access-with-application-passwords).

## Queries and performance

### `LazyLoadingViolationException` when reading meta or ACF fields

With `Model::preventLazyLoading()` on, Laravel throws when a post from a multi-row result loads its meta on first read. Eager-load it with `Post::with('meta')` or `withMeta()`. For ACF fields, a partial `withMeta()` must name both the field and its reference key: `withMeta(['subtitle', '_subtitle'])`. See [Loading fields for many posts](guides/acf.md#loading-fields-for-many-posts).

### `hasMeta()` compares numbers as text

Meta values are text, so without a cast `'7' >= '50'` is true. Pass a cast: `Post::hasMeta('price', 50, '>=', 'NUMERIC')`. See [Meta](guides/meta.md#meta).

## WooCommerce

### Product filters miss products, or show an ended sale

The filters read WooCommerce's product lookup table, which WooCommerce writes when it saves a product. Products written by other code have no lookup row until WooCommerce saves them, and a scheduled sale shows as it was at the last save. Set `pressbridge.woocommerce.lookup_table` to `false`, or call `withoutLookupTable()` on the query. See [Fast product filters](guides/woocommerce.md#fast-product-filters).

### No orders are found

On an HPOS store without compatibility sync, the posts table holds only placeholders, so `order_storage` set to `posts` finds no orders. Leave it at `auto`, or set `hpos`. If the store switched storage recently, the old answer is remembered for up to five minutes: call `OrderStorage::forget(new Order)` to clear it. See [WooCommerce orders](guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code).

## Content

### A block renders nothing

Dynamic blocks, such as latest posts or navigation, have no saved HTML: WordPress builds them on each page view. They render empty until you register a renderer. In Laravel, each one is logged at debug level as `PressBridge: no renderer for block <name>`. See [Dynamic core blocks](guides/content.md#dynamic-core-blocks).

### A shortcode is printed as written

PressBridge processes only the shortcodes you register a handler for, including WordPress's own `[gallery]` and `[caption]`. See [Shortcodes](guides/posts.md#shortcodes).

### A menu item's `url` is `null`

`url` is set for custom links only. Permalinks of posts and terms depend on WordPress's rewrite rules, which PressBridge does not run. Build those URLs from `$item->instance()`. See [Menus](guides/options-and-menus.md#menus).

## Still stuck?

[Open an issue](https://github.com/stallyons/pressbridge/issues/new/choose) and paste the output of `php artisan pressbridge:doctor`. Report security problems privately: see the [security policy](https://github.com/stallyons/pressbridge/security/policy).
