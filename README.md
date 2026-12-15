<h1 align="center">PressBridge</h1>

<p align="center"><strong>Use WordPress as the backend of your Laravel or PHP app.</strong></p>

<p align="center">Eloquent models for WordPress databases, in Laravel 9 to 13 and plain PHP. The maintained, Corcel-compatible successor.<br>
Posts, pages, meta, taxonomies, users, comments, menus and WooCommerce (including HPOS orders). Your WordPress users can log in to Laravel with every password format WordPress has ever used, including WordPress 6.8+ bcrypt.</p>

<p align="center">
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/v/stallyons/pressbridge.svg?style=flat-square&label=packagist" alt="Latest Version on Packagist"></a>
<a href="https://github.com/stallyons/pressbridge/actions/workflows/tests.yml"><img src="https://img.shields.io/github/actions/workflow/status/stallyons/pressbridge/tests.yml?branch=develop&label=tests&style=flat-square" alt="Tests"></a>
<a href="https://github.com/stallyons/pressbridge/actions/workflows/static-analysis.yml"><img src="https://img.shields.io/github/actions/workflow/status/stallyons/pressbridge/static-analysis.yml?branch=develop&label=phpstan&style=flat-square" alt="PHPStan"></a>
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/dt/stallyons/pressbridge.svg?style=flat-square" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/dependency-v/stallyons/pressbridge/php?style=flat-square" alt="PHP Version"></a>
<img src="https://img.shields.io/badge/Laravel-9%20%E2%86%92%2013-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 9 to 13">
<img src="https://img.shields.io/badge/WordPress-4.4%20%E2%86%92%207.1-21759B?style=flat-square&logo=wordpress&logoColor=white" alt="WordPress 4.4 to 7.1">
<img src="https://img.shields.io/badge/WooCommerce-HPOS%20ready-96588A?style=flat-square&logo=woocommerce&logoColor=white" alt="WooCommerce HPOS ready">
<a href="LICENSE"><img src="https://img.shields.io/github/license/stallyons/pressbridge?style=flat-square" alt="License: MIT"></a>
<a href="CONTRIBUTING.md"><img src="https://img.shields.io/badge/PRs-welcome-brightgreen?style=flat-square" alt="PRs welcome"></a>
</p>

---

Documentation: https://docs.stallyons.com/projects/pressbridge/

