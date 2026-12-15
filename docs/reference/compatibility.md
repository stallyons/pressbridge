---
title: Compatibility
description: The Laravel, PHP, WordPress, WooCommerce, ACF and database versions each PressBridge release line supports and is tested on.
---

# Compatibility

## Release lines

| PressBridge | Laravel | PHP | Status |
|---|---|---|---|
| 2.x | 9, 10, 11, 12, 13 | 8.0 to 8.5 | Active |
| 1.x | 5.1 to 8 | 5.5.9 to 8.1 | Planned, after 2.0.0. Bug and security fixes only. These Laravel versions no longer get upstream security updates. |

On Laravel 9 to 13, `composer require stallyons/pressbridge` picks the 2.x line for you. Until 1.x is released, Composer finds no PressBridge version for Laravel 5.1 to 8.

## Laravel and PHP

| Laravel | PHP tested |
|---|---|
| 9 | 8.0, 8.1, 8.2 |
| 10 | 8.1, 8.2, 8.3 |
| 11 | 8.2, 8.3, 8.4 |
| 12 | 8.2, 8.3, 8.4, 8.5 |
| 13 | 8.3, 8.4, 8.5 |

Laravel 9 and 10 no longer get upstream security fixes either. Recent Composer versions may refuse to install them because of published security advisories. PressBridge still supports them, but upgrading Laravel is the safer path.

## WordPress and plugins

| Platform | Versions tested |
|---|---|
| WordPress | 4.4 to 7.1 |
| WooCommerce | 3.9 and 11.3 with orders as posts; 11.3 with HPOS (the default for new stores since 8.2) |
| ACF | 6.8 (free); ACF Pro 6.8.13 tested (repeater, flexible content, clone, gallery, options pages, ACF blocks) |
| Databases | MySQL 5.7 / 8.4, MariaDB 10.11 / 11 |

## How it is tested

The tests run on databases that WordPress, WooCommerce and ACF created themselves in Docker, not on hand-written SQL. Every push to `develop` runs 19 combinations of PHP 8.0 to 8.5, Laravel 9 to 13 and database against the WordPress versions 4.4, 4.9, 5.0, 5.6, 5.9, 6.4, 6.8, 6.9, 7.0 and 7.1.

- **Orders:** WooCommerce's own PHP API created the test shop's orders. The tests compare totals, taxes, items, coupons and customers with what WooCommerce recorded, on both storages (orders as posts, and HPOS with order sync off and on).
- **Passwords:** the test hashes come from each WordPress version, along with that version's own answer on whether it accepts them.
- **Writes:** on 4.4, 5.9, 6.8 and 7.1, WordPress itself reads back the posts, meta, terms, comments and passwords that PressBridge wrote.

See the [version matrix](https://github.com/stallyons/pressbridge/blob/develop/tests/docker/matrix.json), the [fixtures](https://github.com/stallyons/pressbridge/tree/develop/tests/fixtures/wp) and the [latest runs](https://github.com/stallyons/pressbridge/actions/workflows/tests.yml).

## Optional extensions and packages

| Extension or package | Needed for |
|---|---|
| `ext-sodium`, or the `paragonie/sodium_compat` package | Checking the `$generic$` application password hashes that WordPress 6.8+ writes. Without either, those passwords are refused. |
| `illuminate/console` | The `pressbridge:doctor` and `pressbridge:from-corcel` Artisan commands. Laravel includes it. |
