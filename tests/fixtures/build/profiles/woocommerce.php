<?php

/*
 * WooCommerce profiles (woo-legacy, woo-posts, woo-hpos, woo-hpos-sync): the
 * same shop on every WooCommerce version and order storage. Run by build.php
 * after the common seed, in three modes:
 *
 *   wp eval-file profiles/woocommerce.php seed
 *   wp eval-file profiles/woocommerce.php manifest <manifest.json>   adds "woocommerce"
 *   wp eval-file profiles/woocommerce.php normalise
 *
 * The profile's option "pb_woo_storage" (posts, hpos or hpos-sync) names
 * the order storage; the seed sets it with WooCommerce's own `wp wc hpos`
 * commands before the first order, then deletes the option. Everything else
 * goes through WooCommerce's public PHP API (WC_Product_*, WC_Customer,
 * WC_Coupon, wc_create_order). Features are detected, so the same script
 * runs on WooCommerce 3.9 (no HPOS, no analytics tables) and on current
 * releases. PHP 7.0 syntax. All text is neutral placeholder text written
 * for these fixtures.
 */

global $wpdb;

$pb_mode = isset($args[0]) ? $args[0] : '';

if (! class_exists('WooCommerce') || ! function_exists('WC')) {
    WP_CLI::error('WooCommerce is not active.');
}

$pb_fail = function ($what, $result) {
    if (is_wp_error($result) || ! $result) {
        $message = is_wp_error($result) ? $result->get_error_message() : 'no id returned';
        WP_CLI::error("Seeding {$what} failed: {$message}");
    }

    return $result;
};

// Dates: the fixture base (normalise.php) plus offsets. Posts get
// base + ID minutes from normalise.php, so an order's creation date is set
// to the same value and both order storages agree.
$pb_base = 1767261600; // 2026-01-01 10:00:00 UTC
$pb_base_date = '2026-01-01 10:00:00';

$pb_hpos_capable = class_exists('Automattic\WooCommerce\Utilities\OrderUtil')
    && method_exists('Automattic\WooCommerce\Utilities\OrderUtil', 'custom_orders_table_usage_is_enabled');
$pb_hpos_tables = ['wc_orders', 'wc_order_addresses', 'wc_order_operational_data', 'wc_orders_meta'];
$pb_lookup_tables = [
    'wc_product_meta_lookup',
    'wc_product_attributes_lookup',
    'wc_category_lookup',
    'wc_customer_lookup',
    'wc_order_stats',
    'wc_order_product_lookup',
    'wc_order_coupon_lookup',
    'wc_order_tax_lookup',
];

$pb_table_exists = function ($table) use ($wpdb) {
    return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix.$table))) === $wpdb->prefix.$table;
};

$pb_storage = function () use ($pb_hpos_capable) {
    return $pb_hpos_capable && Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled() ? 'hpos' : 'posts';
};

$pb_sync = function () use ($pb_hpos_capable) {
    return $pb_hpos_capable && get_option('woocommerce_custom_orders_table_data_sync_enabled') === 'yes';
};

// Runs a WooCommerce WP-CLI command in this process; stops on failure.
$pb_cli = function ($command) {
    $result = WP_CLI::runcommand($command, ['launch' => false, 'return' => 'all', 'exit_error' => false]);

    if ((int) $result->return_code !== 0) {
        WP_CLI::error("wp {$command} failed: ".trim($result->stderr.' '.$result->stdout));
    }

    WP_CLI::log("wp {$command}: ".trim(str_replace("\n", ' ', $result->stdout)));
};

// Runs every pending Action Scheduler action that is due within the next
// ten minutes (recurring actions reschedule themselves further out), until
// none is left. Bounded, so a misbehaving action cannot loop forever.
$pb_drain = function () {
    if (! class_exists('ActionScheduler') || ! class_exists('ActionScheduler_Store')) {
        return 0;
    }

    $ran = 0;

    for ($round = 0; $round < 50; $round++) {
        $ids = ActionScheduler::store()->query_actions([
            'status' => ActionScheduler_Store::STATUS_PENDING,
            'date' => as_get_datetime_object('+10 minutes'),
            'date_compare' => '<=',
            'per_page' => 100,
            'orderby' => 'date',
            'order' => 'ASC',
        ]);

        if (empty($ids)) {
            return $ran;
        }

        foreach ($ids as $id) {
            ActionScheduler::runner()->process_action($id, 'PressBridge fixture');
            $ran++;
        }
    }

    WP_CLI::error('Action Scheduler still has due actions after 50 rounds.');
};

// WooCommerce creates its shop, cart, checkout, account and policy pages
// (and a placeholder image) as content. They are not data and their text is
// not ours: delete them and zero the options that point at them.
$pb_delete_woo_content = function () use ($wpdb) {
    $names = $wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'woocommerce\\_%\\_page\\_id' OR option_name = 'woocommerce_placeholder_image' ORDER BY option_name");

    foreach ($names as $name) {
        $id = (int) get_option($name);

        if ($id > 0 && get_post($id)) {
            WP_CLI::log("Deleted WooCommerce content: {$name} -> ".get_post_type($id)." {$id} (".get_post_field('post_name', $id).').');
            wp_delete_post($id, true);
        }

        if ((string) get_option($name) !== '0') {
            update_option($name, 0);
            WP_CLI::log("Zeroed option {$name}.");
        }
    }
};

