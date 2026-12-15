---
title: WooCommerce
description: Read WooCommerce products, orders on HPOS or classic storage, items, coupons and customers with PressBridge.
---

# WooCommerce

[Back to the docs index](../index.md)

Products, orders (HPOS or classic storage), items, coupons and customers.

## WooCommerce products

Products are read from the posts and postmeta tables, as every WooCommerce version stores them (HPOS moves orders only).

```php
use Stallyons\PressBridge\WooCommerce\Model\Product;

$product = Product::with('meta')->find(42);

$product->type;           // "simple", "variable", "grouped" or "external" (the product type term)
$product->price;          // "15.00": _price, as stored (string or null)
$product->regular_price;  // "20.00"
$product->sale_price;     // "15.00"
$product->on_sale;        // true (see the rule below)
$product->sku;            // "PB-SIMPLE"
$product->stock;          // "48" as stored (WooCommerce 3.x stores "48.000000"), or null when stock isn't managed
$product->stock_status;   // "instock", "outofstock" or "onbackorder"
$product->in_stock;       // true
$product->weight;         // also length, width, height, tax_status, is_taxable, is_virtual, is_downloadable

$product->categories;     // ProductCategory models (product_cat)
$product->tags;           // ProductTag models (product_tag)
$product->gallery;        // the featured image, then the gallery images, as Attachment models
$product->upsells;        // Product models, in stored order; crosssells too
$product->groupedProducts(); // a grouped product's products, in stored order (empty for other types)
$product->product_url;    // an external product's link; button_text is its button label
```

The price, stock, shipping and tax fields come from the `ProductPricing` trait, which `Product` and `ProductVariation` share. Product queries are `ProductBuilder` instances: the post scopes plus `productType()` and `productTypeIn()`.

**Models:** `Product`, `ProductVariation`, `ProductAttribute`, and the taxonomies `ProductCategory`, `ProductTag` and `ProductType`, all in `Stallyons\PressBridge\WooCommerce\Model`.

**Filtering by product type:** `productType('variable')` and `productTypeIn(['simple', 'external'])`. `type()` and `typeIn()` stay the post type filters they are on every post.

```php
$variable = Product::published()->productType('variable')->with('variations')->paginate(10);
```

**Variations:** `$product->variations` lists a variable product's `ProductVariation` models (every status, by `menu_order`, then ID). A variation has the same price, stock and `on_sale` fields, `$variation->product` (the parent), `type` (always `"variation"`), and `variation_attributes`, the chosen values keyed by attribute (`['pa_color' => 'red']`; an empty value means "any").

**Attributes:** `$product->attributes` is a collection of `ProductAttribute` entries, in stored order, keyed as Corcel keyed them:
- a global attribute (one set up under Products → Attributes) by its name without `pa_`: `color`. Its `terms` are the product's terms and its `options` their slugs; `name` is the label (`Color`) and `taxonomy()` returns `pa_color`;
- a custom attribute (typed into the product) by its stored name: `Size`. Its `options` are its values, `terms` is empty and `taxonomy()` returns null;
- when a custom attribute has the same key as a global one, the global one wins. Keys are compared case-sensitively, so `color` and `Color` are two entries.

Every entry also has `position`, `is_visible`, `is_variation` and `is_taxonomy`. An entry with no row in `woocommerce_attribute_taxonomies` (a custom attribute, or a global one whose definition was deleted) is read-only: `save()` throws a `LogicException`. The global attribute definitions are read with one query when you read `attributes`, never when a product is loaded.

