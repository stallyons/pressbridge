<h1 align="center">PressBridge</h1>

<p align="center"><strong>Use WordPress as the backend of your Laravel or PHP app.</strong></p>

<p align="center">Eloquent models for WordPress databases, in Laravel 9 to 13 and plain PHP.<br>
Keeps Corcel's class and method names, so Corcel apps can move over.</p>

<p align="center">
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/v/stallyons/pressbridge.svg?style=flat-square&label=packagist" alt="Latest Version on Packagist"></a>
<a href="https://github.com/stallyons/pressbridge/actions/workflows/tests.yml"><img src="https://img.shields.io/github/actions/workflow/status/stallyons/pressbridge/tests.yml?branch=develop&label=tests&style=flat-square" alt="Tests"></a>
<a href="https://packagist.org/packages/stallyons/pressbridge"><img src="https://img.shields.io/packagist/dependency-v/stallyons/pressbridge/php?style=flat-square" alt="PHP Version"></a>
<img src="https://img.shields.io/badge/Laravel-9%20%E2%86%92%2013-FF2D20?style=flat-square&logo=laravel&logoColor=white" alt="Laravel 9 to 13">
<a href="LICENSE"><img src="https://img.shields.io/github/license/stallyons/pressbridge?style=flat-square" alt="License: MIT"></a>
</p>

---

PressBridge supports **Laravel 13**, **WordPress 6.8+ password logins** and **WooCommerce HPOS orders**, along with posts, pages, meta, taxonomies, comments, menus and ACF fields, free and Pro.

```bash
composer require stallyons/pressbridge
```

Documentation: https://docs.stallyons.com/projects/pressbridge/

