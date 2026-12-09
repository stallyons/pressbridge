# Moving from Corcel to PressBridge

PressBridge keeps Corcel's class names, method names, scopes and config keys. For most apps, switching is one Composer command and a find-and-replace.

> Corcel is MIT-licensed and was created by Junior Grossi and contributors. PressBridge builds on the ideas and API Corcel established. Thank you.

## 1. Swap the package

```bash
composer remove jgrossi/corcel corcel/acf corcel/woocommerce
composer require stallyons/pressbridge
php artisan vendor:publish --tag=pressbridge-config
```

WooCommerce support is built in, so there is no extra package to install for it. ACF support is not in 2.0; it is planned for 2.1. Until then, read ACF values from meta (`$post->meta->field_name`); see the ACF row in [What is different](#4-what-is-different-on-purpose).

## 2. Find and replace

| Find | Replace with |
|---|---|
| `Corcel\Model\` | `Stallyons\PressBridge\Model\` |
| `Corcel\Acf\` | Not in 2.0 (planned for 2.1): read the fields from meta, see section 4 |
| `Corcel\WooCommerce\` | `Stallyons\PressBridge\WooCommerce\` |
| `Corcel\Laravel\CorcelServiceProvider` | `Stallyons\PressBridge\Laravel\PressBridgeServiceProvider` |
| `Corcel\Laravel\Auth\` | `Stallyons\PressBridge\Laravel\Auth\` |
| `Corcel\Database` | `Stallyons\PressBridge\Database` |
| `Corcel\Shortcode` | `Stallyons\PressBridge\Shortcode` |
| `Corcel\Corcel` | `Stallyons\PressBridge\PressBridge` |
| `'driver' => 'corcel'` (config/auth.php) | `'driver' => 'pressbridge'` |
| `config/corcel.php` | `config/pressbridge.php`, with the same keys (`connection`, `post_types`, `shortcodes`, `shortcode_parser`) |

**Shortcut:** run `php artisan pressbridge:from-corcel --dry-run` to list every reference, then run it without `--dry-run` to rewrite them (available from 2.1).

### Moving from Corcel without code changes

**No code changes at all:** set `'compat' => ['corcel_aliases' => true]` in `config/pressbridge.php`. Your existing `Corcel\...` imports and the `corcel` auth driver will keep working. Use this as a bridge; the aliases may be removed in a future major release.

- **Without Laravel:** call `Stallyons\PressBridge\Compat\CorcelAliases::register()` once, after Composer's autoloader.
- **Loaded when used:** each `Corcel\...` class is aliased the first time your code asks for it, not all at boot. `new \Corcel\Model\Post` is a `Stallyons\PressBridge\Model\Post`, and `get_class()` returns the PressBridge name.
- **Traits:** Corcel 7+'s `Corcel\Concerns\Aliases`, `MetaFields`, `OrderScopes` and `Shortcodes` map to the same names under `Stallyons\PressBridge\Concerns\`. The trait names from before Corcel 7 map too: `Corcel\Traits\AliasesTrait` → `Concerns\Aliases`, `HasMetaFields` → `Concerns\MetaFields`, `OrderedTrait` → `Concerns\OrderScopes`, `ShortcodesTrait` → `Concerns\Shortcodes`.
- **Other names:** `Corcel\Model\Collection\MetaCollection` → `Model\Meta\MetaCollection`. `Corcel\Corcel` → `PressBridge` (`PressBridge::isLaravel()`, true in Laravel and Lumen).
- **Not aliased yet:** change these references by hand for now:
  - the ACF classes and `Corcel\Concerns\AdvancedCustomFields` (formerly `Corcel\Traits\HasAcfFields`);
  - `Corcel\Concerns\CustomTimestamps` (formerly `Corcel\Traits\TimestampsTrait`);
  - `Corcel\WooCommerce\Traits\AddressesTrait` and `Corcel\WooCommerce\Traits\HasRelationsThroughMeta`.
- **Service provider listed by hand:** if `config/app.php` or `bootstrap/providers.php` lists `Corcel\Laravel\CorcelServiceProvider`, delete that line. Laravel builds its provider list before any provider runs, so the aliases can't cover it, and the app fails with "class not found" once Corcel is removed. The PressBridge provider is auto-discovered, so nothing replaces it.
- **Morph maps:** polymorphic rows stored with the type `Corcel\Model\Post` (or another Corcel class) won't match the PressBridge class. Register a morph map for those names, for example `Relation::morphMap(['Corcel\Model\Post' => \Stallyons\PressBridge\Model\Post::class])`.
- **Off while Corcel is installed:** if `jgrossi/corcel` is still in `vendor/`, nothing is aliased and the `corcel` auth driver is not added. Every console boot logs a warning, including `schedule:run` and each queue worker start. Remove Corcel first.

If you have no `config/pressbridge.php` yet, PressBridge reads your old `config/corcel.php` automatically. If your `config/corcel.php` names no connection, models use your app's default connection, as they did with Corcel. Without either file, PressBridge uses the connection named `wordpress`.

## 3. What works the same
- Every model: `Post`, `Page`, `Attachment`, `Comment`, `User`, `Term`, `Taxonomy`, `Category`, `Tag`, `TermRelationship`, `Option`, `Menu`, `MenuItem`, `CustomLink`, and all `Meta` classes.
- Scopes and methods:
  - posts: `published()`, `status()`, `type()`, `typeIn()`, `slug()`, `parent()`, `search()`, `taxonomy()`, `newest()`, `oldest()`;
  - meta: `hasMeta()`, `hasMetaLike()`, `saveMeta()`, `createMeta()` (on posts, terms, users and comments);
  - registration: `registerPostType()`, `addShortcode()`, `setShortcodeParser()`;
  - other: `getFormat()`, `Option::get()`, `Option::add()`, `Option::asArray()`, `Menu::slug()`, `MenuItem::instance()`.
- `$post->parent` is the parent post (relation); use `Post::query()->parent($id)` for the scope, as in Corcel.
- Taxonomies: `$post->taxonomies`, `terms`, `hasTerm()`, `keywords`, `keywords_str`; the `category()`, `menu()`, `name()`, `slug()` and `term()` scopes; `$taxonomy->name` / `slug` read through the term; `$taxonomy->parent` is the parent's ID and `parent()` the relation. As in Corcel, `Taxonomy::term('x')` cannot be called statically (it calls the `term()` relation): use `Taxonomy::slug('x')` or `Taxonomy::query()->term('x')`.
- Subclasses that declare `protected $postType = 'video';` or `protected $taxonomy = 'genre';` without a type, as Corcel's docs show.
- Attribute aliases (`title`, `content`, `slug`, ...) and custom aliases on your own model classes.
- `$post->thumbnail` (with `with('thumbnail')` loading the attachment too), the `ThumbnailMeta::SIZE_*` constants, `(string) $post->thumbnail` as the image URL, and an attachment's `toArray()` fields (`title`, `url`, `type`, `description`, `caption`, `alt`).
- Users: `User` with the `login`, `email`, `slug`, `url`, `nickname`, `first_name`, `last_name` and `created_at` aliases, `avatar`, `$user->meta`, `$user->posts` and `$post->author`; `CREATED_AT` is `user_registered` and there is no `UPDATED_AT`, as in Corcel.
- Comments: `Comment::findByPostId()`, `post`, `parent`, `original`, `replies`, `isApproved()`, `isReply()`, `hasReplies()`, the `approved()` scope, commentmeta and `$post->comments`; `CREATED_AT` is `comment_date` and there is no `UPDATED_AT`, as in Corcel.
- Standalone use with `Database::connect()`.

## 4. What is different (on purpose)
| Area | Corcel | PressBridge | Why |
|---|---|---|---|
| `published()` | Also matched `future` posts whose date has passed | `post_status = 'publish'` only; use `publishedIncludingOverdue()` for the old behaviour | The old clause caused full-table scans (#509) |
| Passwords | Only phpass `$P$` hashes | All formats, including WordPress 6.8+ `$wp$2y$` bcrypt, plain bcrypt, Argon2 and legacy MD5 | WordPress 6.8 changed hashing (#655) |
| `PasswordService` | Accepted any MD5 "hash" of 32 characters or fewer, and relied on `hautelook/phpass` | Comparisons are constant time, MD5 hashes must be exactly 32 hex characters, every format is verified, and the `hautelook/phpass` dependency is gone | Security, and WordPress 6.8 support |
| New password hashes | phpass | `auto`: phpass unless the site is known to run WordPress 6.8+ (`pressbridge.auth.hash_format` and `pressbridge.auth.wordpress_version`), then `$wp$2y$` | Never lock users out of older WordPress |
| `PasswordService::makeHash()` | Always wrote phpass | Follows `auto` and may write `$wp$2y$` on sites known to run 6.8+; pass a `WordPressHasher` to fix the format | Same rule as `User` |
| `User` mass assignment | `create()` threw `MassAssignmentException` | `user_login`, `user_nicename`, `user_email`, `user_url`, `display_name`, `password`, `login`, `email`, `slug` and `url` are fillable (user input goes through `password`, which hashes plaintext and keeps a hash WordPress can read); `user_pass`, `user_activation_key`, `user_status` and `user_registered` stay guarded | Creating users is a common need |
| `password` attribute | Always hashed whatever it was given | Plaintext is hashed in the site's format; a hash WordPress can read is kept, like Laravel's `hashed` cast (bcrypt and phpass always; `$wp$2y$` and Argon2 only on WordPress 6.8+ sites, otherwise an `InvalidArgumentException`). `user_pass` follows the same rule, so importing `$wp$2y$` or Argon2 hashes needs `pressbridge.auth.wordpress_version` set to `'6.8'` or later, or a site already detected as 6.8+ (a `$wp$` hash in its users table). Setting `password` or `user_pass` clears `user_activation_key` | `Hash::make()` output from password resets must not be hashed twice, which would lock the user out; a pending WordPress reset link must stop working |
| Remember-me token | usermeta key `remember_token` | usermeta key `pressbridge_remember_token`, bound to the password hash: it stops working when the password changes, in Laravel or in WordPress. Users logged in with "remember me" log in once more after switching | `remember_token` is a name other plugins may use; a changed password must end remembered sessions |
| Unknown credential keys | Ignored | `Auth::attempt()` with a key other than `email`, `username`, `login`, `ID` or a closure (and their column-name forms) throws an `InvalidArgumentException` | A dropped constraint such as `'active' => 1` would let the wrong users in |
| Multisite spam and deleted users | Could log in | Refused at login, in `retrieveById()` and `retrieveByToken()`, and by the reset trait | WordPress refuses them too |
| `sendPasswordResetNotification()` | Did nothing | Sends Laravel's `ResetPassword` notification when the app has the notification dispatcher; otherwise it still does nothing | Laravel's "forgot password" works out of the box |
| `ResetsPasswords` trait | Defined `guard()`, which collided with Laravel's trait (#517) | Defines only `resetPassword()`; the `insteadof` pattern in [Users and authentication](guide/users-and-auth.md#logging-in-laravel-users) works. It refuses spam and deleted users | Corcel #517 |
| `Option::add()` | Serialized arrays only | Arrays and objects are serialized, and a string that looks serialized is serialized again, as WordPress does, so it reads back unchanged. Takes an optional `$autoload` | Values WordPress can read back |
| Reading options | `unserialize()` could instantiate objects | Objects are never instantiated (they come back as `__PHP_Incomplete_Class`) | Security |
| `MenuItem::parent()` | A method that returned a model, often the linked post's class instead of the parent menu item (#520, #436, #365) | A `BelongsTo` relation to the parent **menu item**. Read `$item->parent` (null at the top level), or `$item->parent()->first()`; `with('parent')` eager-loads it. The parent's ID lives in meta, so `has('parent')`, `whereHas('parent')` and `associate()` are not supported | Bug fix. `Post::parent()` is a relation, so the subclass method must be one too |
| `MenuItem::instance()` for terms | Looked the term up by `term_taxonomy_id` (the wrong key) and knew only categories, so product categories and custom taxonomies never resolved (#621) | Looks it up by `term_id` within the item's taxonomy (`_menu_item_object`), for any taxonomy, with the term loaded. Posts of any type resolve too (`Page` for pages, a registered class for its type); unknown types (`post_type_archive`, for example) and missing targets give `null`. Calling `instance()` item by item in a loop over `$menu->items` still runs one query per item, as in Corcel; `tree()` resolves them all in two batched queries | Bug fix |
| `MenuItem::$instanceRelations` | Mapped item types to classes | Removed. Register post type classes with `Post::registerPostType()` or `post_types` config; `instance()` uses them | One place to map types |
| `Menu::items` and visibility | Every item, whatever its status; hiding drafts was up to you | `items` is unchanged (every status, in `menu_order`). The new `tree()` returns what visitors see: published items whose target exists and is not in the trash, nested by parent. An item linking to a draft post still shows, as in WordPress, and published items of other types (`post_type_archive`) are kept. In its JSON, `url` is set for custom links only (permalinks need WordPress's rewrite rules; build them from `instance()`) and `parent_id` is the parent in the tree. WordPress 4.4 still lists items whose target page is trashed; `tree()` hides them on every version, as 4.9 and later do | Keeps Corcel's `items`; adds the list a site header needs |
| `CustomLink` | `url` (`_menu_item_url`) and `link_text` (`post_title`) | The same, and `url` also wins over `Post`'s `url` alias in `toArray()`. New `label()`. As in Corcel, the class adds no post type constraint, so `CustomLink::query()` reads every post; get custom links from `MenuItem::instance()` | Same as Corcel |
| `ThumbnailMeta::size()` | Returned an array, or a string fallback | Always returns an `ImageSize` object (`url`, `width`, `height`, `mime_type`, `file`; array access, including `mime-type`, still works). `Attachment::size()` too. Null only when the featured image's attachment was deleted | Consistent return type (#545) |
| Attachment `url` | Returned `guid` | Built from `_wp_attached_file` and the site's upload settings (`siteurl`, `upload_path`, `upload_url_path`, or `media.base_url`); `guid` only when no file is recorded | `guid` is not a reliable URL: it keeps the old domain after a migration |
| `$post->image` | Appended to every `toArray()` / JSON | Not appended; read `$post->image`, or `append('image')` | Serializing posts ran thumbnail queries for every post (#454) |
| Setting a featured image | `$post->thumbnail->saveMeta(...)` by hand | `$post->setThumbnail($attachmentOrId)` and `removeThumbnail()` | One call that keeps the loaded relation fresh |
| Dates | `$dates` property | `$casts` | `$dates` was removed in Laravel 10 (#642) |
| Shortcode parser in Laravel | Built a `ShortcodeFacade` from the container, which ignored both `setShortcodeParser()` and `shortcode_parser` (#428); users reported configured shortcodes coming back unprocessed (#514) | The parser is the model's `setShortcodeParser()`, then `shortcode_parser` (a class name or a parser instance), then `RegularParser`, in Laravel and without it. Handlers come from `shortcodes` config, then `addShortcode()`, which wins for the same tag. A config class that does not implement `Shortcode` throws an `InvalidArgumentException`. Config handlers also work without Laravel when a config repository is bound | Bug fixes |
| `stripShortcodes()` | Processed shortcodes (despite the name) | The same: it runs the handlers and leaves shortcodes without one as written. `$post->post_content` stays raw | Kept for compatibility |
| WooCommerce product classes | `Corcel\WooCommerce\Model\Product`, `ProductAttribute`, `ProductCategory`, `ProductTag`, `ProductType` | `Stallyons\PressBridge\WooCommerce\Model\*` with the same names and accessors; `ProductVariation` is new | The find-and-replace in section 2 covers it |
| Loading a product | `Product::boot()` queried every global attribute definition when the class booted (the first `Product` in every request or process) | Nothing runs at boot; the definitions are read with one query when you read `$product->attributes`, and only when the product has global attributes | A query on every request, even for pages that never read attributes |
| `on_sale` | Compared the price strings (`"9" < "10"` was false) and ignored the sale schedule | Compares the prices as numbers and applies the stored schedule (`_sale_price_dates_from` / `_sale_price_dates_to`, Unix timestamps compared as stored); a product with no numeric regular price (a variable product's parent stores none) is on sale when it is a variable product and a published variation is; an unreadable date means not on sale. See [WooCommerce](guide/woocommerce.md#woocommerce-products) | Matches what WooCommerce reports |
| Product data in meta (`_product_attributes`, `_upsell_ids`, `_crosssell_ids`, `_children`) | `unserialize()` with objects allowed | Objects are never instantiated; IDs that aren't positive integers are skipped | Security |
| Filtering by product type | No scope | `productType('variable')` and `productTypeIn([...])`. `type()` and `typeIn()` stay the post type filters | `type()` already filters `post_type` on every post |
| `$product->type` | The product type term's name | The term's slug (`simple`, `variable`, `grouped`, `external`; on WooCommerce sites they are the same). Read-only: writing `type` sets `post_type`, as on any post | Slugs are stable; the product type is a term, not a column |
| `$product->attributes` keys and entries | Global attributes keyed by name without `pa_` (`color`), as one shared `ProductAttribute` instance; custom attributes were left out | The same keys; every entry is its own `ProductAttribute` with `terms`, `options`, `position`, `is_visible`, `is_variation` and `is_taxonomy`. Custom attributes are included, keyed by their stored name, as unsaved, read-only entries with no terms (`save()` throws a `LogicException`); a global attribute wins over a custom one with the same key (compared case-sensitively). `taxonomy()` returns null for a custom attribute | Each product sees its own terms; custom attributes are product data too |
| `Product::items()` | Order items of the product, through a join that selected `*`, so `has('items')` and `doesntHave('items')` built broken queries (corcel/woocommerce #34) | Order items whose `_product_id` is the product's ID (a variable product's items include its variations' sales), ordered by item ID. It works with `with()`, `has()`, `doesntHave()`, `whereHas()` and `withCount()`, through a subquery with no join. `ProductVariation::items()` is new and reads `_variation_id`. Both return `HasManyByMeta`, not `HasMany` as in Corcel: a type-hint on `HasMany` breaks, and it has no `create()`, `save()` or `make()` | Bug fix (fixes corcel/woocommerce #34) |
| WooCommerce orders | Posts storage only: on stores using WooCommerce's order tables (HPOS), `Order` found no orders or stale copies (corcel/woocommerce #42) | HPOS **and** posts storage, detected from `woocommerce_custom_orders_table_enabled`, with the same API on both. Override with `pressbridge.woocommerce.order_storage` (`auto`, `hpos`, `posts`) or `OrderStorage::useStorage()` | HPOS has been the default since WooCommerce 8.2 (fixes corcel/woocommerce #42) |
| `Order` class | Extended `Post`, so `PostBuilder` scopes (`published()`, `type()`, ...), post aliases and the `ID` key worked on orders | Extends the package `Model`, not `Post`: there is no post on HPOS stores. `PostBuilder` scopes such as `published()` and `type()`, and the post aliases, are gone; use the order scopes (`status()`, `completed()`, ..., `customer()`, `latest()`, `oldest()`). The primary key is `ID` on posts storage and `id` on HPOS, so `$order->ID` is null on HPOS: use `$order->getKey()` | One class for both storages |
| Order amounts (`total`, `tax`, `shipping`, `shipping_tax`) | The stored value as is (`"57.00"` on posts) | A decimal string rounded to the store's price decimals (`woocommerce_price_num_decimals`, default 2), the same on both storages (HPOS stores `57.00000000`); null when missing or not a number. The stored value stays reachable with `getMeta()` on posts and `getRawOriginal()` on HPOS | Identical answers on both storages |
| Order dates (`date_paid`, `date_completed`) | Carbon from the stored value | `Carbon` in UTC on both storages (site-time strings are converted); on posts storage a zero, malformed or out-of-range timestamp falls back to the older text date, and reads null when there is none. `date_created` is new | One time zone whatever the storage |
| Empty order fields | `currency` and the `payment` fields returned `''` when the meta row existed but was empty | `currency`, `billing_email`, `customer_note` and the `Payment` fields are null when empty | HPOS stores `''` where posts store nothing; both now read the same |
| `customer_id` | An alias of `_customer_user`: `'0'` for a guest order | An integer, or null for a guest order (WooCommerce stores 0) | No customer is not customer 0 |
| `parent_id` | Not available | An integer, or null when the order has no parent | Same rule as `customer_id` |
| `$order->customer` | Corcel's `Customer` model, from `_customer_user` | A `Customer`, or null for a guest order (without a query). On posts storage, `with('customer')` without `withDetails()` runs one meta query per order | Same relation and class |
| Filtering by customer | Not available | `Order::query()->customer($userId)`. A static `Order::customer($id)` calls the relation method, which PHP refuses ("non-static method") | `customer` is also the relation |
| Order `toArray()` / JSON | The post row, meta and Corcel's appended fields, including `billing_address` and `shipping_address` | Corcel's appended fields, including both addresses, plus the raw row and (once loaded) `meta`, which differ by storage (post columns and `wp_postmeta` rows, or `wc_orders` columns and `wc_orders_meta` rows). The JSON shape changes. Use the accessors for portable values. On HPOS, call `withDetails()` first, or `toArray()` runs one address query per order | The row is whatever the storage holds |
| Writing orders | Possible through `Post` | `save()` and `saveMeta()` still run but are unsupported: on HPOS they skip WooCommerce's sync to posts and its lookup tables. Change orders through WooCommerce | Orders are read-only in PressBridge |
| Order addresses | `billing_address` and `shipping_address` from the order's `_billing_x` / `_shipping_x` meta | The same `BillingAddress` and `ShippingAddress` classes and keys, read from the order's address rows on HPOS and from meta on posts. An empty field is null. On HPOS, `billing_address->email` comes from the address row and `billing_email` from the order row. `Address` now takes any `AddressSource` (an order or a customer). `$order->addresses()`, the HPOS address rows, throws a `LogicException` on posts storage, and is hidden from `toArray()` | Works on both storages |
| Order items (`Item`) | `items`, with `ItemMeta` extending `PostMeta`; `product_id` and `variation_id` were the stored strings, amounts as stored | `items`, plus `lineItems`, `shippingItems`, `feeItems` and `coupons` (also `couponItems`). `ItemMeta` extends the package `Meta`, not `PostMeta`, so `instanceof PostMeta` is false and it has no `post()` relation. `product_id` and `variation_id` are `int` or null (null for `0`). The amounts (`line_subtotal`, `line_total`, ...) use the store's price decimals (`"27.00"`, not `"27"`). New: `total` and, for coupon items, `discount`. `quantity` and `tax_class` stay the stored strings. Items load their meta with them (`$with = ['meta']`), so an item's `toArray()` / JSON includes its `meta` array | One type per value, same as orders |
| `Item::has('product')` | Not supported: the product ID is in meta | Still not supported, for the same reason; `with('product')` and `$item->product` work | Same as Corcel |
| `Customer` | A `User` with `orders` (posts storage only), `order_count` and both addresses | The same, with `orders` on both storages; it works with `with()`, `has()`, `doesntHave()`, `whereHas()` and `withCount()`. One query reads one site's storage. `orders()` returns a `HasMany` on HPOS stores and a `HasManyByMeta` on posts stores (Corcel: always `HasMany`), so a type-hint on `HasMany` breaks on posts stores; declare `HasMany\|HasManyByMeta` or none. `toArray()` adds `order_count` and the addresses instead of `User`'s appended fields, as in Corcel | Works on HPOS stores too |
| `Customer::$order_count` | `_order_count` usermeta, or `0` when it was missing | `_order_count` usermeta when it holds a number, else the `orders_count` that `withCount('orders')` loaded, else **null** | `0` claimed the customer had no orders when nobody had counted them |
| ACF | Separate `corcel/acf` package | Not in 2.0; planned for 2.1. Until then, read raw values with `$post->meta->field_name`. If you use `corcel/acf`, keep reading those fields from meta directly | corcel/acf has been unreleased since 2020, and it only allows Corcel ^4 or ^5 |
| Meta values | Unserialized with objects allowed | Objects are never instantiated (they read back as `__PHP_Incomplete_Class`; store arrays instead) | Security |
| `saveMeta()` | Updated only the first row with the key | Updates every row with the key, or inserts one when there is none; true on success | Same as WordPress's `update_post_meta` |
| `$post->meta` higher-order proxies | `$post->meta->map->value` did not work | Still does not work: `$post->meta` is a `MetaCollection` whose `__get` reads meta keys. Use `->map(fn ($m) => $m->value)` | Same as Corcel |
| Unknown attributes | `$post->subtitle` read meta | Same; it loads the post's meta once (lazy). Use `with('meta')` when looping over many posts. With `Model::preventLazyLoading()` on, Laravel throws for posts loaded in a multi-row result; a single `find()` still loads lazily | Avoids N+1 queries |
| `withMeta()` | Not available | New: `Post::withMeta()` or `withMeta(['price', 'color'])` eager-loads meta for the whole result set in one query. Reading a key that was not loaded loads the post's other meta once (under `Model::preventLazyLoading()` Laravel throws instead, only for posts from a multi-row result; a `find()` loads lazily). `$post->fields` resolves to the same loaded collection as `$post->meta`, so after reading `$post->fields`, `toArray()`/JSON shows it under `meta` and `relationLoaded('fields')` is false | Avoids N+1 queries |
| `$casts` / `$aliases` on meta keys | A `$casts` entry on a meta key made `$post->key` return null, and an alias to a meta key read nothing (#569) | A `$casts` entry on a key that is not a `wp_posts` column, attribute, accessor or method casts the meta value; an `$aliases` entry whose target is such a key reads that meta. `encrypted` and `hashed` entries are left as before (null) | Works as Corcel users expected |
| Unselected columns | `Post::select('ID')->first()->post_title` read a meta row named `post_title` | A `wp_posts` column is never read from meta: it is null (or Laravel's missing-attribute exception in strict mode) | A column and a meta key with the same name are different data |
| Meta writes on an unsaved model | Failed with a database error | Throw a `LogicException` | Clear errors |
| `status()` / `type()` | Untyped | Take a string (an array never worked in Corcel either); use `typeIn()` for several types | Clear errors |
| `registerPostType()` / `post_types` | Any class name accepted; a wrong one failed later | The class must extend `Post`, checked when registered (or when a row is loaded, for config) | Clear errors |
| `Database::connect()` defaults | `utf8` charset | `utf8mb4` / `utf8mb4_unicode_ci`, host `127.0.0.1`; calling it again adds another database instead of replacing the first | WordPress has used utf8mb4 since 4.2 |
| Missing connection | Laravel's `InvalidArgumentException` "Database connection [x] not configured" | `ConnectionNotConfigured` (a subclass of it) that says which setting to fix | Clearer error (#606, #629) |
| Zero dates | `0000-00-00 00:00:00` was turned into a nonsense Carbon date | Reads as `null` | WordPress stores that value for drafts' GMT dates |
| GMT dates on save | `post_date_gmt` / `post_modified_gmt` were not kept in step | Saving a post writes both from the app timezone; drafts keep the zero GMT date, as WordPress does | Scheduled-post queries rely on the GMT columns |
| `hasMeta()` operators | The operator could be applied to the key as well as the value | The key is always matched exactly, and the operator applies to the value only. `LIKE` / `NOT LIKE` use `LIKE` on the key only when it contains `%` (Corcel always matched the key with the operator, including `LIKE`) | The key is a name, not a value (#437) |
| Unsupported operators | Any operator Laravel accepted was passed on | Operators outside the supported list (for example `REGEXP`, `RLIKE`, `<=>`, `ilike`) throw `InvalidArgumentException` | Operators are checked before the query is built |
| Querying by modified date | `updated_at` looked like a column (#622) | `updated_at` / `created_at` are attribute names only; query with `Post::UPDATED_AT` (`post_modified`) or `post_modified` | The aliases do not exist in the database |
| Model events without Laravel | Needed a dispatcher set up by hand | `Database::connect()` installs one when `illuminate/events` is installed and none is set | `retrieved`, `saving` etc. fire in plain PHP |
| `Taxonomy::meta()` | Joined term meta on `term_taxonomy_id` | Joins on `term_id` | The two IDs only match by chance; on most sites they differ and Corcel read another term's meta |
| `$post->terms`, `keywords`, `keywords_str` | Appended to every `toArray()` / JSON | Not appended; read them, or `$post->append('terms', 'keywords')` (`$posts->each->append(...)`), after `with('taxonomies')` for lists | Serializing posts ran taxonomy queries for every post |
| Taxonomy subclass constraint (`protected $taxonomy = 'genre'`) | Added to the query by `newQuery()` | A global scope named `taxonomy` (`Taxonomy::SCOPE`): it also applies through relations and eager loading, and `withoutGlobalScope('taxonomy')` removes it | The constraint held only for queries started on the class |
| Creating a post | Write the row by hand, then the meta, thumbnail and term links; counts, GUID and slug were up to you (#475, #542, #410, #458, #599) | `Post::compose()->title(...)->terms(...)->featuredImage(...)->save()` fills every column, the unique slug, the GUID and the counts, in one transaction | Rows that wp-admin shows correctly |
| GUID of a new custom-type post | Not written | `<home>/?post_type=book&p=<ID>`. WordPress itself writes the type's query var (`?book=slug`), which is only known with WordPress running; both forms resolve | No WordPress runtime |
| Changing a post's status, type or parent | Term counts were left as they were | `save()` recounts the terms linked to the post and to its attachments | Counts match what WordPress shows |
| Orphan `term_taxonomy` rows (term deleted) | `$taxonomy->name` and `$post->terms` failed | `term`, `name` and `slug` read null; `terms`, `hasTerm()` and `keywords` skip the row | A stray row never breaks a page |
| `Taxonomy::parent()` | Joined the `parent` column to `term_taxonomy_id` | Joins it to `term_id`, the parent term's ID that WordPress stores there, within the row's taxonomy | Bug fix: wherever the two IDs differ (most sites), Corcel returned the wrong row or none |
| `$post->main_category` | The first term of whichever taxonomy came first, so often a tag (#557) | The name of the first **category** (lowest `term_order`, then lowest `term_taxonomy_id`); never a tag. `"Uncategorized"` when the post has no category, as before | Bug fix |
| User `toArray()` / JSON fields | `login`, `email`, `slug`, `url`, `nickname`, `first_name`, `last_name`, `avatar`, `created_at` appended | The same, plus `description` (#637) | Asked for in Corcel PR #637; the bio is a common profile field |
| Hidden user columns | Only `user_pass` hidden | `user_pass` **and** `user_activation_key` hidden; both can still be read as attributes | The activation key is a password-reset secret |
| User `avatar` | Protocol-relative `//` Gravatar URL | `https://secure.gravatar.com/avatar/<md5>?d=mm` | Protocol-relative URLs break in emails, apps and `http` → `https` mixes |
| User meta loading | `$with = ['meta']`: every user query also loaded all its meta | Not eager-loaded on its own; use `User::withMeta()` (or `with('meta')`) for lists, as for posts | Loading every user's whole meta on each query was slow on big sites |
| User meta aliases (`nickname`, `first_name`, `last_name`, `description`) | Returned whatever was stored | A string, or `null` when the stored value is not a string or number | The attributes are typed `?string` |
| Roles and capabilities | Not available (#349, #526, #462, #546) | `roles()`, `hasRole()`, `capabilities()`, `hasCapability()`, `User::role()`, `assignRole()` and `removeRole()`; primitive capabilities only, no plugin filters or super admin (see [Roles and capabilities](guide/users-and-auth.md#roles-and-capabilities)) | Gate Laravel features on WordPress roles without a WordPress runtime |
| Comment status scopes | Only `approved()` | Also `pending()`, `spam()`, `inTrash()`, `ofType()` and `topLevel()`. The trash scope is `inTrash()`, not `trashed()`, because Laravel's soft deletes own `trashed()` | Filter comments the way wp-admin does without raw `where` calls |
| `ofType('comment')` | Not available | Matches only rows stored as `comment`. Databases from before WordPress 5.5 may store `''` for plain comments: use `ofType(['comment', ''])` there | WordPress changed the stored value in 5.5 |
| Writing comments | Create the row by hand; `comment_count` was up to you | `Comment::compose()->on($post)->content(...)->save()` fills every column and updates `comment_count` in one transaction. **The status defaults to pending**, unlike WordPress's own low-level writer, which defaults to approved: call `approved()` to publish. The content is stored as given, not sanitized | A comment from a public form is never published by accident |
| `comment_count` | Never updated | `Comment::compose()` keeps it right; after a plain `update()` or `delete()` of a comment, call `$post->recountComments()` | Counts match what WordPress shows |
| `$comment->user` | Not available | The registered `User` who wrote the comment (`user_id`), or null for visitors; `$user->comments` lists a user's comments | Named after the column, so it does not clash with the `comment_author` text |
| `main_category` in `toArray()` / JSON | Appended to every serialization | Not appended; read `$post->main_category`, or `$post->append('main_category')` (or list it in `$appends` of your own `Post` subclass), after `with('taxonomies')` for lists | Serializing posts ran taxonomy queries for every post |

## 5. New things you get
- `deleteMeta()` (all rows with a key, or only those with a given value), `withMeta()`, and comparison operators and casts in `hasMeta()`.
- `$metaCasts` (Laravel cast types for meta keys, applied by `$post->key` and `getMeta()`), `$metaAliases` (other names for meta keys, also accepted by `withMeta()`, `hasMeta()`, `doesntHaveMeta()` and `orderByMeta()`) and `getRawMeta()` (the uncast value).
- `orderByMeta('price', 'asc', 'NUMERIC')` (chain it for several keys) and `doesntHaveMeta('price')`; both are new.
- `Post::withThumbnail()`, `Attachment::withMedia()`, `sizes()` and `srcset()` on any attachment, and `Attachment::useUploadBaseUrl()` / `media.base_url` for a CDN.
- `$post->attachTerms()`, `detachTerms()` and `syncTerms()`: link terms by slug, name, term ID or model, create missing ones with `create: true`, and keep the term counts the way WordPress stores them, in one transaction. Attaching through the `taxonomies()` relation still works, but it leaves the counts alone.
- Category trees: `children()`, `ancestors()`, `descendants()` and the `childrenOf()` scope on taxonomies; `name()` takes a list of taxonomies. `childrenOf()` given a `term_id` matches children in every taxonomy.
- `whereMeta()` (another name for `hasMeta()`) and `Term::inTaxonomy()` for one or more taxonomies.
- Post filters: `inCategories()` and `notInCategories()` (slugs or term IDs, with `includeChildren: true` for every child category), `byAuthors()` and `notByAuthors()`.
- `Post::compose()`: write a complete post (author, schedule, terms, featured image, meta) in one call and one transaction, or edit a saved one with `Post::compose($post)`.
- A table prefix per model (`$tablePrefix`), for tables outside the connection's prefix.
- The `publishedIncludingOverdue()` scope; aliases can be written as well as read (`$post->title = 'New'` saves `post_title`).
- Roles and capabilities: `roles()`, `hasRole()`, `capabilities()`, `hasCapability()`, `roleDefinitions()` and the `User::role()` scope read what WordPress stores, custom roles included; `assignRole()` and `removeRole()` write the rows the way WordPress does.
- Menus: `Menu::location('header')` (the menu at a theme location), `$menu->tree()` (what visitors see, nested, in at most 4 queries, ready to return as JSON), `$item->label()` (the navigation label WordPress shows, #493) and `MenuItem::with('parent')`.
- Comments: `Comment::compose()` writes a comment (author or user, reply, status, date, meta) and keeps the post's `comment_count` right; `$post->recountComments()`; the `pending()`, `spam()`, `inTrash()`, `ofType()` and `topLevel()` scopes; `$comment->user` and `$user->comments`.
- Application-password API auth.
- `php artisan pressbridge:doctor`.
- WooCommerce orders on HPOS and posts stores with one API: the `storage`, `discount_total`, `parent_id`, `billing_email`, `customer_note` and `date_created` accessors, a list of statuses in `status()` (`status(['completed', 'processing'])`), the `customer()` scope, `latest()` / `oldest()` by creation date, and `withDetails()` to read lists without a query per order.
- WooCommerce products: `ProductVariation` (`$product->variations`, `variation_attributes`, `$variation->product`), `stock_status`, `groupedProducts()`, `product_url` and `button_text`, and the `productType()` / `productTypeIn()` scopes.
- WooCommerce order details: typed item relations (`lineItems`, `shippingItems`, `feeItems`, `coupons`), `Item::total` and `discount`, `ProductVariation::items()`, the `Coupon` model (`Coupon::code('PBSAVE10')`, `amount`, `discount_type`, `usage_count`, `usage_limit`, `expiry_date`, `individual_use`, `free_shipping`), and `Customer::orders()` on HPOS stores.
- (2.1) Gutenberg block rendering and `rendered_content`.

## 6. Version map
| Your Laravel | Corcel you used | PressBridge |
|---|---|---|
| 5.1 – 5.8 | 2.1 – 2.8 | `^1.0` |
| 6, 7, 8 | 3.x, 4.x, 5.x | `^1.0` |
| 9, 10, 11, 12 | 6.x, 7.x, 8.x, 9.x | `^2.0` |
| 13 | not supported | `^2.0` |

`composer require stallyons/pressbridge` picks the right line for you.

## 7. Problems?
Open an issue with the output of `php artisan pressbridge:doctor` at https://github.com/stallyons/pressbridge/issues.