> **Status:** stable. 2.0.0 supports Laravel 9–13 on PHP 8.0–8.5; see the [changelog](CHANGELOG.md). Using it? [Tell us how it went](https://github.com/stallyons/pressbridge/issues/new/choose).

## Why PressBridge?

[Corcel](https://github.com/corcel/corcel) made it easy to read WordPress data from Laravel, but it has not had a release since March 2025. PressBridge picks up where it left off:

| | Corcel | PressBridge |
|---|---|---|
| Laravel 13 | ❌ | ✅ |
| WordPress 6.8+ password logins (`$wp$2y$`) | ❌ ([#655](https://github.com/corcel/corcel/issues/655)) | ✅ |
| WooCommerce HPOS orders | ❌ | ✅ |
| ACF fields | separate package, last released 2020 | ACF (free) built in, [typed values](#acf) |
| Application-password API auth | ❌ | ✅ |
| Rendering block content (`$post->rendered_content`) | ❌ ([#398](https://github.com/corcel/corcel/issues/398), [#530](https://github.com/corcel/corcel/issues/530)) | ✅ [blocks, ACF blocks, reusable blocks](docs/guides/content.md) |
| `deleteMeta`, `orderByMeta`, meta casts | ❌ | ✅ |
| Roles and capabilities | ❌ | ✅ |
| Same class and method names as Corcel | | ✅ [switch in minutes](docs/moving-from-corcel.md) |

## Installation

PressBridge 2.x needs PHP 8.0 or later and Laravel 9 to 13 (or no framework at all).

```bash
composer require stallyons/pressbridge
```

**Laravel:** the service provider is discovered automatically. Publishing the config is optional; every key you leave out keeps its default:

```bash
php artisan vendor:publish --tag=pressbridge-config
```

**Plain PHP:** the same `composer require`, then connect once at startup and use the models (see [Connections](docs/guides/connections.md#without-laravel)):

```php
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;

Database::connect(['host' => '127.0.0.1', 'database' => 'wordpress', 'username' => 'root', 'password' => '', 'prefix' => 'wp_']);

echo Post::published()->count();
```

## Quick start

These steps take a new Laravel app to a page that lists your WordPress posts. They need nothing but the app and your WordPress database.

**1. Install the package** in your Laravel app. There is no config to publish for this:

```bash
composer require stallyons/pressbridge
```

**2. Point PressBridge at your WordPress database** in `.env`:

```dotenv
WP_DB_HOST=127.0.0.1
WP_DB_PORT=3306
WP_DB_DATABASE=wordpress
WP_DB_USERNAME=root
WP_DB_PASSWORD=
WP_DB_PREFIX=wp_
```

**3. Add a `wordpress` connection** to the `connections` array in `config/database.php`. PressBridge models use the connection named `wordpress` unless you set another one in `pressbridge.connection`.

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

Keep `'strict' => false` on this connection. WordPress stores `0000-00-00 00:00:00` in date columns that have no date (a draft's `post_date_gmt`, for example), and MySQL's strict mode rejects that value, so saving such a post would fail. WordPress itself turns those SQL modes off for its own connections. `Database::connect()` ([without Laravel](docs/guides/connections.md#without-laravel)) does this for you.

**4. Read your posts.** Add these lines to the end of `routes/web.php` (a new app's file already imports `Route`, so don't import it again):

```php
use Stallyons\PressBridge\Model\Post;

Route::get('/posts', fn () => Post::published()->type('post')->newest()->take(10)->pluck('post_title'));
```

Start the app, then open `http://127.0.0.1:8000/posts` in a browser, or request it from a second terminal:

```bash
php artisan serve

# in a second terminal
curl http://127.0.0.1:8000/posts
```

You get the titles of your 10 newest published posts as JSON, for example `["Hello world!"]`.

**5. Check the setup** with `php artisan pressbridge:doctor` (see [Doctor](#doctor)).

From there, the models work as any Eloquent model does:

```php
$posts = Post::published()->type('post')->newest()->paginate(10);

foreach ($posts as $post) {
    echo $post->title;
    echo $post->thumbnail?->size('medium')?->url;
    echo $post->meta->subtitle;
}
```

## Feature tour

Each area has its own page in the [guide](docs/index.md).

**[Posts](docs/guides/posts.md):** Corcel's scopes, post types as their own classes, `Post::compose()` to write a post the way WordPress would, and shortcode handlers.

```php
Post::compose()->title('Hello')->content('<p>Body</p>')->terms('category', ['News'], create: true)->status('publish')->save();
```

**[Content and blocks](docs/guides/content.md):** `$post->rendered_content` gives HTML ready to display: blocks rendered, shortcodes processed and paragraphs added to classic posts, in a pipeline you can reorder. Dynamic and ACF blocks render through renderers you register.

```php
use Stallyons\PressBridge\Blocks\Blocks;

echo $post->rendered_content;

Blocks::registerRenderer('acf/*', App\Blocks\AcfBlocks::class);   // reads $block->attrs['data']
```

**[Meta](docs/guides/meta.md):** read meta as properties, write it the way WordPress stores it, cast it, alias it, eager-load it and query it with operators and casts.

```php
$post->saveMeta('subtitle', 'New');
Post::hasMeta('price', 50, '>=', 'NUMERIC')->orderByMeta('price', 'asc', 'NUMERIC')->get();
```

**[Media](docs/guides/media.md):** featured images, image sizes, `srcset`, alt text and a CDN base URL.

```php
$post->thumbnail?->url('large');
Post::withThumbnail()->get();                   // no query per post
```

**[Taxonomies](docs/guides/taxonomies.md):** categories, tags and custom taxonomies, category trees, post filters, and term writes that keep the counts right.

```php
Post::inCategories('news', includeChildren: true)->get();
$post->syncTerms('post_tag', ['laravel', 'php']);
```

**[Comments](docs/guides/comments.md):** comment threads, status scopes, and `Comment::compose()`, which keeps the post's `comment_count` right.

```php
$post->comments()->approved()->topLevel()->get();
```

**[Users and authentication](docs/guides/users-and-auth.md):** users, roles and capabilities, every WordPress password format, Laravel logins and application-password API auth.

```php
// config/auth.php: log in WordPress users
'providers' => [
    'users' => [
        'driver' => 'pressbridge',
        'model'  => Stallyons\PressBridge\Model\User::class,
    ],
],
```

```php
Auth::attempt(['email' => 'jane@example.com', 'password' => 'secret']); // any WordPress hash format
$user->hasCapability('edit_others_posts');
```

**[WooCommerce](docs/guides/woocommerce.md):** products, variations, fast product filters (price, stock, on sale) through WooCommerce's lookup table, orders on HPOS or classic storage with the same code, items, coupons and customers.

```php
use Stallyons\PressBridge\WooCommerce\Model\Order;
use Stallyons\PressBridge\WooCommerce\Model\Product;

Order::completed()->withDetails()->latest()->paginate(20); // storage detected per store
Product::published()->priceBetween(10, 50)->inStock()->onSale()->get();
```

**[Options and menus](docs/guides/options-and-menus.md):** site options, and menus as the nested tree visitors see.

```php
Option::get('blogname');
Menu::location('header')->first()?->tree();
```

**[Connections](docs/guides/connections.md):** several WordPress databases, and PressBridge without Laravel.

```php
Post::on('wordpress_blog')->published()->get();
```

## ACF

ACF (free) fields are built in: `$model->acf->field_name` returns the value typed by its field definition, on posts, terms, users and comments, with the same class names `corcel/acf` used.

```php
$post->acf->subtitle;                         // "A short subtitle"
$post->acf->hero?->url;                       // an image field: Field\Image
$post->acf->related;                          // a relationship: Collection of posts
$post->acf->event_date;                       // Carbon, or null when empty
$user->acf->twitter;

Post::with('meta')->get();                    // then ->acf on each post: no extra meta queries
Post::whereAcf('related', 'contains', 42)->get();
```

Definitions come from the database, from your `acf-json` folders and from groups registered in PHP. ACF Pro types (repeater, flexible content, clone, gallery and options pages) are not supported yet and return their raw stored values. See [ACF fields](docs/guides/acf.md) for every type, querying, custom types and the limits.

## Compatibility

| PressBridge | Laravel | PHP | Status |
|---|---|---|---|
| 2.x | 9, 10, 11, 12, 13 | 8.0 – 8.5 | Active |
| 1.x | 5.1 – 8 | 5.5.9 – 8.1 | Planned, after 2.0.0. Bug and security fixes only. These Laravel versions no longer get upstream security updates. |

| Laravel | PHP tested |
|---|---|
| 9 | 8.0, 8.1, 8.2 |
| 10 | 8.1, 8.2, 8.3 |
| 11 | 8.2, 8.3, 8.4 |
| 12 | 8.2, 8.3, 8.4, 8.5 |
| 13 | 8.3, 8.4, 8.5 |

Laravel 9 and 10 no longer get upstream security fixes either, and recent Composer versions may refuse to install them because of published security advisories. PressBridge still supports them, but upgrading Laravel is the safer path.

| Platform | Versions tested |
|---|---|
| WordPress | 4.4 → 7.1 |
| WooCommerce | 3.9 and 11.3 with orders as posts; 11.3 with HPOS (the default for new stores since 8.2) |
| ACF | 6.8 (free); ACF Pro field types not supported yet (raw values) |
| Databases | MySQL 5.7 / 8.4, MariaDB 10.11 / 11 |

## Coming from Corcel?

Read **[Moving from Corcel](docs/moving-from-corcel.md)**. `php artisan pressbridge:from-corcel --dry-run` lists every Corcel reference in your app, and running it without `--dry-run` rewrites the safe ones and tells you what to change by hand. Or keep your `Corcel\` imports: publish `config/pressbridge.php`, copy your `connection` from `config/corcel.php` into it, turn on the aliases, then delete `config/corcel.php` and remove Corcel:

```php
// config/pressbridge.php
'connection' => 'corcel',          // the connection your config/corcel.php named
'compat' => [
    'corcel_aliases' => true,
],
```

The guide covers the aliases, the `corcel` auth driver, and every place where PressBridge behaves differently on purpose.

## Doctor

`pressbridge:doctor` checks your setup and prints a table you can paste into a bug report: the connection, the table prefix, the core tables, multisite, the WordPress version, ACF, WooCommerce and its order storage, the password hash formats and the Corcel aliases. It never prints secrets, and it exits with `1` when a check fails, so you can use it in a deploy script.

```bash
php artisan pressbridge:doctor
php artisan pressbridge:doctor --connection=wordpress_shop
```

See [Doctor](docs/guides/doctor.md) for every check and how to run it without Laravel.

## Roadmap

| Version | Scope |
|---|---|
| 2.0 | Core models, every password format, application passwords, WooCommerce including HPOS, ACF (free), roles, menus, block rendering, `rendered_content` and `pressbridge:from-corcel` |
| 2.1 | Multisite, WooCommerce product writes |
| Later | ACF Pro field types (repeater, flexible content, clone, gallery, options page) |
| 1.0 | Legacy line for Laravel 5.1 – 8 |

## Testing

```bash
composer test
```

The suite runs against real WordPress database fixtures from WordPress 4.4 to 7.1. The database tests need a MySQL or MariaDB server (`DB_HOST`, `DB_PORT`, `DB_USERNAME`, `DB_PASSWORD`) and are skipped without one; see [CONTRIBUTING.md](CONTRIBUTING.md) for the Docker setup.

### Performance and compatibility testing

Two opt-in suites stay out of `composer test`.

**Benchmarks** hold the common read paths to fixed budgets, counted on a real fixture database:

| Check | Budget |
|---|---|
| 100 posts with `with('meta')` | at most 3 queries |
| A menu tree | at most 4 queries cold, 2 warm |
| WooCommerce orders with `withDetails()` | the same number of queries for one order as for all of them (HPOS and posts storage) |
| Password checks through PressBridge | fails only when the median of 15 runs is over the plain PHP primitive by more than 25% and more than 2 ms |

```bash
PRESSBRIDGE_BENCHMARKS=1 PRESSBRIDGE_REQUIRE_DB=1 composer benchmarks
```

**Round-trip:** WordPress itself reads back the data PressBridge writes, on 4.4, 5.9, 6.8 and 7.1. PressBridge writes posts (with dates in a non-UTC site time zone), meta, a featured image, terms and their counts, a comment with meta, a password and an option; then WP-CLI, running real WordPress in its own Docker container, reads each one back and must see the same values, and must accept the password.

```bash
composer roundtrip 7.1                     # needs Docker; starts the database and the WP-CLI container
composer roundtrip 7.1 -- --db=mysql:8.4   # another local database service
```

Benchmarks run on one CI cell; the round-trip runs as its own job (4.4, 5.9, 6.8, 7.1) on every push to `develop` and on manual runs.

## Getting help

- **How do I…?** The [guide](docs/index.md) covers each area in depth.
- **Something broken or missing?** [Open an issue](https://github.com/stallyons/pressbridge/issues/new/choose) (bug report, feature request or feedback). Paste the output of `php artisan pressbridge:doctor`.
- **Security problem?** Report it privately; see [Security](#security).

## Contributing

Contributions are welcome. See [CONTRIBUTING.md](CONTRIBUTING.md) and our [Code of Conduct](CODE_OF_CONDUCT.md).

## Security

Please report vulnerabilities privately; see [SECURITY.md](SECURITY.md). Don't open public issues for security problems.

## Need help with Laravel and WordPress?

PressBridge is built and maintained by [STALLYONS TECHNOLOGIES](https://www.stallyons.com/?utm_source=github&utm_medium=readme&utm_campaign=pressbridge). We build Laravel and WordPress applications: headless WordPress and WooCommerce, integrations between the two, and moves from WordPress to Laravel. If you need this built, or want priority help with PressBridge, [get in touch](https://www.stallyons.com/?utm_source=github&utm_medium=readme&utm_campaign=pressbridge) or email [hello@stallyons.com](mailto:hello@stallyons.com).

## Credits

- Built and maintained by [STALLYONS TECHNOLOGIES](https://www.stallyons.com). Maintainer: Faizan Afzal ([@thefaizan](https://github.com/thefaizan)), about 3–4 hours a week. Issues get a first reply within 7 days, and pull requests a review within 14 days.
- Inspired by and API-compatible with [Corcel](https://github.com/corcel/corcel) by Junior Grossi and contributors (MIT); see [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)
- [All contributors](https://github.com/stallyons/pressbridge/graphs/contributors)

## License

The MIT License (MIT). See [LICENSE](LICENSE).

PressBridge is an independent project and is not affiliated with or endorsed by the WordPress Foundation, Automattic, WooCommerce or WP Engine (ACF). WordPress® and WooCommerce® are trademarks of their respective owners.
