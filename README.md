<h1 align="center">PressBridge</h1>

<p align="center"><strong>Use WordPress as the backend of your Laravel or PHP app.</strong></p>

<p align="center">Eloquent models for WordPress databases, in Laravel 9 to 13 and plain PHP.<br>
Keeps Corcel's class and method names.</p>

<p align="center">
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/v/stallyons/pressbridge.svg?style=flat-square&label=packagist" alt="Latest Version on Packagist"></a>
<a href="https://github.com/stallyons/pressbridge/actions/workflows/tests.yml"><img src="https://img.shields.io/github/actions/workflow/status/stallyons/pressbridge/tests.yml?branch=develop&label=tests&style=flat-square" alt="Tests"></a>
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/dependency-v/stallyons/pressbridge/php?style=flat-square" alt="PHP Version"></a>
<img src="https://img.shields.io/badge/Laravel-9%20%E2%86%92%2013-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 9 to 13">
<a href="LICENSE"><img src="https://img.shields.io/github/license/stallyons/pressbridge?style=flat-square" alt="License: MIT"></a>
</p>

---

PressBridge supports **Laravel 13**, **WordPress 6.8+ password logins** and **WooCommerce HPOS orders**, along with posts, pages, meta, taxonomies, comments, menus and ACF fields, free and Pro.

**Documentation:** https://docs.stallyons.com/projects/pressbridge/

