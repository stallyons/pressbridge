---
title: How PressBridge works
description: PressBridge reads and writes the WordPress database without running WordPress; this page explains what that means for your app.
---

# How PressBridge works

PressBridge talks to the WordPress database and nothing else. It never loads WordPress's PHP code, never runs its hooks or filters, and does not need WordPress on the same server. Each model maps a WordPress table, and the data comes back the way WordPress stored it.

![How PressBridge for Laravel works: your Laravel app uses PressBridge models for posts, users, logins, ACF and WooCommerce, which read the WordPress database tables; orders on HPOS or posts are read by the same code](../images/how-pressbridge-works.png)

## What reading the database rules out

Some WordPress behaviour exists only while WordPress runs. PressBridge cannot see it:

- **Hooks and filters.** Plugins that change content, excerpts or capabilities at run time have no effect. For content, write a [block renderer or a pipeline step](../guides/content.md#what-pressbridge-does-not-do) for what you need.
- **Dynamic blocks.** Blocks that WordPress builds on each page view render empty until you register a renderer. See [Dynamic core blocks](../guides/content.md#dynamic-core-blocks).
- **Shortcodes from plugins.** Only shortcodes you register a handler for are processed. See [Shortcodes](../guides/posts.md#shortcodes).
- **Permalinks.** Pretty URLs come from WordPress's rewrite rules. Menu items and ACF page links give no pretty permalink; build the URLs yourself.
- **Meta capabilities and super admins.** Only primitive capabilities stored in the database are answered. See the limits under [Roles and capabilities](../guides/users-and-auth.md#roles-and-capabilities).
- **Display formatting.** ACF return formats, smart quotes and oEmbed are not applied. Values come back typed, not formatted.

## How writes match WordPress

When PressBridge writes, it writes the rows WordPress would write, so wp-admin shows them correctly:

- `Post::compose()` fills every column WordPress fills, makes the slug unique, writes the GUID, and keeps term counts right.
- `Comment::compose()` keeps the post's `comment_count` right.
- `attachTerms()`, `detachTerms()` and `syncTerms()` recount only the terms whose links changed.
- Each of these runs in one transaction on the model's connection and table prefix. If any part fails, nothing is written.

Some data is read-only in PressBridge: WooCommerce orders and products, and ACF values. Writing an order directly skips WooCommerce's sync and lookup tables, so change orders through WooCommerce. See [WooCommerce](../guides/woocommerce.md) and [ACF fields](../guides/acf.md#limits).

## Stored data is never trusted as code

WordPress serializes arrays and objects in meta and options. PressBridge unserializes them, but never builds an object from stored data: a serialized object reads back as `__PHP_Incomplete_Class`. Store arrays, not objects.

## Corcel compatibility

PressBridge keeps Corcel's public class names, method names, scopes and config keys. Switching is mostly a find-and-replace of `Corcel\` with `Stallyons\PressBridge\`. Every place PressBridge behaves differently on purpose is listed in [What is different](../moving-from-corcel.md#4-what-is-different-on-purpose).

## Clean-room implementation

WordPress, WooCommerce and ACF are licensed under the GPL. PressBridge is MIT and includes none of their source code. Compatibility comes from public documentation and from the data real WordPress installs write. The test suite runs against database fixtures from WordPress 4.4 to 7.1, and round-trip tests check that WordPress itself reads back what PressBridge writes. See the [clean-room decision record](https://github.com/stallyons/pressbridge/blob/main/docs/adr/0003-clean-room.md).

## Release lines

PressBridge has two release lines from one repository. 2.x supports Laravel 9 to 13 on PHP 8.0 to 8.5. A 1.x line for Laravel 5.1 to 8 is planned. Composer picks the right line from your Laravel version. See [Compatibility](../reference/compatibility.md) and the [release lines decision record](https://github.com/stallyons/pressbridge/blob/main/docs/adr/0002-release-lines.md).
