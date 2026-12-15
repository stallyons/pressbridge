---
title: Quick start
description: List the titles of your newest WordPress posts from a Laravel route in about five minutes.
---

# Quick start

These steps take a new Laravel app to a page that lists your WordPress posts. You need nothing but the app and your WordPress database.

## Before you start

Complete [Installation](installation.md) first:

1. Install the package with `composer require stallyons/pressbridge`. There is no config to publish for this.
2. [Add the `wordpress` connection](installation.md#add-the-wordpress-connection) to `.env` and `config/database.php`.

## Read your posts

Add these lines to the end of `routes/web.php`. A new app's file already imports `Route`, so don't import it again:

```php
use Stallyons\PressBridge\Model\Post;

Route::get('/posts', fn () => Post::published()->type('post')->newest()->take(10)->pluck('post_title'));
```

## Open the page

Start the app, then open `http://127.0.0.1:8000/posts` in a browser, or request it from a second terminal:

```bash
php artisan serve

# in a second terminal
curl http://127.0.0.1:8000/posts
```

You get the titles of your 10 newest published posts as JSON, for example `["Hello world!"]`.

## Check the setup

If the page shows an error, run the doctor. It names the check that failed:

```bash
php artisan pressbridge:doctor
```

See [Troubleshooting](../troubleshooting.md) for common errors.

## Next steps

From here, the models work as any Eloquent model does:

```php
$posts = Post::published()->type('post')->newest()->paginate(10);

foreach ($posts as $post) {
    echo $post->title;
    echo $post->thumbnail?->size('medium')?->url;
    echo $post->meta->subtitle;
}
```

- [Posts](../guides/posts.md): scopes, post types, writing posts and shortcodes.
- [Meta](../guides/meta.md): reading, writing and querying meta.
- [Content and blocks](../guides/content.md): HTML ready to display with `$post->rendered_content`.
- [Users and authentication](../guides/users-and-auth.md): log WordPress users in to Laravel.
