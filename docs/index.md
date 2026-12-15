---
title: PressBridge documentation
description: PressBridge gives Laravel and plain PHP apps Eloquent models for a WordPress database, and logs WordPress users in to Laravel.
---

# PressBridge documentation

PressBridge gives your Laravel or plain PHP app Eloquent models for a WordPress database. It keeps Corcel's class and method names. The main reasons to use it:

1. **Laravel 13.** PressBridge supports Laravel 9 to 13 on PHP 8.0 to 8.5. See [Compatibility](reference/compatibility.md).
2. **WordPress 6.8+ logins.** Your WordPress users log in to Laravel with every password format WordPress has used, including the `$wp$2y$` bcrypt hashes WordPress 6.8 and later write. See [Users and authentication](guides/users-and-auth.md).
3. **WooCommerce HPOS orders.** Orders, items, coupons and customers read the same way on HPOS stores and on stores that keep orders as posts. See [WooCommerce](guides/woocommerce.md).
4. **ACF Pro fields.** Repeater, flexible content, clone and gallery fields, options pages and ACF blocks return typed values, tested against ACF Pro 6.8.13. See [ACF Pro fields](guides/acf-pro.md).

You also read and write posts, pages, meta, taxonomies, users, comments, menus, options and ACF fields.

PressBridge reads and writes the database only. It never loads WordPress, so WordPress does not need to run on the same server.

## Who it is for

- Laravel developers who use WordPress as the content or shop backend of an app.
- Teams moving a site from WordPress to Laravel.
- Corcel users who need Laravel 13, WordPress 6.8+ password logins or HPOS orders. PressBridge keeps Corcel's class, method and config names, so [moving from Corcel](moving-from-corcel.md) is mostly a find-and-replace.

## Requirements

- PHP 8.0 or later.
- Laravel 9 to 13, or no framework at all.
- A WordPress database. WordPress 4.4 to 7.1 is tested, on MySQL 5.7 and 8.4 and MariaDB 10.11 and 11.
- Optional: `ext-sodium` or `paragonie/sodium_compat`, to check the application passwords WordPress 6.8+ writes.

See [Compatibility](reference/compatibility.md) for the tested versions of Laravel, PHP, WooCommerce and ACF.

## A short example

```php
use Stallyons\PressBridge\Model\Post;

$posts = Post::published()->type('post')->newest()->paginate(10);

foreach ($posts as $post) {
    echo $post->title;
    echo $post->thumbnail?->size('medium')?->url;
    echo $post->meta->subtitle;
}
```

## Getting started

- [Installation](getting-started/installation.md): install the package and connect it to your WordPress database.
- [Quick start](getting-started/quickstart.md): list your WordPress posts from a Laravel route in about five minutes.

## Guides

- [Posts](guides/posts.md): reading posts, scopes, post types, creating and updating posts, shortcodes.
- [Meta](guides/meta.md): reading and writing meta, meta casts and aliases, eager loading, meta queries.
- [Media](guides/media.md): featured images, attachments, image sizes, upload base URL (CDN).
- [Taxonomies](guides/taxonomies.md): categories, tags, custom taxonomies, category trees, post filters, writing terms.
- [Comments](guides/comments.md): reading comments and writing them with `Comment::compose()`.
- [Users and authentication](guides/users-and-auth.md): users, roles and capabilities, passwords, Laravel logins, application passwords.
- [WooCommerce](guides/woocommerce.md): products, orders on HPOS or classic storage, items, coupons, customers.
- [ACF fields](guides/acf.md): typed ACF values on posts, terms, users and comments, field types, `whereAcf()`, local JSON and PHP field groups, custom types.
- [ACF Pro fields](guides/acf-pro.md): repeater, flexible content, clone and gallery fields, options pages, ACF block values, the `whereAcf()` row wildcard, and how results differ from `get_field()`.
- [Options and menus](guides/options-and-menus.md): site options and navigation menus.
- [Connections](guides/connections.md): several WordPress databases, and PressBridge without Laravel.
- [Content and blocks](guides/content.md): `$post->rendered_content`, the content pipeline, parsing and rendering blocks (ACF and reusable blocks included), paragraphs for classic content.
- [Doctor](guides/doctor.md): the `pressbridge:doctor` setup check.
- [Moving from Corcel](moving-from-corcel.md): the find-and-replace, the Corcel aliases and every deliberate difference.

## Reference

- [Configuration](reference/configuration.md): every key in `config/pressbridge.php`, with its default.
- [Classes](reference/classes.md): the public models, builders, helpers and exceptions, by namespace.
- [Artisan commands](reference/commands.md): `pressbridge:doctor` and `pressbridge:from-corcel`, their options and exit codes.
- [Compatibility](reference/compatibility.md): tested Laravel, PHP, WordPress, WooCommerce, ACF and database versions.

## Background

- [How PressBridge works](concepts/how-it-works.md): database-only access, what that rules out, and how writes match WordPress.
- [Upgrading](upgrading.md): moving between PressBridge major versions.
- [Troubleshooting](troubleshooting.md): common errors and how to fix them.
- [Architecture decisions](https://github.com/stallyons/pressbridge/tree/main/docs/adr): the records behind the license, the release lines, the clean-room rule, the naming and the testing approach.