**On sale:** `on_sale` follows the rule WooCommerce applied in our tests (WooCommerce 3.9 and 11.3):
- `_sale_price` and `_regular_price` are both numbers, and the sale price is the lower one (compared as numbers, so `"9"` is below `"10"`);
- the sale has no start date, or now is at or after it;
- the sale has no end date, or now is at or before it;
- a product with no numeric regular price (a variable product's parent stores none) is on sale when it is a variable product and any of its published variations is.

Sale dates are stored as Unix timestamps and compared exactly as stored, so the store's time zone does not matter. Dates set through WooCommerce's own setters are stored at midnight UTC on our test sites: a sale "until 2099-12-31" ends at 2099-12-31 00:00:00 UTC. Dates saved from the admin screen may be stored differently (for example the end of the day); PressBridge doesn't adjust them. A date that isn't a number means the product is not on sale; this case isn't covered by evidence from WooCommerce.

**Serializing lists:** `toArray()` and JSON add Corcel's fields (`price`, `regular_price`, `sale_price`, `on_sale`, `sku`, `tax_status`, `weight`, `length`, `width`, `height`, `is_virtual`, `is_downloadable`, `stock`, `in_stock`). `type`, `stock_status`, `product_url` and `button_text` are not added; use `append()`. To serialize many products without a query per product, eager-load what those fields read: `meta` for every product, `productTypes` for products without a numeric regular price (variable, grouped and external products), because `on_sale` then checks the product type, and `variations.meta` for variable products:

```php
Product::published()->with(['meta', 'productTypes', 'variations.meta'])->get()->toJson();
```

**`Post` queries:** products are not registered as a post type class, so `Post::all()` still returns product rows as `Post`. To get `Product` models from `Post` queries, register it:

```php
use Stallyons\PressBridge\Model\Post;

Post::registerPostType('product', Product::class);
```

Products are read-only for now: writing them is planned. Don't write `$product->type`: as on any post, it sets the `post_type` column. The product type is a term.

## Fast product filters

Filter products by price, stock and sale without loading them:

```php
use Stallyons\PressBridge\WooCommerce\Model\Product;

Product::published()->priceBetween(10, 50)->get();        // price range overlaps 10-50, both included
Product::published()->inStock()->onSale()->paginate(20);
Product::query()->stockStatus(['outofstock', 'onbackorder'])->get();
Product::published()->productType('variable')->priceBetween('20', '30')->get();
```

- `priceBetween($min, $max)`: products whose price range overlaps `$min` to `$max`. A simple product's range is its current price (`_price`, so the sale price while a sale runs); a variable or grouped product's runs from its lowest to its highest current price, so a variable product at 25-27 matches `priceBetween(26, 30)`. Products without a price never match. The bounds are numbers or numeric strings; a non-numeric bound, or a minimum above the maximum, throws `InvalidArgumentException`.
- `inStock()`: stock status `instock` (`onbackorder` does not count, as with `in_stock`). `stockStatus()` takes one status or a list; an empty list matches nothing.
- `onSale()`: the product is on sale, or it is a variable product and one of its published variations is.
- They combine with every other scope, and filter in SQL: one query, on the model's connection and table prefix.

**Where the data comes from.** WooCommerce 3.6 and later keep a product lookup table (`wc_product_meta_lookup`) with each product's price range, stock status and an on-sale flag, written when the product is saved. When the site has that table, the filters read it, as WooCommerce's own catalogue filters do. Without it (WooCommerce before 3.6), they read the product meta instead and give the same products. Whether the table exists is checked once per connection and table prefix; call `ProductBuilder::forgetLookupTables()` after WooCommerce creates it.

**The lookup table is a snapshot.** Its on-sale flag is what WooCommerce worked out when the product was last saved. A scheduled sale that has started or ended since then still shows as it was: a sale that started this morning on a product saved last week is not in `onSale()`, and one that ended is still in it, until WooCommerce updates the product (its scheduled sale jobs normally do that soon after each start and end date). The meta path applies the sale dates at the time of the query, with the same rule as `on_sale`. Prices are a snapshot on both paths: the table's price range and the `_price` meta the meta path reads are both what WooCommerce wrote when it last saved the product, so a scheduled sale changes them only once WooCommerce updates the product.

**Products written without WooCommerce.** A product inserted or edited by other code (an import script, a direct database write) has no lookup row, or an out-of-date one, until WooCommerce saves it, and a lookup table that is only partly filled (for example, while WooCommerce is still regenerating it) is missing rows too. Products without a row drop out of every lookup filter. If your data is written that way, set `pressbridge.woocommerce.lookup_table` to `false` (below) to use the meta path.

For date-exact sale results, use the meta path:

```php
Product::query()->withoutLookupTable()->onSale()->get();   // this query only; call it before the filters
```

or turn the table off for every query in `config/pressbridge.php`:

```php
'woocommerce' => [
    'lookup_table' => false,   // default true
],
```

## WooCommerce orders (HPOS or classic storage, same code)

WooCommerce keeps orders either in its own order tables (HPOS, the default for new stores since WooCommerce 8.2) or as `shop_order` posts (classic storage). `Order` reads whichever the store uses, with the same accessors and scopes on both, so your code doesn't change when a store switches.

```php
use Stallyons\PressBridge\WooCommerce\Model\Order;

$orders = Order::completed()->withDetails()->latest()->paginate(20);

$order = Order::query()->withDetails()->find(59);

$order->storage;          // "hpos" or "posts"
$order->status;           // "completed" (without the "wc-" prefix)
$order->currency;         // "USD"
$order->total;            // "57.00"
$order->tax;              // "0.00": tax on the items, without shipping tax; also shipping, shipping_tax and discount_total
$order->customer_id;      // 16, or null for a guest order
$order->billing_email;    // "customer1@example.com"
$order->parent_id;        // null when the order has no parent
$order->customer_note;    // null when empty
$order->date_created;     // Carbon, in UTC; also date_paid and date_completed (null when not set)
$order->payment;          // Payment: method, method_title, transaction_id
$order->customer;         // the Customer who placed the order, or null for a guest
$order->items;            // the order's items; billing_address and shipping_address too (see below)
$order->getMeta('_billing_address_index'); // any other field kept in order meta
```

**Tax:** `tax` is the tax on the order's items and `shipping_tax` the tax on shipping; together they make the order's total tax. Both storages hold the same split (`_order_tax` and `_order_shipping_tax` on classic storage, `tax_amount` in `wc_orders` and `shipping_tax_amount` in `wc_order_operational_data` on HPOS), so `tax` means the same on both.

**Scopes** (order queries are `OrderBuilder` instances): `status('completed')` (with or without `wc-`, or a list), the status shortcuts `completed()`, `processing()`, `onHold()`, `pending()`, `cancelled()`, `failed()` and `refunded()`, `customer($userId)`, and `latest()` / `oldest()`, which order by the creation date when no column is given. Refunds and the placeholder posts WooCommerce writes on HPOS stores are never returned. A placeholder post has the same ID as its order, so don't join orders to `wp_posts` by ID on an HPOS store.

Filter by customer with `Order::query()->customer($userId)` (or after another scope: `Order::completed()->customer($userId)`). A static `Order::customer($userId)` doesn't work: `customer()` is the relation method, and PHP refuses to call it statically. Read an order's customer with `$order->customer`.

**Which storage:** detected from the store's `woocommerce_custom_orders_table_enabled` option (`yes` means HPOS; anything else, or no option, means posts) and remembered for five minutes. To name it yourself, set `order_storage` in `config/pressbridge.php`, or call `OrderStorage::useStorage()` without Laravel:

```php
// config/pressbridge.php
'woocommerce' => [
    'order_storage' => 'auto', // or 'hpos' or 'posts'
],
```

```php
use Stallyons\PressBridge\WooCommerce\Storage\OrderStorage;

OrderStorage::useStorage('posts'); // wins over the config; null goes back to it
```

The detected storage is remembered in the PHP process (and in your app's cache store when one is bound) for five minutes. A long-running worker (queue worker, Octane) or a test suite that changes the option calls `OrderStorage::forget(new Order)` (`Stallyons\PressBridge\WooCommerce\Storage\OrderStorage`) to clear the answer for that site, in the process and in the cache store, or `OrderStorage::flush()` to clear everything the process remembers (the cache store keeps its copy until it expires).

On an HPOS store with compatibility sync turned on, `posts` reads the synced post copies. Without sync, the posts table holds placeholders and, on stores that switched from posts storage, old copies that no longer update. Don't use `posts` there.

**Money:** amounts are decimal strings rounded to the store's price decimals (option `woocommerce_price_num_decimals`, 2 when missing), so both storages give `"57.00"` where one stores `57.00000000` and the other `57.00`. A missing or non-numeric amount is null. The stored value stays reachable with `getMeta('_order_total')` on posts and `getRawOriginal('total_amount')` on HPOS.

**Meta:** which fields are meta depends on the storage. On HPOS most fields are columns (`_order_key`, `_billing_city` and the other addresses live in `wc_orders`, `wc_order_operational_data` and `wc_order_addresses`), so `getMeta()` reads only what WooCommerce left in `wc_orders_meta` (as `OrderMeta` rows), such as `_billing_address_index`. Prefer the accessors.

**Empty values:** `currency`, `billing_email`, `customer_note` and the payment fields are null when empty. HPOS stores `''` where classic storage stores nothing, and both read the same.

**Dates:** `date_created`, `date_paid` and `date_completed` are `Carbon` instances in UTC on both storages, converted from the site's time zone where WooCommerce stored site time. A zero or malformed date is null. A Unix timestamp that isn't positive or lies after the year 9999 falls back to the older site-time string WooCommerce also stored, and is otherwise null.

**Lists:** `withDetails()` eager-loads what the accessors read (the order meta, and on HPOS the operational data and address rows), so reading accessors or calling `toArray()` on a list runs no query per order. Add `with('customer')` to load the customers too:

```php
Order::processing()->withDetails()->with('customer')->get()->toJson();
```

Without `withDetails()`, `with('customer')` on classic storage runs one meta query per order to find the customer's ID.

**Raw `where()`:** column names differ between the storages (`post_status` and `post_date_gmt` on posts; `status` and `date_created_gmt` in `wc_orders`), so a raw `where()` or `orderBy()` on a column works on one storage only. Use the scopes above to write queries that work on both. The primary key differs too (`ID` on posts, `id` on HPOS), so read it with `$order->getKey()`: `$order->ID` is null on HPOS. `toArray()` also includes the raw row and, once loaded, `meta`, which differ by storage; read the accessors for portable values.

**Read-only:** PressBridge reads orders; it does not write them. `save()` and `saveMeta()` are not blocked, but they are unsupported: on HPOS stores they skip WooCommerce's sync to posts and its lookup and statistics tables, so the store's reports and copies drift. Change orders through WooCommerce.

**Items:** `$order->items` lists every item of the order (product lines, shipping, fees and coupons) as `Item` models, in the order they were added. `lineItems`, `shippingItems`, `feeItems` and `coupons` (also `couponItems`) hold one type each. Items are kept in the same tables on both storages.

```php
use Stallyons\PressBridge\WooCommerce\Model\Item;

foreach ($order->lineItems as $item) {
    $item->id;            // 1
    $item->name;          // "PB Simple Shirt"
    $item->type;          // "line_item", "shipping", "fee" or "coupon"
    $item->product_id;    // 43, or null when the item has no product
    $item->variation_id;  // 45, or null
    $item->quantity;      // "2", as stored
    $item->total;         // "27.00": the line total of a product line or fee, the cost of a shipping line
    $item->line_subtotal; // also line_subtotal_tax, line_total, line_tax and tax_class
    $item->product;       // the Product, or null when it was deleted
    $item->variation;     // the ProductVariation, or null
    $item->order;         // the Order
}
```

Item amounts use the store's price decimals, as order amounts do. `$item->getMeta('pa_color')` reads any other item meta.

**Coupons:** `$order->coupons` lists the coupons applied to the order: the code is the item's `name` and the amount it took off is its `discount` (`"5.50"`). The coupons themselves are `Coupon` models, read from `shop_coupon` posts:

```php
use Stallyons\PressBridge\WooCommerce\Model\Coupon;

$coupon = Coupon::code('PBSAVE10')->first(); // the code is matched whatever its case

$coupon->code;           // "pbsave10"
$coupon->amount;         // "10.00"
$coupon->discount_type;  // "percent", "fixed_cart" or "fixed_product"
$coupon->usage_count;    // 1
$coupon->usage_limit;    // 100, or null when there is no limit
$coupon->expiry_date;    // Carbon in UTC, or null when the coupon never expires
$coupon->individual_use; // false; also free_shipping
```

`amount` uses the store's price decimals whatever the discount type, so a 10 % coupon reads `"10.00"`. `code()` lowercases the code in SQL: MySQL and MariaDB fold every letter, while SQLite folds only ASCII letters. Like products, coupons are not registered as a post type class; call `Post::registerPostType('shop_coupon', Coupon::class)` to get `Coupon` models from `Post` queries.

**Addresses:** `$order->billing_address` and `$order->shipping_address` are `BillingAddress` and `ShippingAddress` objects (`Stallyons\PressBridge\WooCommerce\Support`), read from the order's address rows on HPOS and from its `_billing_x` / `_shipping_x` meta on posts:

```php
$order->billing_address->city;     // "San Francisco"
$order->billing_address->email;    // billing also has email and phone
$order->shipping_address->toArray(); // first_name, last_name, company, address_1, address_2, city, state, postcode, country
```

A missing or empty field is null, and an order with no address has every field null. On HPOS, `billing_address->email` comes from the address row and `$order->billing_email` from the order row; WooCommerce writes the same value to both. `toArray()` and JSON add both addresses. The address rows are an HPOS relation: `$order->addresses()` throws a `LogicException` on a posts store, so read `billing_address` and `shipping_address` instead.

**Customers:** `Customer` extends `User` with the customer's orders, order count and addresses. `$order->customer` is a `Customer`.

```php
use Stallyons\PressBridge\WooCommerce\Model\Customer;

$customer = Customer::find(16);

$customer->orders;                 // the Order models the customer placed (no refunds)
$customer->orders()->completed()->get();
$customer->billing_address->city;  // from usermeta billing_city; also shipping_address
$customer->order_count;            // see below

Customer::has('orders')->get();               // customers with at least one order
Customer::with('orders')->get();              // one query for every customer's orders
Customer::withCount('orders')->get();         // adds orders_count
Customer::whereHas('orders', fn ($query) => $query->processing())->get();
```

To list customers with their orders, load the orders' details with them:

```php
Customer::with(['meta', 'orders' => fn ($query) => $query->withDetails()])->get()->toJson();
```

`order_count` is the `_order_count` usermeta when WooCommerce stored it, otherwise the `orders_count` that `withCount('orders')` loaded, otherwise null. It never counts the orders by itself.

`toArray()` adds `order_count` and the two addresses **instead of** `User`'s appended fields (`login`, `email`, `slug`, `url`, `nickname`, `first_name`, `last_name`, `description`, `avatar`, `created_at`), as Corcel's `Customer` did. The raw columns (`user_login`, `user_email`, ...) remain; `append()` adds any of the others back. `order_count` and the addresses read usermeta, so load `meta` (or `customer.meta` from an order) when serializing a list.

A customer's orders come from the customer's connection and table prefix and that site's order storage; one query or collection reads one site, so customers loaded together share their order storage. **Multisite:** on a network, users live in the base prefix's tables (`wp_users`), so a `Customer` loaded the usual way uses the base prefix and reads the main site's orders. There is no supported way yet to read a customer's orders on another site of the network: a network has no per-site users table, so setting a site prefix on a `Customer` does not work. Per-site customer orders come with the multisite support.

**Product sales:** `$product->items` lists the order items that sold a product (a variable product's items include its variations' sales), and `$variation->items` the items that sold a variation. They work in existence queries:

```php
use Stallyons\PressBridge\WooCommerce\Model\Product;

Product::has('items')->get();          // products that sold at least once
Product::doesntHave('items')->get();   // products that never sold
Product::withCount('items')->get();    // adds items_count
```

`Item::has('product')` does not work: an item's product ID is read from its meta, so there is no column to compare in SQL (Corcel has the same limit). `with('product')` and `$item->product` work.

**Loading lists with details:** eager-load what you will read, so a list doesn't run queries per order:

```php
Order::completed()->withDetails()->with(['items', 'customer.meta'])->get()->toJson();
```

- `withDetails()` loads the order meta and, on HPOS, the operational data and address rows. Without it, `toArray()` on an HPOS order runs one query per order for the address rows.
- `with('items')` loads the items; their meta comes with them (one more query per list). Items are not part of `withDetails()`.
- `with('customer.meta')` loads the customers with the usermeta their `order_count` and addresses read. `with('customer')` alone runs one meta query per customer when serialized (and throws under `preventLazyLoading()`).
- `with('orders')` on customers and `with('items')` on products bind every parent key twice: split eager loads of tens of thousands of parents with `chunkById()`.
