# Changelog

All notable changes to this project are documented in this file.
The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and this project adheres to [Semantic Versioning](https://semver.org/).

## [Unreleased]

Work towards **2.0.0** (Laravel 9–13, PHP 8.0–8.5).

### Added
- Shortcodes: `$post->content` runs shortcode handlers (`$post->post_content` stays raw). Handlers come from the `shortcodes` config (classes implementing `Stallyons\PressBridge\Shortcode`, built through the container, or callables) and from `Post::addShortcode()` / `removeShortcode()`, which win for the same tag; shortcodes without a handler are left as written. The parser is `setShortcodeParser()`, then the `shortcode_parser` config, then `RegularParser`, in Laravel too (fixes Corcel #428). `stripShortcodes()` keeps Corcel's name and processes shortcodes. Writing `$post->content` still writes `post_content`.
- `Option` model: `Option::get()`, `add()` (with optional autoload), `asArray()` and `getAll()` for the WordPress options table; values are written the way WordPress writes them and read without instantiating objects.
- API access with WordPress application passwords: the stateless `pressbridge-app-password` guard (`ApplicationPasswordGuard`) reads HTTP Basic credentials and accepts a user's application password (login name or email; spaces in the password ignored; the account password and multisite spam or deleted users refused), with `applicationPassword()` for the item used. `User::checkApplicationPassword()` and `User::applicationPasswords()` work without Laravel and never expose hashes. Both stored formats are verified: phpass before WordPress 6.8 and the 6.8+ `$generic$` hash (`FastHash`, needs `ext-sodium` or `paragonie/sodium_compat`). Optional recording of `last_used` and `last_ip` (`pressbridge.auth.application_passwords.update_last_used`, default off).
- Laravel login with WordPress users: the `pressbridge` auth provider driver (`corcel` too with the compat switch), `AuthUserProvider` (log in by `email`, `username` or `ID`; unknown credential keys throw; multisite spam and deleted users refused; optional `rehash_on_login`), the `ResetsPasswords` trait, and `User` as an authenticatable user with its remember token stored in usermeta `pressbridge_remember_token`. Resets through Laravel's broker or Breeze leave a hash WordPress can read.
- Automatic password hash format: new hashes use `$wp$2y$` only when the site is known to run WordPress 6.8+, otherwise phpass (`pressbridge.auth.hash_format`, `pressbridge.auth.wordpress_version`). `User` hashes `password` and `user_pass` on assignment (an existing well-formed hash is kept), adds `checkPassword()` and `passwordNeedsRehash()`, and allows mass assignment of its user columns (`user_login`, `user_nicename`, `user_email`, `user_url`, `display_name`, `password`, `login`, `email`, `slug`, `url`; not `user_pass`). `PasswordService::makeHash()` now follows the same rule and may write `$wp$2y$`, where Corcel always wrote phpass.
- `WordPressHasher` (verifies WordPress 6.8+ `$wp$2y$` bcrypt, bcrypt, Argon2, phpass and MD5; writes phpass or `$wp$2y$`; `needsRehash()`) and the Corcel-compatible `PasswordService`. The `hautelook/phpass` dependency is gone.
- Package scaffold: Composer manifest, README, Moving from Corcel guide, ADRs 0001–0004, CI workflows.
- Branching and versioning: `develop` for ongoing work, `main` for tagged releases (Semantic Versioning).
- ADR-0005: testing (PHPUnit 9.6–12, Testbench 7–11), PHPStan level 8 with Larastan, Pint (Laravel preset).
- Test harness (PHPUnit 9.6–12, Unit/Integration/Laravel suites), coverage gate, PHPStan level 8, Pint, local Docker matrix runner (`composer matrix`), smoke CI matrix on push and full matrix on demand.
- WordPress fixture builder (real WordPress per version via Docker and WP-CLI), seeded 7.1 fixture, and fixture loader for integration tests.
- WordPress fixtures for 4.4 to 7.1 and password hash vectors recorded from each version.
- Fixture profiles (named builds with plugins, a multisite mode and extra seed scripts) and a multisite network fixture; every fixture build now rejects long text that the seed did not write.
- WooCommerce (posts and HPOS storage), ACF and multisite fixtures.
- Laravel service provider (auto-discovered) and publishable `config/pressbridge.php` (`php artisan vendor:publish --tag=pressbridge-config`). Apps that still have `config/corcel.php` keep working: its `connection`, `post_types`, `shortcodes` and `shortcode_parser` are used until `config/pressbridge.php` is published.
- Base `Model` with a connection per model, related models on the parent's connection, a per-model table prefix and a clear `ConnectionNotConfigured` error; `Database::connect()` for use without Laravel, including several databases.
- `Post` model with Corcel's attribute aliases (`title`, `content`, `slug`, `url`, ...; aliases can also be written), the `newest()` / `oldest()` scopes and a `PostBuilder` with `published()`, `status()`, `type()`, `typeIn()`, `slug()`, `parent()`, `taxonomy()`, `search()` and `publishedIncludingOverdue()` (overdue scheduled posts, judged by their GMT date).
- Post type mapping (`Post::registerPostType()`, config `post_types`) and built-in `Page` and `Attachment` models, which read and create only their own post type.
- Post type classes may declare an untyped `protected $postType = 'video';`, as Corcel's do.
- Post relations (`parent`, `children`, `attachment`, `revision`), WordPress date handling (zero dates read as null; GMT columns kept in sync on save), `getFormat()`, and model events without Laravel when `illuminate/events` is installed.
- Post meta: read through `meta`, `fields` and attributes; `saveMeta()`, `createMeta()`, `deleteMeta()`; meta models for posts, terms, users and comments; values stored the way WordPress stores them and never unserialized into objects.
- Meta queries: comparison operators and casts in `hasMeta()`, `doesntHaveMeta()`, and `orderByMeta()` for one or more keys.
- Eager meta loading: `withMeta()` loads meta for a whole result set in one query, optionally limited to some keys.
- Meta casts and aliases: `$metaCasts` and `$metaAliases`, and `$casts` / `$aliases` entries on meta keys now apply when reading meta.
- Media: `ImageSize`, attachment URLs from the site's upload settings, `size()`, `sizes()` and `srcset()` on any attachment, `$post->thumbnail`, `$post->image`, `withThumbnail()`, `withMedia()` and `setThumbnail()`.
- Taxonomies: `Term`, `Taxonomy`, `Category`, `Tag` and `TermRelationship` models with Corcel's scopes, `$post->taxonomies`, `terms`, `hasTerm()` and `keywords`; orphan taxonomy rows read as null instead of failing.
- Writing terms: `$post->attachTerms()`, `detachTerms()` and `syncTerms()` link terms by slug, name, ID or model, create missing ones on request (names stored and slugged as WordPress stores them: tags removed, `&` written `&amp;`), and keep term counts the way WordPress stores them (published posts only; attachments and draft menu items are not counted), in one transaction.
- Composing posts: `Post::compose()` (and `Page::compose()`, or any post type class) writes a complete post in one transaction, with every column WordPress fills, a unique slug, the GUID, the status that matches the publish date, meta, a featured image and terms; `Post::compose($post)` edits a saved post.
- Saving a post whose status, post type or parent changed recounts the terms linked to it and to its attachments.
- Category trees: `Taxonomy::children()`, `ancestors()` and `descendants()`, and the `childrenOf()` scope; `name()` accepts a list of taxonomies.
- Term queries: `whereMeta()` (another name for `hasMeta()`) and `Term::inTaxonomy()` for one or more taxonomies.
- Post filters: `inCategories()` and `notInCategories()` (by slug or term ID, optionally with every child category), `byAuthors()` and `notByAuthors()`.
- `$post->main_category`: the name of the post's first category.
- `User` model with Corcel's aliases (`login`, `email`, `slug`, `url`, `created_at`, and the `nickname`, `first_name`, `last_name` and `description` meta), `avatar`, usermeta, `$user->posts` and `$post->author`; `description` is appended to `toArray()` / JSON, and `user_pass` and `user_activation_key` are hidden.
- Roles and capabilities: `roles()`, `hasRole()`, `capabilities()`, `hasCapability()` and `roleDefinitions()` read what WordPress stores (custom roles included), and the `User::role()` scope finds users by role.
- `assignRole()` and `removeRole()` write the capabilities row and `user_level` the way WordPress writes them, in one transaction.
- `hasCapability()` denies the capabilities WordPress decides from its configuration (`do_not_allow`, file editing, plugin, theme, core and language updates, unfiltered HTML and uploads) unless they are listed in the new config key `capabilities.allow`, and on a multisite database also the user, plugin, theme, core and `unfiltered_html` capabilities WordPress keeps for super admins.
- Comments: the `Comment` model with Corcel's `findByPostId()`, `post`, `parent` / `original`, `replies`, `isApproved()`, `isReply()`, `hasReplies()` and the `approved()` scope, plus the new `pending()`, `spam()`, `inTrash()`, `ofType()` and `topLevel()` scopes, `$comment->user`, commentmeta, `$post->comments` and `$user->comments`.
- `Comment::compose()` writes a comment the way WordPress writes one (every column, both dates, meta) and updates the post's `comment_count`, in one transaction; the status defaults to pending. `$post->recountComments()` recomputes the count.
- Menus: `Menu`, `MenuItem`, `CustomLink` and `MenuNode`. `Menu::slug()` and the new `Menu::location()` (theme location) find a menu; `items` lists every item in `menu_order`; `tree()` returns the items visitors see, nested, in at most 4 queries (2 when the items are loaded), serializable to JSON; `MenuItem::label()` gives the navigation label (Corcel #493); `instance()` resolves posts of any type, terms of any taxonomy including WooCommerce product categories (Corcel #621), and custom links.

### Changed
- `User::user_pass` follows the same rule as `password`: a `$wp$2y$` or Argon2 hash is kept only on a site known to run WordPress 6.8+ (`pressbridge.auth.wordpress_version` of `'6.8'` or later, or a `$wp$` hash already in the users table), and otherwise throws an `InvalidArgumentException`.
- The `auto` hash format remembers what it found in the users table, in the PHP process and in the app's cache store when one is bound (so it holds across PHP-FPM requests): a site with `$wp$` hashes for a day in the store (and for the worker's life in the process), a site without them for up to 5 minutes. A failing cache store is skipped. `HashFormat::forget($user)` clears the answer for one users table, for example after upgrading a site to WordPress 6.8.
- `User::password` keeps a hash WordPress can read (bcrypt and phpass always; `$wp$2y$` and Argon2 only on 6.8+ sites) instead of hashing it again, and setting `password` or `user_pass` clears `user_activation_key`.
- `MenuItem::parent()` is a relation to the parent menu item: read `$item->parent` or `$item->parent()->first()` (Corcel returned a model, often the wrong one: #520, #436, #365). `MenuItem::$instanceRelations` is removed; registered post type classes are used instead.

### Security
- Remember-me tokens are bound to the user's password hash (stored as the token and a 32-character HMAC fingerprint) and stop working when the password changes, in Laravel or in WordPress. A user loaded without `user_pass` can't be given a token.
- A login for an unknown user never scans the users table (an unindexed `LIKE`) or makes a hash: it checks the password against a fixed dummy hash in the site's format when that is known from config or a remembered answer, and a phpass dummy otherwise.
- The `pressbridge-app-password` guard refuses plain HTTP requests unless the app environment is `local` or the new `pressbridge.auth.application_passwords.require_https` setting (default `true`) is `false`.
- Application passwords longer than 64 characters, counted after every character outside A–Z, a–z and 0–9 is removed, are refused before the user lookup and before any stored application password is checked. The guard still does the work of an unknown user (one usermeta read and one fast dummy hash), so the refusal takes about as long as a miss; `checkApplicationPassword()` returns `null` without hashing.

### Fixed
- A meta insert cancelled by a `creating` or `saving` listener is reported: `saveMeta()` returns `false`, `createMeta()` and `setThumbnail()` throw a `RuntimeException`, and `Post::compose()` (with `meta()` or `featuredImage()`) throws and rolls the whole post back. Before, the cancelled row was silently skipped.
- `Taxonomy::parent()` joins on the parent term's `term_id`, which is what WordPress stores in the `parent` column. Corcel joined on `term_taxonomy_id` and returned the wrong row wherever the two IDs differ.
- `MenuItem::instance()` finds a linked term by its `term_id` within the item's taxonomy; Corcel used `term_taxonomy_id`, so terms resolved wrongly or not at all (Corcel #621).
- `$post->main_category` is always a category, never a tag or another taxonomy (Corcel #557).