> **Status:** 2.1.0 is stable, released 16 December 2026, and adds ACF Pro support. New project: try it on a copy of your database first. [Tell us how it went](https://github.com/stallyons/pressbridge/issues/new/choose).

## PressBridge and Corcel

[Corcel](https://github.com/corcel/corcel) made it easy to read WordPress data from Laravel, and PressBridge follows its API. Corcel's last release was in March 2025. This is how the two compare today:

| | Corcel 9 | PressBridge 2 |
|---|---|---|
| Laravel 13 | No release yet ([#660](https://github.com/corcel/corcel/issues/660)) | ✅ |
| WordPress 6.8+ password logins (`$wp$2y$`) | ❌ ([#655](https://github.com/corcel/corcel/issues/655)) | ✅ |
| WooCommerce orders on HPOS stores | ❌ in `corcel/woocommerce` ([#42](https://github.com/corcel/woocommerce/issues/42)) | ✅ read-only |
| ACF fields, free and Pro (repeater, flexible content, clone, gallery, options pages) | Through add-ons such as [tbruckmaier/corcel-acf](https://github.com/tbruckmaier/corcel-acf) | ✅ ACF free and Pro built in, [typed values](#acf); [ACF Pro 6.8.13 tested](docs/guides/acf-pro.md) |
| Block content as HTML | ❌ ([#398](https://github.com/corcel/corcel/issues/398)) | ✅ static and reusable blocks; [dynamic and ACF blocks](docs/guides/content.md) through renderers you write |
| Application-password API auth | ❌ | ✅ |
| Roles and capabilities | Raw meta only | ✅ `hasRole()`, `hasCapability()` |
| `deleteMeta`, `orderByMeta`, meta casts | ❌ | ✅ |
| Laravel 5.1 to 8 | ✅ older releases | ❌ |
| Track record | 2 million installs | New: first release December 2026 |

**Stay on Corcel for now if** you run Laravel 8 or older, or write WooCommerce orders through the models.

> On Laravel 13, `composer require jgrossi/corcel` installs v1.4.1 from January 2017, which stops with a "Declaration of Corcel\Model::belongsToMany() must be compatible" error. Composer is picking the newest Corcel release that sets no upper Laravel limit. It is not a mistake in your app.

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

- **Orders:** WooCommerce's own PHP API created the test shop's orders. The tests compare totals, taxes, items, coupons and customers with what WooCommerce recorded, on both storages.
- **Passwords:** the test hashes come from each WordPress version, along with that version's own answer on whether it accepts them.
- **Writes:** on 4.4, 5.9, 6.8 and 7.1, WordPress itself reads back the posts, meta, terms, comments and passwords that PressBridge wrote.

See the [version matrix](tests/docker/matrix.json), the [fixtures](tests/fixtures/wp) and the [latest runs](https://github.com/stallyons/pressbridge/actions/workflows/tests.yml).

## Coming from Corcel?

```bash
composer require stallyons/pressbridge
php artisan pressbridge:from-corcel --dry-run   # lists every reference in your app, changes nothing
php artisan pressbridge:from-corcel             # rewrites the safe ones, after you confirm
```

The command also lists what you need to change by hand. Then read the [behaviour changes](docs/moving-from-corcel.md#4-what-is-different-on-purpose) before you deploy: `published()`, JSON output and the `Order` model differ, and "remember me" users log in once more.

**Prefer to keep your `Corcel\` imports for now?** Delete any `CorcelServiceProvider` line from `config/app.php` or `bootstrap/providers.php`, run `php artisan vendor:publish --tag=pressbridge-config`, copy your `connection` from `config/corcel.php` into it, turn on the aliases, then delete `config/corcel.php` and remove Corcel:

```php
// config/pressbridge.php
'connection' => 'corcel',          // the connection your config/corcel.php named
'compat' => [
    'corcel_aliases' => true,
],
```

[Moving from Corcel](docs/moving-from-corcel.md) covers every step, the `corcel` auth driver, and every deliberate difference.

## Quick start

These steps take a new Laravel app to a page that lists your WordPress posts. They need nothing but the app and your WordPress database.

**1. Install the package** in your Laravel app. It needs PHP 8.0 or later and Laravel 9 to 13. The service provider is discovered automatically, and there is no config to publish for this:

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

### Without Laravel

Run the same `composer require`, then connect once at startup and use the models (see [Connections](docs/guides/connections.md#without-laravel)):

```php
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;

Database::connect(['host' => '127.0.0.1', 'database' => 'wordpress', 'username' => 'root', 'password' => '', 'prefix' => 'wp_']);

echo Post::published()->count();
```

## Feature tour

Each area has its own page in the [guide](docs/index.md).

**[Posts](docs/guides/posts.md):** Corcel's scopes, post types as their own classes, `Post::compose()` to write a post the way WordPress would, and shortcode handlers.

```php
Post::compose()->title('Hello')->content('<p>Body</p>')->terms('category', ['News'], create: true)->status('publish')->save();
```

**[Content and blocks](docs/guides/content.md):** `$post->rendered_content` gives HTML ready to display: blocks rendered, shortcodes processed and paragraphs added to classic posts, in a pipeline you can reorder. Dynamic and ACF blocks render through renderers you register, and ACF block fields come typed.

```php
use Stallyons\PressBridge\Blocks\Blocks;

echo $post->rendered_content;

Blocks::registerRenderer('acf/*', App\Blocks\AcfBlocks::class);   // $context->acf($block) gives the typed fields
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
$post->syncTerms('post_tag', ['laravel', 'php'], create: true);
```

**[Comments](docs/guides/comments.md):** comment threads, status scopes, and `Comment::compose()`, which keeps the post's `comment_count` right.

```php
$post->comments()->approved()->topLevel()->get();
```

**[Users and authentication](docs/guides/users-and-auth.md):** users, roles and capabilities, WordPress password formats (phpass, `$wp$2y$`, bcrypt, Argon2 and MD5), Laravel logins and application-password API auth.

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
Auth::attempt(['email' => 'jane@example.com', 'password' => 'secret']); // old and new WordPress hashes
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

ACF fields, free and Pro, are built in: `$model->acf->field_name` returns the value typed by its field definition, on posts, terms, users and comments, with the same class names `corcel/acf` used.

```php
$post->acf->subtitle;                         // "A short subtitle"
$post->acf->hero?->url;                       // an image field: Field\Image
$post->acf->related;                          // a relationship: Collection of posts
$post->acf->event_date;                       // Carbon, or null when empty
$user->acf->twitter;

$post->acf->team->first()->name;              // a repeater: Collection of rows
$post->acf->sections->first()?->layout();     // flexible content: the layout name
$post->acf->photos;                           // a gallery: Field\Gallery
Acf::options()->footer_text;                  // an options page

Post::with('meta')->get();                    // then ->acf on each post: no extra meta queries
Post::whereAcf('related', 'contains', 42)->get();
```

Definitions come from the database, from your `acf-json` folders and from groups registered in PHP. See [ACF fields](docs/guides/acf.md) for every type, querying, custom types and the limits, and [ACF Pro fields](docs/guides/acf-pro.md) for repeater, flexible content, clone and gallery fields, options pages, ACF blocks and where results differ from `get_field()`. ACF Pro 6.8.13 is tested.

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

The WordPress, WooCommerce, ACF and database versions are listed in [Tested against real WordPress](#tested-against-real-wordpress).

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

## Need help with Laravel and WordPress?

STALLYONS TECHNOLOGIES builds Laravel and WordPress applications: headless WordPress and WooCommerce, integrations between the two, and moves from WordPress to Laravel. If you need this built, or want priority help with PressBridge, [get in touch](https://stallyons.com/contact/?utm_source=github&utm_medium=readme&utm_campaign=pressbridge&utm_content=get-in-touch) or email [hello@stallyons.com](mailto:hello@stallyons.com).

## Credits

- Inspired by, and keeps the class and method names of, [Corcel](https://github.com/corcel/corcel) by Junior Grossi and contributors (MIT); see [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md)
- [All contributors](https://github.com/stallyons/pressbridge/graphs/contributors)

## License

The MIT License (MIT). See [LICENSE](LICENSE).

PressBridge is an independent project. It is not affiliated with or endorsed by Corcel, Laravel, the WordPress Foundation, Automattic, WooCommerce or WP Engine (ACF). WordPress® and WooCommerce® are trademarks of their respective owners.