> **Status:** 2.1.0 is stable, released 16 December 2026, and adds ACF Pro support. New project: try it on a copy of your database first. [Tell us how it went](https://github.com/stallyons/pressbridge/issues/new/choose).

## PressBridge and Corcel

[Corcel](https://github.com/corcel/corcel) made it easy to read WordPress data from Laravel, and PressBridge follows its API. Corcel's last release was in March 2025. This is how the two compare today:

| | Corcel 9 | PressBridge 2 |
|---|---|---|
| Laravel 13 | No release yet ([#660](https://github.com/corcel/corcel/issues/660)) | ✅ |
| WordPress 6.8+ password logins (`$wp$2y$`) | ❌ ([#655](https://github.com/corcel/corcel/issues/655)) | ✅ |
| WooCommerce orders on HPOS stores | ❌ in `corcel/woocommerce` ([#42](https://github.com/corcel/woocommerce/issues/42)) | ✅ read-only |
| ACF fields, free and Pro (repeater, flexible content, clone, gallery, options pages) | Through add-ons such as [tbruckmaier/corcel-acf](https://github.com/tbruckmaier/corcel-acf) | ✅ ACF free and Pro built in, [typed values](docs/guides/acf.md); [ACF Pro 6.8.13 tested](docs/guides/acf-pro.md) |
| Block content as HTML | ❌ ([#398](https://github.com/corcel/corcel/issues/398)) | ✅ static and reusable blocks; [dynamic and ACF blocks](docs/guides/content.md) through renderers you write |
| Application-password API auth | ❌ | ✅ |
| Roles and capabilities | Raw meta only | ✅ `hasRole()`, `hasCapability()` |
| `deleteMeta`, `orderByMeta`, meta casts | ❌ | ✅ |
| Laravel 5.1 to 8 | ✅ older releases | ❌ |
| Track record | 2 million installs | New: first release December 2026 |

**Stay on Corcel for now if** you run Laravel 8 or older, or write WooCommerce orders through the models.

> On Laravel 13, `composer require jgrossi/corcel` installs v1.4.1 from January 2017, which stops with a "Declaration of Corcel\Model::belongsToMany() must be compatible" error. Composer is picking the newest Corcel release that sets no upper Laravel limit. It is not a mistake in your app.

## Coming from Corcel?

![Moving a small Laravel app from Corcel to PressBridge: the dry run lists three references, the rewrite changes two, and the post list still loads on Laravel 13](docs/images/pressbridge-demo.gif)

```bash
composer require stallyons/pressbridge
php artisan pressbridge:from-corcel --dry-run   # lists every reference in your app, changes nothing
php artisan pressbridge:from-corcel             # rewrites the safe ones, after you confirm
```

The command also lists what you need to change by hand. Then read the [behaviour changes](docs/moving-from-corcel.md#4-what-is-different-on-purpose) before you deploy: `published()`, JSON output and the `Order` model differ, and "remember me" users log in once more.

To keep your `Corcel\` imports for now, turn on the Corcel aliases instead; see [Moving from Corcel without code changes](docs/moving-from-corcel.md#moving-from-corcel-without-code-changes). [Moving from Corcel](docs/moving-from-corcel.md) covers every step, the `corcel` auth driver, and every deliberate difference.

## How it works

Eloquent models over the WordPress database. PressBridge never loads WordPress's PHP code.

<img src="docs/images/how-pressbridge-works.png" width="720" alt="How PressBridge for Laravel works: your Laravel app uses PressBridge models for posts, users, logins, ACF and WooCommerce, which read the WordPress database tables; orders on HPOS or posts are read by the same code">

See [How PressBridge works](docs/concepts/how-it-works.md) for what reading the database rules out.

## Install and quick start

PressBridge needs PHP 8.0 or later and Laravel 9 to 13, or no framework. The service provider is discovered automatically.

```bash
composer require stallyons/pressbridge
```

Add a `wordpress` connection to `config/database.php`, with your WordPress table prefix and `'strict' => false` ([Installation](docs/getting-started/installation.md#add-the-wordpress-connection) has the full block). Then use the models as any Eloquent model:

```php
use Stallyons\PressBridge\Model\Post;

$posts = Post::published()->type('post')->newest()->paginate(10);

foreach ($posts as $post) {
    echo $post->title;
    echo $post->thumbnail?->size('medium')?->url;
    echo $post->meta->subtitle;
}
```

Run `php artisan pressbridge:doctor` to check the setup ([Doctor](docs/guides/doctor.md)). Without Laravel, call `Database::connect([...])` once at startup ([Connections](docs/guides/connections.md#without-laravel)). The [Quick start](docs/getting-started/quickstart.md) takes a new Laravel app to a page of your posts in about five minutes.

**What else it covers:** posts and post types, blocks rendered to HTML, meta, media, taxonomies, comments, users and logins, WooCommerce, ACF fields ([free](docs/guides/acf.md) and [Pro](docs/guides/acf-pro.md)), options and menus, and several connections. Each area has its own page in the [guide](docs/index.md).

## Tested against real WordPress

The tests run on databases that WordPress, WooCommerce and ACF created themselves in Docker, not on hand-written SQL.

| What | Versions |
|---|---|
| WordPress | 4.4, 4.9, 5.0, 5.6, 5.9, 6.4, 6.8, 6.9, 7.0, 7.1 |
| WooCommerce orders as posts | WooCommerce 3.9 and 11.3 |
| WooCommerce orders on HPOS | WooCommerce 11.3, with order sync off and on |
| ACF | 6.8 (free); ACF Pro 6.8.13 tested (repeater, flexible content, clone, gallery, options pages) |
| Databases | MySQL 5.7 and 8.4, MariaDB 10.11 and 11 |
| PHP and Laravel | 19 combinations of PHP 8.0 to 8.5, Laravel 9 to 13 and database, on every push to `develop` |

See [how it is tested](docs/reference/compatibility.md#how-it-is-tested), the [version matrix](tests/docker/matrix.json), the [fixtures](tests/fixtures/wp) and the [latest runs](https://github.com/stallyons/pressbridge/actions/workflows/tests.yml).

## Compatibility

| PressBridge | Laravel | PHP | Status |
|---|---|---|---|
| 2.x | 9, 10, 11, 12, 13 | 8.0 – 8.5 | Active |

| Laravel | PHP tested |
|---|---|
| 9 | 8.0, 8.1, 8.2 |
| 10 | 8.1, 8.2, 8.3 |
| 11 | 8.2, 8.3, 8.4 |
| 12 | 8.2, 8.3, 8.4, 8.5 |
| 13 | 8.3, 8.4, 8.5 |

Laravel 9, 10 and 11 no longer get upstream security fixes, and recent Composer versions may refuse to install them because of published security advisories. PressBridge still supports them, but upgrading Laravel is the safer path.

## Roadmap

| Version | Scope |
|---|---|
| 2.0 (released) | Core models, WordPress password formats, application passwords, WooCommerce including HPOS, ACF (free), roles, menus, block rendering and `pressbridge:from-corcel` |
| 2.1 (released) | ACF Pro field types, options pages, typed ACF block values, `whereAcf()` row wildcard |
| Later | Multisite, WooCommerce product writes |

## Getting help

- **How do I…?** The [guide](docs/index.md) covers each area in depth.
- **Something broken or missing?** [Open an issue](https://github.com/stallyons/pressbridge/issues/new/choose) (bug report, feature request or feedback). Paste the output of `php artisan pressbridge:doctor`.
- **Security problem?** Report it privately; see [Security](#security).

## Contributing

Contributions are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md) for the Docker test setup, and our [Code of Conduct](CODE_OF_CONDUCT.md). Run the tests with `composer test`; the database tests need MySQL or MariaDB and are skipped without one.

## Security

Please report vulnerabilities privately; see [SECURITY.md](SECURITY.md). Don't open public issues for security problems. The password and login code is in `src/Hashing` and `src/Laravel/Auth`, and reviews of it are very welcome.

## Maintenance

Maintained by Faizan Afzal ([@thefaizan](https://github.com/thefaizan)) at [STALLYONS TECHNOLOGIES](https://www.stallyons.com/?utm_source=github&utm_medium=readme&utm_campaign=pressbridge&utm_content=maintained-by). Issues get a first reply within 7 days, and pull requests a review within 14 days.

## Credits

- Inspired by, and keeps the class and method names of, [Corcel](https://github.com/corcel/corcel) by Junior Grossi and contributors (MIT); see [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)
- [All contributors](https://github.com/stallyons/pressbridge/graphs/contributors)

## License

The MIT License (MIT). See [LICENSE](LICENSE).

PressBridge is an independent project. It is not affiliated with or endorsed by Corcel, Laravel, the WordPress Foundation, Automattic, WooCommerce or WP Engine (ACF). WordPress® and WooCommerce® are trademarks of their respective owners.

## Need help with Laravel and WordPress?

STALLYONS TECHNOLOGIES builds Laravel and WordPress applications: headless WordPress and WooCommerce, integrations between the two, and moves from WordPress to Laravel. If you need this built, or want priority help with PressBridge, [get in touch](https://stallyons.com/contact/?utm_source=github&utm_medium=readme&utm_campaign=pressbridge&utm_content=get-in-touch) or email [hello@stallyons.com](mailto:hello@stallyons.com).