if ($pb_mode === 'seed') {
    $pb_wanted = (string) get_option('pb_woo_storage');
    delete_option('pb_woo_storage');

    if (! in_array($pb_wanted, ['posts', 'hpos', 'hpos-sync'], true)) {
        WP_CLI::error('Set the profile option pb_woo_storage to posts, hpos or hpos-sync.');
    }
    if (! $pb_hpos_capable && $pb_wanted !== 'posts') {
        WP_CLI::error('WooCommerce '.WC()->version.' has no HPOS; use pb_woo_storage "posts".');
    }

    // 1. WooCommerce's installer, setup and queue output is not ours: do
    //    not record it as seeded.
    $GLOBALS['pb_seeded_paused'] = true;

    // Store settings, and no tracking, marketplace suggestions, onboarding
    // or "coming soon" mode (documented options).
    $pb_settings = [
        'woocommerce_default_country' => 'US:CA',
        'woocommerce_currency' => 'USD',
        'woocommerce_calc_taxes' => 'no',
        'woocommerce_manage_stock' => 'yes',
        'woocommerce_enable_guest_checkout' => 'yes',
        'woocommerce_allow_tracking' => 'no',
        'woocommerce_show_marketplace_suggestions' => 'no',
        'woocommerce_task_list_hidden' => 'yes',
        'woocommerce_coming_soon' => 'no',
        'woocommerce_analytics_scheduled_import' => 'no',
    ];
    foreach ($pb_settings as $pb_key => $pb_value) {
        update_option($pb_key, $pb_value);
    }
    update_option('woocommerce_onboarding_profile', ['skipped' => true]);

    $pb_drain();

    // 2. Order storage, before the first order.
    if ($pb_hpos_capable) {
        // `enable` creates the HPOS tables on a shop without orders.
        $pb_cli('wc hpos enable');

        if ($pb_wanted === 'posts') {
            $pb_cli('wc hpos disable');
            $pb_cli('wc hpos compatibility-mode disable');
        } elseif ($pb_wanted === 'hpos') {
            $pb_cli('wc hpos compatibility-mode disable');
        } else {
            $pb_cli('wc hpos compatibility-mode enable');
        }

        foreach ($pb_hpos_tables as $pb_table) {
            if (! $pb_table_exists($pb_table)) {
                WP_CLI::error("HPOS table {$wpdb->prefix}{$pb_table} is missing.");
            }
        }
    }

    $pb_have = $pb_storage().($pb_sync() ? '-sync' : '');
    if ($pb_have !== $pb_wanted) {
        WP_CLI::error("Order storage is {$pb_have}, expected {$pb_wanted}.");
    }

    $pb_drain();
    $pb_delete_woo_content();

    $GLOBALS['pb_seeded_paused'] = false;

    // 3. Product categories, tag and the colour attribute.
    $pb_term = function ($name, $slug, $taxonomy, $parent = 0) use ($pb_fail) {
        $result = $pb_fail("term {$taxonomy}/{$slug}", wp_insert_term($name, $taxonomy, ['slug' => $slug, 'parent' => $parent]));

        return (int) $result['term_id'];
    };
    $pb_clothing = $pb_term('PB Shop Clothing', 'pb-shop-clothing', 'product_cat');
    $pb_shirts = $pb_term('PB Shop Shirts', 'pb-shop-shirts', 'product_cat', $pb_clothing);
    $pb_sale_tag = $pb_term('PB Shop Sale', 'pb-shop-sale', 'product_tag');

    $pb_fail('attribute color', wc_create_attribute(['name' => 'Color', 'slug' => 'color', 'type' => 'select', 'order_by' => 'menu_order', 'has_archives' => false]));
    $pb_color = wc_attribute_taxonomy_name('color');
    if (! taxonomy_exists($pb_color)) {
        // WooCommerce registers attribute taxonomies on init; this request
        // started before the attribute existed.
        register_taxonomy($pb_color, ['product'], ['hierarchical' => false, 'label' => 'Color', 'query_var' => true, 'rewrite' => false]);
    }
    $pb_red = $pb_term('Red', 'red', $pb_color);
    $pb_blue = $pb_term('Blue', 'blue', $pb_color);

    // 4. Products.
    $pb_ids = [];
    $pb_save = function ($what, $product) use ($pb_fail) {
        return (int) $pb_fail("product {$what}", $product->save());
    };
    $pb_describe = function ($product, $name, $sku, $categories, $tags = []) {
        $product->set_name($name);
        $product->set_slug(sanitize_title($name));
        $product->set_sku($sku);
        $product->set_status('publish');
        $product->set_catalog_visibility('visible');
        $product->set_description('<p>Description of '.$name.'.</p>');
        $product->set_short_description('Short description of '.$name.'.');
        $product->set_category_ids($categories);
        $product->set_tag_ids($tags);
    };

    $pb_product = new WC_Product_Simple();
    $pb_describe($pb_product, 'PB Simple Shirt', 'PB-SIMPLE', [$pb_shirts], [$pb_sale_tag]);
    $pb_product->set_regular_price('20.00');
    $pb_product->set_sale_price('15.00');
    $pb_product->set_manage_stock(true);
    $pb_product->set_stock_quantity(50);
    $pb_product->set_weight('0.5');
    $pb_ids['PB-SIMPLE'] = $pb_save('PB-SIMPLE', $pb_product);

    $pb_attribute = new WC_Product_Attribute();
    $pb_attribute->set_id((int) wc_attribute_taxonomy_id_by_name($pb_color));
    $pb_attribute->set_name($pb_color);
    $pb_attribute->set_options([$pb_red, $pb_blue]);
    $pb_attribute->set_position(0);
    $pb_attribute->set_visible(true);
    $pb_attribute->set_variation(true);

    $pb_product = new WC_Product_Variable();
    $pb_describe($pb_product, 'PB Variable Shirt', 'PB-VARIABLE', [$pb_shirts]);
    $pb_product->set_attributes([$pb_attribute]);
    $pb_ids['PB-VARIABLE'] = $pb_save('PB-VARIABLE', $pb_product);

    foreach ([['PB-VARIABLE-RED', 'red', '25.00', 10], ['PB-VARIABLE-BLUE', 'blue', '27.00', 5]] as $pb_row) {
        $pb_variation = new WC_Product_Variation();
        $pb_variation->set_parent_id($pb_ids['PB-VARIABLE']);
        $pb_variation->set_attributes([$pb_color => $pb_row[1]]);
        $pb_variation->set_sku($pb_row[0]);
        $pb_variation->set_status('publish');
        $pb_variation->set_regular_price($pb_row[2]);
        $pb_variation->set_manage_stock(true);
        $pb_variation->set_stock_quantity($pb_row[3]);
        $pb_ids[$pb_row[0]] = $pb_save($pb_row[0], $pb_variation);
    }
    WC_Product_Variable::sync($pb_ids['PB-VARIABLE']);

    foreach ([['PB-CHILD-1', 'PB Grouped Child One', '10.00'], ['PB-CHILD-2', 'PB Grouped Child Two', '12.00']] as $pb_row) {
        $pb_product = new WC_Product_Simple();
        $pb_describe($pb_product, $pb_row[1], $pb_row[0], [$pb_clothing]);
        $pb_product->set_regular_price($pb_row[2]);
        $pb_ids[$pb_row[0]] = $pb_save($pb_row[0], $pb_product);
    }

    $pb_product = new WC_Product_Grouped();
    $pb_describe($pb_product, 'PB Grouped Set', 'PB-GROUPED', [$pb_clothing]);
    $pb_product->set_children([$pb_ids['PB-CHILD-1'], $pb_ids['PB-CHILD-2']]);
    $pb_ids['PB-GROUPED'] = $pb_save('PB-GROUPED', $pb_product);

    $pb_product = new WC_Product_External();
    $pb_describe($pb_product, 'PB External Jacket', 'PB-EXTERNAL', [$pb_clothing]);
    $pb_product->set_regular_price('30.00');
    $pb_product->set_product_url('https://example.com/pb-external-jacket');
    $pb_product->set_button_text('Buy at PB Partner');
    $pb_ids['PB-EXTERNAL'] = $pb_save('PB-EXTERNAL', $pb_product);

    $pb_product = new WC_Product_Simple();
    $pb_describe($pb_product, 'PB Sold Out Cap', 'PB-OOS', [$pb_clothing]);
    $pb_product->set_regular_price('8.00');
    $pb_product->set_manage_stock(true);
    $pb_product->set_stock_quantity(0);
    $pb_product->set_stock_status('outofstock');
    $pb_ids['PB-OOS'] = $pb_save('PB-OOS', $pb_product);

    // On-sale evidence, appended so the products above keep their ids:
    // sales scheduled in the past, in the future and open-ended (an end
    // date only), and a variable product with one variation on sale.
    foreach ([
        ['PB-SALE-PAST', 'PB Past Sale Scarf', '2000-01-01', '2000-01-02'],
        ['PB-SALE-FUTURE', 'PB Future Sale Scarf', '2099-01-01', '2099-01-02'],
        ['PB-SALE-OPEN', 'PB Open Sale Scarf', null, '2099-12-31'],
    ] as $pb_row) {
        $pb_product = new WC_Product_Simple();
        $pb_describe($pb_product, $pb_row[1], $pb_row[0], [$pb_clothing]);
        $pb_product->set_regular_price('40.00');
        $pb_product->set_sale_price('30.00');
        if ($pb_row[2] !== null) {
            $pb_product->set_date_on_sale_from($pb_row[2]);
        }
        $pb_product->set_date_on_sale_to($pb_row[3]);
        $pb_ids[$pb_row[0]] = $pb_save($pb_row[0], $pb_product);
    }

    $pb_product = new WC_Product_Variable();
    $pb_describe($pb_product, 'PB Variable Sale Shirt', 'PB-VARIABLE-SALE', [$pb_shirts]);
    $pb_product->set_attributes([clone $pb_attribute]);
    $pb_ids['PB-VARIABLE-SALE'] = $pb_save('PB-VARIABLE-SALE', $pb_product);

    foreach ([['PB-VARIABLE-SALE-RED', 'red', '45.00'], ['PB-VARIABLE-SALE-BLUE', 'blue', '']] as $pb_row) {
        $pb_variation = new WC_Product_Variation();
        $pb_variation->set_parent_id($pb_ids['PB-VARIABLE-SALE']);
        $pb_variation->set_attributes([$pb_color => $pb_row[1]]);
        $pb_variation->set_sku($pb_row[0]);
        $pb_variation->set_status('publish');
        $pb_variation->set_regular_price('50.00');
        $pb_variation->set_sale_price($pb_row[2]);
        $pb_ids[$pb_row[0]] = $pb_save($pb_row[0], $pb_variation);
    }
    WC_Product_Variable::sync($pb_ids['PB-VARIABLE-SALE']);

    // 5. Coupon.
    $pb_coupon = new WC_Coupon();
    $pb_coupon->set_code('PBSAVE10');
    $pb_coupon->set_description('PB ten percent off.');
    $pb_coupon->set_discount_type('percent');
    $pb_coupon->set_amount('10');
    $pb_coupon->set_individual_use(false);
    $pb_coupon->set_usage_limit(100);
    $pb_coupon->set_date_expires('2036-12-31 00:00:00');
    $pb_fail('coupon PBSAVE10', $pb_coupon->save());

    // 6. Customer with billing and shipping addresses.
    $pb_address = [
        'first_name' => 'Customer',
        'last_name' => 'One',
        'company' => 'PB Test Company',
        'address_1' => '1 Fixture Street',
        'address_2' => 'Suite 2',
        'city' => 'San Francisco',
        'state' => 'CA',
        'postcode' => '94103',
        'country' => 'US',
    ];
    $pb_customer = new WC_Customer();
    $pb_customer->set_username('customer1');
    $pb_customer->set_email('customer1@pressbridge.test');
    $pb_customer->set_password('pb-customer1-pass');
    $pb_customer->set_first_name('Customer');
    $pb_customer->set_last_name('One');
    $pb_customer->set_display_name('Customer One');
    foreach ($pb_address as $pb_key => $pb_value) {
        $pb_customer->{'set_billing_'.$pb_key}($pb_value);
        $pb_customer->{'set_shipping_'.$pb_key}($pb_value);
    }
    $pb_customer->set_billing_email('customer1@pressbridge.test');
    $pb_customer->set_billing_phone('555-0100');
    $pb_customer_id = (int) $pb_fail('customer customer1', $pb_customer->save());

    // 7. Orders, in this order: three for customer1 (completed, processing,
    //    on-hold) and one guest order (pending). The first has two line
    //    items, a shipping line, a fee, the coupon and notes. A fifth,
    //    taxed order is seeded last (step 11).
    // Order keys: WooCommerce's format (wc_order_ + 13 characters) with a
    // fixed value per order, through its documented key filter, instead of
    // a random one.
    $GLOBALS['pb_order_number'] = 0;
    add_filter('woocommerce_generate_order_key', function () {
        return sprintf('order_PBfixture%04d', $GLOBALS['pb_order_number']);
    });
    $pb_order = function ($customer_id, $billing, $lines, $status) use ($pb_fail, $pb_ids) {
        $GLOBALS['pb_order_number']++;
        $order = $pb_fail('order', wc_create_order(['customer_id' => $customer_id, 'created_via' => 'admin']));
        foreach ($billing as $key => $value) {
            $order->{'set_billing_'.$key}($value);
            if ($key !== 'email' && $key !== 'phone') {
                $order->{'set_shipping_'.$key}($value);
            }
        }
        $order->set_currency('USD');
        $order->set_payment_method('bacs');
        $order->set_payment_method_title('Direct bank transfer');
        foreach ($lines as $sku => $quantity) {
            $pb_fail("order line {$sku}", $order->add_product(wc_get_product($pb_ids[$sku]), $quantity));
        }
        $order->calculate_totals(false);
        $order->save();

        return $order;
    };
    $pb_finish = function ($order, $status) use ($pb_base) {
        $order->update_status($status);
        // Fixed dates: created at base + ID minutes (as normalise.php dates
        // the order's post), paid 30 and completed 60 minutes later.
        $created = $pb_base + 60 * $order->get_id();
        $order->set_date_created($created);
        $order->set_date_paid(in_array($status, ['processing', 'completed'], true) ? $created + 1800 : null);
        $order->set_date_completed($status === 'completed' ? $created + 3600 : null);
        $order->save();
    };
    $pb_billing = $pb_address + ['email' => 'customer1@pressbridge.test', 'phone' => '555-0100'];

    $pb_first = $pb_order($pb_customer_id, $pb_billing, ['PB-SIMPLE' => 2, 'PB-VARIABLE-RED' => 1], 'completed');
    $pb_shipping = new WC_Order_Item_Shipping();
    $pb_shipping->set_method_title('Flat rate');
    $pb_shipping->set_method_id('flat_rate');
    $pb_shipping->set_total('5.00');
    $pb_first->add_item($pb_shipping);
    $pb_fee = new WC_Order_Item_Fee();
    $pb_fee->set_name('PB handling fee');
    $pb_fee->set_amount('2.50');
    $pb_fee->set_total('2.50');
    $pb_fee->set_tax_status('none');
    $pb_first->add_item($pb_fee);
    $pb_first->set_customer_note('PB customer note on the first order.');
    $pb_first->calculate_totals(false);
    $pb_fail('coupon on the first order', $pb_first->apply_coupon('PBSAVE10'));
    $pb_first->save();
    $pb_first->add_order_note('PB private note on the first order.');
    $pb_first->add_order_note('PB note to the customer on the first order.', 1);
    $pb_finish($pb_first, 'completed');

    $pb_finish($pb_order($pb_customer_id, $pb_billing, ['PB-CHILD-1' => 1], 'processing'), 'processing');
    $pb_finish($pb_order($pb_customer_id, $pb_billing, ['PB-VARIABLE-BLUE' => 1], 'on-hold'), 'on-hold');

    $pb_guest = ['first_name' => 'Guest', 'last_name' => 'Buyer', 'address_1' => '9 Guest Road', 'city' => 'Austin', 'state' => 'TX', 'postcode' => '73301', 'country' => 'US', 'email' => 'guest@pressbridge.test', 'phone' => '555-0199'];
    $pb_finish($pb_order(0, $pb_guest, ['PB-CHILD-2' => 3], 'pending'), 'pending');

    // 8. WooCommerce's own background work: lookup tables and analytics.
    //    Its output is WooCommerce's, not recorded as seeded. Run again
    //    after the taxed order (step 11).
    $pb_background = function () use ($wpdb, $pb_drain, $pb_cli, $pb_wanted, $pb_delete_woo_content) {
        $GLOBALS['pb_seeded_paused'] = true;
        if (function_exists('wc_update_product_lookup_tables')) {
            wc_update_product_lookup_tables();
        }
        $ran = $pb_drain();
        if ($pb_wanted === 'hpos-sync') {
            $pb_cli('wc hpos sync');
            $ran += $pb_drain();
        }
        WP_CLI::log("Ran {$ran} Action Scheduler actions.");
        $pb_delete_woo_content();

        // An order's post slug comes from the time the order was created
        // ("order-<month>-<day>-<year>-<time>"); take it from the fixed
        // title instead, as WooCommerce would have on that date.
        foreach ($wpdb->get_results("SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type IN ('shop_order', 'shop_order_placehold') AND post_name LIKE 'order-%'") as $row) {
            $wpdb->update($wpdb->posts, ['post_name' => sanitize_title($row->post_title)], ['ID' => (int) $row->ID]);
        }
        clean_post_cache(0);
        $GLOBALS['pb_seeded_paused'] = false;
    };
    $pb_background();

    // 9. Term count evidence, appended so the rows above keep their ids: a
    //    draft product filed in the clothing category. It has no SKU, so it
    //    is not one of the manifest's products.
    $pb_product = new WC_Product_Simple();
    $pb_product->set_name('PB Draft Product');
    $pb_product->set_slug('pb-draft-product');
    $pb_product->set_status('draft');
    $pb_product->set_regular_price('5.00');
    $pb_product->set_category_ids([$pb_clothing]);
    $pb_save('PB Draft Product', $pb_product);

    // 10. Menu evidence, appended so the rows above keep their ids: the
    //     clothing category as an item of the common seed's menu "Main".
    $pb_main = wp_get_nav_menu_object('Main');
    if (! $pb_main) {
        WP_CLI::error('Seeding the menu evidence failed: the menu Main is missing.');
    }
    $pb_main_items = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", (int) $pb_main->term_taxonomy_id));
    $pb_fail('menu item pb-shop-clothing', wp_update_nav_menu_item((int) $pb_main->term_id, 0, [
        'menu-item-type' => 'taxonomy', 'menu-item-object' => 'product_cat', 'menu-item-object-id' => $pb_clothing,
        'menu-item-position' => $pb_main_items + 1, 'menu-item-status' => 'publish',
    ]));

    // 11. Tax evidence, appended so the rows above keep their ids (and the
    //     orders above their untaxed totals): taxes on, one standard 10%
    //     rate for every country that also applies to shipping, and one
    //     order for customer1 with one line item and one shipping line,
    //     its taxes calculated by WooCommerce.
    update_option('woocommerce_calc_taxes', 'yes');
    update_option('woocommerce_prices_include_tax', 'no');
    $pb_fail('tax rate PB Tax', WC_Tax::_insert_tax_rate([
        'tax_rate_country' => '', 'tax_rate_state' => '', 'tax_rate' => '10.0000', 'tax_rate_name' => 'PB Tax',
        'tax_rate_priority' => 1, 'tax_rate_compound' => 0, 'tax_rate_shipping' => 1, 'tax_rate_order' => 0, 'tax_rate_class' => '',
    ]));
    $pb_taxed = $pb_order($pb_customer_id, $pb_billing, ['PB-SIMPLE' => 1], 'processing');
    $pb_shipping = new WC_Order_Item_Shipping();
    $pb_shipping->set_method_title('Flat rate');
    $pb_shipping->set_method_id('flat_rate');
    $pb_shipping->set_total('5.00');
    $pb_taxed->add_item($pb_shipping);
    $pb_taxed->calculate_totals(true);
    $pb_taxed->save();
    if ((float) $pb_taxed->get_cart_tax() <= 0 || (float) $pb_taxed->get_shipping_tax() <= 0) {
        WP_CLI::error('Seeding the taxed order failed: cart tax '.$pb_taxed->get_cart_tax().', shipping tax '.$pb_taxed->get_shipping_tax().'.');
    }
    $pb_finish($pb_taxed, 'processing');
    $pb_background();

    WP_CLI::success('Seeded the WooCommerce shop ('.$pb_have.', WooCommerce '.WC()->version.').');
} elseif ($pb_mode === 'manifest') {
    if (! isset($args[1])) {
        WP_CLI::error('Usage: wp eval-file profiles/woocommerce.php manifest <manifest.json>');
    }

    $pb_manifest = json_decode((string) file_get_contents($args[1]), true);
    if (! is_array($pb_manifest)) {
        WP_CLI::error('Could not read '.$args[1]);
    }

    // The raw stored meta value, or null when the row does not exist.
    $pb_raw_meta = function ($id, $key) {
        return metadata_exists('post', $id, $key) ? (string) get_post_meta($id, $key, true) : null;
    };
    // Attribute name => list of options: term slugs for taxonomy
    // attributes, the option names for custom ones, the chosen value for a
    // variation. An object, also when empty.
    $pb_attributes = function ($product) {
        $attributes = [];
        foreach ($product->get_attributes() as $name => $attribute) {
            if (! is_object($attribute)) {
                $attributes[$name] = [(string) $attribute];
            } elseif ($attribute->is_taxonomy()) {
                $attributes[$name] = array_map(function ($term_id) use ($attribute) {
                    return (string) get_term_field('slug', (int) $term_id, $attribute->get_name());
                }, $attribute->get_options());
            } else {
                $attributes[$name] = array_map('strval', $attribute->get_options());
            }
        }

        return (object) $attributes;
    };

    $pb_products = [];
    foreach ($wpdb->get_results("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_sku' AND meta_value LIKE 'PB-%' ORDER BY post_id") as $pb_row) {
        $pb_product = wc_get_product((int) $pb_row->post_id);
        $pb_stock = $pb_product->get_stock_quantity();
        $pb_products[$pb_row->meta_value] = [
            'id' => (int) $pb_product->get_id(),
            'type' => $pb_product->get_type(),
            'price' => (string) $pb_product->get_price('edit'),
            'regular_price' => (string) $pb_product->get_regular_price('edit'),
            'sale_price' => (string) $pb_product->get_sale_price('edit'),
            'stock' => $pb_stock === null ? null : (int) $pb_stock,
            'stock_status' => $pb_product->get_stock_status('edit'),
            'parent' => (int) $pb_product->get_parent_id(),
            'children' => array_map('intval', $pb_product->get_type() === 'grouped' ? $pb_product->get_children() : []),
            'on_sale' => (bool) $pb_product->is_on_sale('edit'),
            'sale_from' => $pb_raw_meta($pb_product->get_id(), '_sale_price_dates_from'),
            'sale_to' => $pb_raw_meta($pb_product->get_id(), '_sale_price_dates_to'),
            'attributes' => $pb_attributes($pb_product),
        ];
    }

    $pb_orders = [];
    foreach (wc_get_orders(['limit' => -1, 'orderby' => 'ID', 'order' => 'ASC', 'type' => 'shop_order', 'status' => array_keys(wc_get_order_statuses())]) as $pb_order) {
        $pb_items = [];
        foreach ($pb_order->get_items(['line_item', 'shipping', 'fee', 'coupon']) as $pb_item) {
            $pb_line = ['id' => (int) $pb_item->get_id(), 'type' => $pb_item->get_type(), 'name' => $pb_item->get_name()];
            if ($pb_item->get_type() === 'line_item') {
                $pb_line['product_id'] = (int) $pb_item->get_product_id();
                $pb_line['variation_id'] = (int) $pb_item->get_variation_id();
                $pb_line['quantity'] = (int) $pb_item->get_quantity();
            }
            if ($pb_item->get_type() === 'coupon') {
                $pb_line['discount'] = wc_format_decimal($pb_item->get_discount(), 2);
            } else {
                $pb_line['total'] = wc_format_decimal($pb_item->get_total(), 2);
            }
            $pb_items[] = $pb_line;
        }
        $pb_paid = $pb_order->get_date_paid();
        $pb_completed = $pb_order->get_date_completed();
        $pb_orders[] = [
            'id' => (int) $pb_order->get_id(),
            'status' => $pb_order->get_status(),
            'customer_id' => (int) $pb_order->get_customer_id(),
            'billing_email' => $pb_order->get_billing_email(),
            'currency' => $pb_order->get_currency(),
            'total' => wc_format_decimal($pb_order->get_total(), 2),
            'discount_total' => wc_format_decimal($pb_order->get_discount_total(), 2),
            'shipping_total' => wc_format_decimal($pb_order->get_shipping_total(), 2),
            'cart_tax' => wc_format_decimal($pb_order->get_cart_tax(), 2),
            'shipping_tax' => wc_format_decimal($pb_order->get_shipping_tax(), 2),
            'total_tax' => wc_format_decimal($pb_order->get_total_tax(), 2),
            'date_created' => gmdate('Y-m-d H:i:s', $pb_order->get_date_created()->getTimestamp()),
            'date_paid' => $pb_paid ? gmdate('Y-m-d H:i:s', $pb_paid->getTimestamp()) : null,
            'date_completed' => $pb_completed ? gmdate('Y-m-d H:i:s', $pb_completed->getTimestamp()) : null,
            'items' => $pb_items,
            'coupons' => array_values($pb_order->get_coupon_codes()),
            'notes' => count(wc_get_order_notes(['order_id' => $pb_order->get_id()])),
        ];
    }

    $pb_coupons = [];
    foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'shop_coupon' ORDER BY ID") as $pb_id) {
        $pb_coupon = new WC_Coupon((int) $pb_id);
        // Keyed by the code as WooCommerce stores it (lower case).
        $pb_coupons[$pb_coupon->get_code()] = [
            'id' => (int) $pb_coupon->get_id(),
            'discount_type' => $pb_coupon->get_discount_type(),
            'amount' => wc_format_decimal($pb_coupon->get_amount(), 2),
            'usage_count' => (int) $pb_coupon->get_usage_count(),
        ];
    }

    $pb_customers = [];
    foreach (get_users(['role' => 'customer', 'orderby' => 'ID', 'order' => 'ASC']) as $pb_user) {
        $pb_customer = new WC_Customer($pb_user->ID);
        $pb_customers[$pb_user->user_login] = [
            'id' => (int) $pb_user->ID,
            'email' => $pb_customer->get_email(),
            'billing_city' => $pb_customer->get_billing_city(),
            'shipping_city' => $pb_customer->get_shipping_city(),
        ];
    }

    $pb_lookup = [];
    foreach ($pb_lookup_tables as $pb_table) {
        if ($pb_table_exists($pb_table)) {
            $pb_lookup[$pb_table] = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}{$pb_table}");
        }
    }

    $pb_manifest['woocommerce'] = [
        'version' => WC()->version,
        'storage' => $pb_storage(),
        'sync' => $pb_sync(),
        'hpos_tables' => array_values(array_filter($pb_hpos_tables, $pb_table_exists)),
        'placeholder_posts' => (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'shop_order_placehold'"),
        'products' => $pb_products,
        'orders' => $pb_orders,
        'coupons' => $pb_coupons,
        'customers' => $pb_customers,
        'lookup' => $pb_lookup,
        'build_notes' => [
            'WooCommerce pages and placeholder image deleted; their *_page_id options and woocommerce_placeholder_image zeroed.',
            'Orders created through the PHP API from WP-CLI (created_via admin, user agent WP CLI), with fixed dates and order keys.',
            'WooCommerce default texts in options (privacy texts, e-mail footer, payment gateway descriptions) replaced with PB placeholder text.',
            'Action Scheduler, session and admin note tables truncated after the queue was drained.',
        ],
    ];

    if (count($pb_products) !== 15 || count($pb_orders) !== 5 || ! isset($pb_coupons['pbsave10'],$pb_customers['customer1'])) {
        WP_CLI::error('The WooCommerce shop is not as seeded: '.count($pb_products).' products, '.count($pb_orders).' orders.');
    }

    if (file_put_contents($args[1], json_encode($pb_manifest)) === false) {
        WP_CLI::error('Could not write '.$args[1]);
    }

    WP_CLI::success('Added the woocommerce manifest.');
} elseif ($pb_mode === 'normalise') {
    // Runs after the manifest and before normalise.php (which then dates
    // the posts, comments and users, and deletes transients).
    $pb_query = function ($sql) use ($wpdb) {
        if ($wpdb->query($sql) === false || $wpdb->last_error !== '') {
            WP_CLI::error('Normalising failed: '.$wpdb->last_error);
        }
    };

    // Values that record when the build ran: a unix time or a MySQL date
    // within two days of now. They become the fixture base date.
    $pb_now = time();
    $pb_build_time = function ($value) use ($pb_now) {
        $value = (string) $value;
        if (preg_match('/^\d{10}(\.\d+)?$/', $value)) {
            return abs((float) $value - $pb_now) < 2 * 86400 ? 'unix' : false;
        }
        if (preg_match('/^\d{4}-\d\d-\d\d \d\d:\d\d:\d\d$/', $value)) {
            return abs(strtotime($value.' UTC') - $pb_now) < 2 * 86400 ? 'date' : false;
        }

        return false;
    };
    $pb_fixed = ['unix' => (string) $pb_base, 'date' => $pb_base_date];

    foreach ($wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name NOT LIKE '\\_transient%' AND option_name NOT LIKE '\\_site\\_transient%' ORDER BY option_name") as $pb_row) {
        $pb_kind = $pb_build_time($pb_row->option_value);
        if ($pb_kind !== false) {
            $pb_query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", $pb_fixed[$pb_kind], $pb_row->option_name));
            WP_CLI::log("Fixed the build time in option {$pb_row->option_name}.");
        }
    }
    foreach ($wpdb->get_results("SELECT umeta_id, meta_key, meta_value FROM {$wpdb->usermeta} ORDER BY umeta_id") as $pb_row) {
        $pb_kind = $pb_build_time($pb_row->meta_value);
        if ($pb_kind !== false) {
            $pb_query($wpdb->prepare("UPDATE {$wpdb->usermeta} SET meta_value = %s WHERE umeta_id = %d", $pb_fixed[$pb_kind], $pb_row->umeta_id));
            WP_CLI::log("Fixed the build time in user meta {$pb_row->meta_key}.");
        }
    }

    // WooCommerce's default texts (privacy notices, e-mail footer, store
    // notice, payment gateway descriptions and instructions) are not ours:
    // replace them with our own short text, keeping each option and, in
    // serialized settings, every other field.
    $pb_prose = function ($value) {
        return is_string($value) && strlen($value) >= 40 && substr_count($value, ' ') >= 6;
    };
    foreach ([
        'woocommerce_registration_privacy_policy_text' => 'PB registration privacy text.',
        'woocommerce_checkout_privacy_policy_text' => 'PB checkout privacy text.',
        'woocommerce_email_footer_text' => 'PB e-mail footer for {site_title}.',
        'woocommerce_demo_store_notice' => 'PB store notice.',
    ] as $pb_key => $pb_value) {
        if (get_option($pb_key) !== false && get_option($pb_key) !== '') {
            update_option($pb_key, $pb_value);
            WP_CLI::log("Replaced WooCommerce's default text in option {$pb_key}.");
        }
    }
    foreach ($wpdb->get_col("SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE 'woocommerce\_%' ORDER BY option_name") as $pb_key) {
        $pb_value = get_option($pb_key);
        if (is_array($pb_value)) {
            $pb_changed = [];
            foreach ($pb_value as $pb_field => $pb_text) {
                if (is_string($pb_text) && $pb_text !== '' && (in_array($pb_field, ['description', 'instructions'], true) || $pb_prose($pb_text))) {
                    $pb_value[$pb_field] = 'PB placeholder for '.$pb_field.'.';
                    $pb_changed[] = $pb_field;
                }
            }
            if ($pb_changed !== []) {
                update_option($pb_key, $pb_value);
                WP_CLI::log("Replaced WooCommerce's default text in option {$pb_key}: ".implode(', ', $pb_changed).'.');
            }
        } elseif ($pb_prose($pb_value)) {
            update_option($pb_key, 'PB placeholder for '.$pb_key.'.');
            WP_CLI::log("Replaced WooCommerce's default text in option {$pb_key}.");
        }
    }

    // Random values WooCommerce and Action Scheduler generate once per
    // site (store id, A/B test buckets, geolocation file prefix), schema
    // versions stamped with the build time, and queue locks.
    $pb_fixed_options = [
        'woocommerce_store_id' => '00000000-0000-4000-8000-000000000001',
        'woocommerce_inbox_variant_assignment' => '1',
        'woocommerce_remote_variant_assignment' => '1',
    ];
    foreach ($pb_fixed_options as $pb_key => $pb_value) {
        if (get_option($pb_key) !== false) {
            update_option($pb_key, $pb_value);
            WP_CLI::log("Fixed option {$pb_key}.");
        }
    }
    $pb_geo = get_option('woocommerce_maxmind_geolocation_settings');
    if (is_array($pb_geo) && isset($pb_geo['database_prefix'])) {
        $pb_geo['database_prefix'] = str_repeat('0', strlen($pb_geo['database_prefix']));
        update_option('woocommerce_maxmind_geolocation_settings', $pb_geo);
        WP_CLI::log('Fixed option woocommerce_maxmind_geolocation_settings.database_prefix.');
    }
    foreach ($wpdb->get_results("SELECT option_name, option_value FROM {$wpdb->options} WHERE option_name LIKE 'schema-%'") as $pb_row) {
        if (preg_match('/^(\d+(?:\.\d+)*)\.(\d{10})$/', $pb_row->option_value, $pb_match) && $pb_build_time($pb_match[2]) === 'unix') {
            $pb_query($wpdb->prepare("UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s", $pb_match[1].'.'.$pb_base, $pb_row->option_name));
            WP_CLI::log("Fixed the build time in option {$pb_row->option_name}.");
        }
    }
    $pb_query("DELETE FROM {$wpdb->options} WHERE option_name LIKE 'action\_scheduler\_lock\_%'");

    // One-time password-reset keys WooCommerce made for the new customer
    // (a random key and the build time); like session tokens, not kept.
    $pb_query("UPDATE {$wpdb->users} SET user_activation_key = ''");
    $pb_query("DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE '\_wc\_email\_verification\_reset\_proof%'");

    // HPOS: modified = created, as normalise.php does for the posts.
    if ($pb_table_exists('wc_orders')) {
        $pb_query("UPDATE {$wpdb->prefix}wc_orders SET date_updated_gmt = date_created_gmt");
    }
    // Customer lookup: registered as normalise.php dates the users.
    if ($pb_table_exists('wc_customer_lookup')) {
        $pb_query("UPDATE {$wpdb->prefix}wc_customer_lookup c JOIN {$wpdb->users} u ON u.ID = c.user_id SET c.date_registered = DATE_ADD('2025-12-31 10:00:00', INTERVAL u.ID MINUTE)");
    }

    // Queue, log and session tables: their rows only record this build's
    // background work, with this build's dates.
    foreach (['actionscheduler_actions', 'actionscheduler_claims', 'actionscheduler_logs', 'woocommerce_sessions', 'woocommerce_log', 'wc_admin_notes', 'wc_admin_note_actions', 'wc_rate_limits'] as $pb_table) {
        if ($pb_table_exists($pb_table)) {
            $pb_rows = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}{$pb_table}");
            $pb_query("TRUNCATE TABLE {$wpdb->prefix}{$pb_table}");
            WP_CLI::log("Truncated {$wpdb->prefix}{$pb_table} ({$pb_rows} rows).");
        }
    }

    wp_cache_flush();

    WP_CLI::success('Normalised the WooCommerce tables.');
} else {
    WP_CLI::error('Usage: wp eval-file profiles/woocommerce.php seed|manifest <file>|normalise');
}
