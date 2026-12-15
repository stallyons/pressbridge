---
title: Classes
description: The public PressBridge classes, interfaces and traits by namespace, with what each one is for and where its guide is.
---

# Classes

Every public class, interface and trait under `Stallyons\PressBridge`, grouped by namespace. Classes marked `@internal` in the source are left out: don't depend on them. Each row links to the guide that documents its methods.

## Models: `Stallyons\PressBridge\Model`

| Class | What it is | Guide |
|---|---|---|
| `Model` (`Stallyons\PressBridge\Model`) | The base class of every PressBridge model. Holds the connection and the table prefix. | [Connections](../guides/connections.md) |
| `Post` | A row of the posts table, of any post type. | [Posts](../guides/posts.md) |
| `Page` | `Post` constrained to the `page` type. | [Posts](../guides/posts.md#post-types) |
| `Attachment` | `Post` for attachments: URL, alt text, image sizes, `srcset`. | [Media](../guides/media.md) |
| `CustomLink` | A menu item that is a custom link (`url`, `link_text`). | [Options and menus](../guides/options-and-menus.md#menus) |
| `Menu` | A navigation menu (`nav_menu` taxonomy row). `location()`, `tree()`. | [Options and menus](../guides/options-and-menus.md#menus) |
| `MenuItem` | A menu item: `label()`, `instance()`, the `parent` relation. | [Options and menus](../guides/options-and-menus.md#menus) |
| `MenuNode` | One entry of `Menu::tree()`: `item`, `children`, `parentId`. | [Options and menus](../guides/options-and-menus.md#menus) |
| `Comment` | A comment, with replies, meta and `compose()`. | [Comments](../guides/comments.md) |
| `User` | A user, with meta, roles, capabilities and password checks. | [Users and authentication](../guides/users-and-auth.md) |
| `Term` | A row of the terms table. | [Taxonomies](../guides/taxonomies.md) |
| `Taxonomy` | A `term_taxonomy` row; base class of `Category`, `Tag` and your own taxonomies. | [Taxonomies](../guides/taxonomies.md) |
| `Category`, `Tag` | `Taxonomy` constrained to `category` or `post_tag`. | [Taxonomies](../guides/taxonomies.md) |
| `TermRelationship` | A row of the `term_relationships` table: one object in one term. | [Taxonomies](../guides/taxonomies.md#writing-terms) |
| `Option` | A site option: `get()`, `asArray()`, `add()`. | [Options and menus](../guides/options-and-menus.md#options) |

## Meta: `Stallyons\PressBridge\Model\Meta`

| Class | What it is | Guide |
|---|---|---|
| `Meta` | The base class of the meta row models. | [Meta](../guides/meta.md) |
| `PostMeta`, `UserMeta`, `TermMeta`, `CommentMeta` | Meta rows of posts, users, terms and comments. | [Meta](../guides/meta.md) |
| `ThumbnailMeta` | A post's featured image row (`_thumbnail_id`), with the `SIZE_*` constants. | [Media](../guides/media.md) |
| `MetaCollection` | The collection behind `$post->meta`: property access reads meta keys; `isComplete()`. | [Meta](../guides/meta.md#eager-loading) |
| `MetaRelation` | The `meta()` relation: a `HasMany` that remembers which keys `withMeta()` loaded. | [Meta](../guides/meta.md) |

## Query builders and composers: `Stallyons\PressBridge\Model\Builder`

| Class | What it is | Guide |
|---|---|---|
| `PostBuilder` | Post queries: `published()`, `type()`, `findByPath()`, `hasMeta()` and the other post scopes. | [Posts](../guides/posts.md#scopes) |
| `PostComposer` | Returned by `Post::compose()`: writes a post the way WordPress would. | [Posts](../guides/posts.md#creating-and-updating-posts) |
| `TaxonomyBuilder` | Taxonomy queries: `category()`, `menu()`, `name()`, `slug()`, `term()`, `childrenOf()`. | [Taxonomies](../guides/taxonomies.md) |
| `CommentBuilder` | Comment queries: `approved()`, `pending()`, `spam()`, `inTrash()`, `ofType()`, `topLevel()`. | [Comments](../guides/comments.md) |
| `CommentComposer` | Returned by `Comment::compose()`: writes a comment and keeps `comment_count` right. | [Comments](../guides/comments.md) |

## Relations: `Stallyons\PressBridge\Model\Relations`

| Class | What it is | Guide |
|---|---|---|
| `TaxonomyParent` | The `parent()` relation of a taxonomy row (a `BelongsTo`). | [Taxonomies](../guides/taxonomies.md#category-trees-term-queries-and-post-filters) |
| `TaxonomyChildren` | The `children()` relation of a taxonomy row (a `HasMany`). | [Taxonomies](../guides/taxonomies.md#category-trees-term-queries-and-post-filters) |

## Traits: `Stallyons\PressBridge\Concerns`

| Trait | What it adds | Guide |
|---|---|---|
| `Aliases` | Attribute aliases such as `title` for `post_title`; `addAlias()`. | [Post types](../guides/posts.md#post-types) |
| `MetaFields` | `meta`, `fields`, `getMeta()`, `saveMeta()`, `createMeta()`, `deleteMeta()` and the meta scopes. | [Meta](../guides/meta.md) |
| `OrderScopes` | The `newest()` and `oldest()` scopes. | [Posts](../guides/posts.md#scopes) |
| `Shortcodes` | Shortcode processing for `$post->content`; `addShortcode()`, `removeShortcode()`. | [Shortcodes](../guides/posts.md#shortcodes) |
| `HasRoles` | `roles()`, `hasRole()`, `capabilities()`, `hasCapability()`, `assignRole()`, `removeRole()`. | [Roles and capabilities](../guides/users-and-auth.md#roles-and-capabilities) |
| `AdvancedCustomFields` | The `->acf` reader on a model. | [ACF fields](../guides/acf.md) |

## Package helpers

| Class | What it is | Guide |
|---|---|---|
| `Database` | Connects PressBridge to a WordPress database without Laravel: `Database::connect()`. | [Connections](../guides/connections.md#without-laravel) |
| `PressBridge` | Package-wide helpers: `PressBridge::isLaravel()`. `Corcel\Corcel` maps to it. | [Moving from Corcel](../moving-from-corcel.md) |
| `Shortcode` (interface) | Implement it for a shortcode handler class. | [Shortcodes](../guides/posts.md#shortcodes) |
| `Casts\WordPressDate` | The cast for WordPress date columns: `Carbon`, or `null` for `0000-00-00 00:00:00`. | [Reading posts](../guides/posts.md#reading-posts) |
| `Media\ImageSize` | One image size: `url`, `width`, `height`, `mime_type`, `file`. | [Media](../guides/media.md) |
| `Services\PasswordService` | The Corcel-style password helper: `makeHash()`, `check()`. | [Passwords](../guides/users-and-auth.md#passwords) |
| `Compat\CorcelAliases` | Lets `Corcel\...` class names keep working: `CorcelAliases::register()`. | [Moving from Corcel](../moving-from-corcel.md#moving-from-corcel-without-code-changes) |

## Content and blocks

| Class | What it is | Guide |
|---|---|---|
| `Content\Pipeline` | The steps behind `$post->rendered_content`: `useSteps()`, `steps()`. | [The content pipeline](../guides/content.md#the-content-pipeline) |
| `Content\ContentStep` (interface) | Implement it for a custom pipeline step. | [The content pipeline](../guides/content.md#the-content-pipeline) |
| `Content\Autop` | Paragraphs and line breaks for classic content: `Autop::apply()`. | [Paragraphs for classic content](../guides/content.md#paragraphs-for-classic-content) |
| `Blocks\BlockParser` | Parses block markup into `Block` objects: `parse()`, `hasBlocks()`. | [Parsing blocks](../guides/content.md#parsing-blocks) |
| `Blocks\Block` | One parsed block: `name`, `attrs`, `innerHTML`, `innerBlocks`, `innerContent`. | [Parsing blocks](../guides/content.md#parsing-blocks) |
| `Blocks\Blocks` | Renders blocks: `render()`, `registerRenderer()`, `forgetRenderers()`. | [Rendering blocks](../guides/content.md#rendering-blocks) |
| `Blocks\BlockRenderer` (interface) | Implement it for a block renderer class. | [Renderers](../guides/content.md#renderers) |
| `Blocks\RenderContext` | Passed to renderers: `post()`, `renderInner()`, `render()`, `acf()` for an ACF block's typed fields. | [Renderers](../guides/content.md#renderers) |

## ACF: `Stallyons\PressBridge\Acf`

| Class | What it is | Guide |
|---|---|---|
| `Acf` | Definitions and types: `useJsonPaths()`, `registerFieldGroup()`, `registerType()`, `flush()`, `enable()`; `options()` reads an ACF options page. | [ACF fields](../guides/acf.md#where-field-definitions-come-from) |
| `AdvancedCustomFields` | The reader behind `->acf`, `Acf::options()` and `RenderContext::acf()`: typed helpers (`repeater()`, `flexibleContent()`, `clone()` and `gallery()` included), `get()`, `raw()`, `has()`, `definition()`, `all()`. | [Reading fields](../guides/acf.md#reading-fields) |
| `FieldType` (interface) | Implement it for a custom field type class. | [Custom field types](../guides/acf.md#custom-field-types) |
| `Field\Image`, `Field\File` | Image and file field values; as a string, their URL. | [Field types](../guides/acf.md#field-types) |
| `Field\Gallery` | An ACF Pro gallery value: a Collection of `Field\Image` and `Field\File`, in stored order. | [Gallery](../guides/acf-pro.md#gallery) |
| `Value\Group` | A group or clone field value, read as properties, array keys or `toArray()`. | [Field types](../guides/acf.md#field-types) |
| `Value\Row` | One row of an ACF Pro repeater, read like a group. | [Repeater](../guides/acf-pro.md#repeater) |
| `Value\Layout` | One row of an ACF Pro flexible content field: `layout()` / `getType()` and its typed sub-fields. | [Flexible content](../guides/acf-pro.md#flexible-content) |

## Authentication and hashing

| Class | What it is | Guide |
|---|---|---|
| `Hashing\WordPressHasher` | Checks every WordPress hash format and writes phpass or `$wp$2y$`. | [Passwords](../guides/users-and-auth.md#passwords) |
| `Hashing\HashFormat` | Chooses the format of new hashes; `HashFormat::forget()` clears the remembered answer. | [Passwords](../guides/users-and-auth.md#passwords) |
| `Hashing\Phpass` | Portable phpass (`$P$`, `$H$`): static `hash()` and `check()`. | [Passwords](../guides/users-and-auth.md#passwords) |
| `Hashing\FastHash` | The `$generic$` hash WordPress 6.8+ uses for application passwords. | [Passwords](../guides/users-and-auth.md#passwords) |
| `Laravel\Auth\AuthUserProvider` | The `pressbridge` auth provider driver. | [Logging in Laravel users](../guides/users-and-auth.md#logging-in-laravel-users) |
| `Laravel\Auth\ApplicationPasswordGuard` | The `pressbridge-app-password` guard. | [API access with application passwords](../guides/users-and-auth.md#api-access-with-application-passwords) |
| `Laravel\Auth\ResetsPasswords` (trait) | `resetPassword()` for a Laravel reset controller. | [Logging in Laravel users](../guides/users-and-auth.md#logging-in-laravel-users) |

## Laravel integration: `Stallyons\PressBridge\Laravel`

| Class | What it is | Guide |
|---|---|---|
| `PressBridgeServiceProvider` | Auto-discovered. Merges the config, adds the auth drivers, the `wordpress` Hash driver, the commands and the `pressbridge-config` publish tag. | [Installation](../getting-started/installation.md) |
| `CorcelConfigFallback` | Reads `config/corcel.php` when the app has no `config/pressbridge.php`. | [Configuration](configuration.md) |
| `Console\DoctorCommand` | `pressbridge:doctor`. | [Artisan commands](commands.md#pressbridgedoctor) |
| `Console\FromCorcelCommand` | `pressbridge:from-corcel`. | [Artisan commands](commands.md#pressbridgefrom-corcel) |

## Diagnostics: `Stallyons\PressBridge\Diagnostics`

| Class | What it is | Guide |
|---|---|---|
| `Doctor` | Runs the doctor's checks: `run()`. | [Doctor](../guides/doctor.md) |
| `Report` | The result of `run()`: `checks()`, `passed()`. | [Doctor](../guides/doctor.md) |
| `Check` | One row: `name()`, `status()`, `detail()`; `Check::OK`, `WARN`, `FAIL`, `INFO`. | [Doctor](../guides/doctor.md) |

## WooCommerce: `Stallyons\PressBridge\WooCommerce`

| Class | What it is | Guide |
|---|---|---|
| `Model\Product` | A product, with prices, stock, attributes, variations and the fast filters. | [WooCommerce products](../guides/woocommerce.md#woocommerce-products) |
| `Model\ProductVariation` | A variation of a variable product. | [WooCommerce products](../guides/woocommerce.md#woocommerce-products) |
| `Model\ProductAttribute` | One entry of `$product->attributes`. | [WooCommerce products](../guides/woocommerce.md#woocommerce-products) |
| `Model\ProductCategory`, `Model\ProductTag`, `Model\ProductType` | The `product_cat`, `product_tag` and `product_type` taxonomies. | [WooCommerce products](../guides/woocommerce.md#woocommerce-products) |
| `Model\Concerns\ProductPricing` (trait) | The price, stock, shipping and tax fields of products and variations. | [WooCommerce products](../guides/woocommerce.md#woocommerce-products) |
| `Model\Builder\ProductBuilder` | Product queries: `productType()`, `priceBetween()`, `inStock()`, `onSale()`, `withoutLookupTable()`. | [Fast product filters](../guides/woocommerce.md#fast-product-filters) |
| `Model\Order` | An order on HPOS or classic storage. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Model\Builder\OrderBuilder` | Order queries: `status()`, `completed()`, `customer()`, `withDetails()`, `latest()`. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Model\Item` | An order item: product line, shipping, fee or coupon. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Model\Meta\OrderMeta`, `Model\Meta\ItemMeta` | Order meta rows (`wc_orders_meta` on HPOS) and order item meta rows. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Model\Coupon` | A `shop_coupon` post: `code()`, `amount`, `discount_type`. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Model\Customer` | A `User` with orders, order count and addresses. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Relations\HasManyByMeta` | Related rows whose meta holds the parent's key, such as `Product::items()`. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Storage\OrderStorage` | Picks HPOS or posts storage: `useStorage()`, `forget()`, `flush()`. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Support\Address`, `Support\BillingAddress`, `Support\ShippingAddress` | An order's or customer's billing and shipping address. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |
| `Support\AddressSource` (interface) | Something that holds addresses: an order or a customer. | [Moving from Corcel](../moving-from-corcel.md#4-what-is-different-on-purpose) |
| `Support\Payment` | How an order was paid: `method`, `method_title`, `transaction_id`. | [WooCommerce orders](../guides/woocommerce.md#woocommerce-orders-hpos-or-classic-storage-same-code) |

## Exceptions

| Class | Thrown when | Guide |
|---|---|---|
| `Exceptions\ConnectionNotConfigured` | The connection models use does not exist. Extends `InvalidArgumentException`. | [Connections](../guides/connections.md) |
| `Exceptions\TermNotFound` | A term passed to `attachTerms()`, `syncTerms()` or `compose()->terms()` is not found. `missing()` lists them. | [Writing terms](../guides/taxonomies.md#writing-terms) |
| `Acf\Exception\AcfDisabled` | `->acf` is read while `acf.enabled` is `false`. | [ACF fields](../guides/acf.md#turning-the-reader-off) |
| `Acf\Exception\MissingFieldNameException` | A typed ACF helper is called without a field name. | [Reading fields](../guides/acf.md#reading-fields) |
