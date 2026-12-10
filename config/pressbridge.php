<?php

use Thunder\Shortcode\Parser\RegularParser;

/*
| PressBridge settings. Any key you leave out falls back to its default.
*/

return [

    /*
    | The database connection (from config/database.php) that PressBridge
    | models use, unless a model sets its own $connection. Set it to null
    | to use your app's default connection.
    */
    'connection' => 'wordpress',

    /*
    | Map custom post types to your own model classes, for example
    | 'video' => App\Models\Video::class.
    */
    'post_types' => [],

    /*
    | Shortcode handlers, for example 'gallery' => App\Shortcodes\Gallery::class.
    */
    'shortcodes' => [],

    /*
    | The parser used to find shortcodes in post content.
    */
    'shortcode_parser' => RegularParser::class,

    'auth' => [
        // 'auto', 'wp-bcrypt' or 'phpass': the format used for new password hashes.
        'hash_format' => 'auto',

        // The WordPress version that shares your users table, as a string: '6.8'.
        // Lets 'auto' pick the hash format that version writes.
        'wordpress_version' => null,

        // Upgrade old password hashes to this site's format after a successful
        // login. Works on every Laravel version; Laravel's own
        // hashing.rehash_on_login is not needed.
        'rehash_on_login' => false,

        'application_passwords' => [
            // Record last_used and last_ip (at most once a day) when the
            // pressbridge-app-password guard accepts an application password.
            // Off by default: it writes to the WordPress usermeta table.
            'update_last_used' => false,

            // Refuse application passwords sent over plain HTTP: the
            // pressbridge-app-password guard accepts only HTTPS requests,
            // except in the local environment. Behind a proxy or load
            // balancer, set up Laravel's TrustProxies so the request
            // reports HTTPS correctly.
            'require_https' => true,
        ],
    ],

    'capabilities' => [
        // WordPress grants some capabilities only when its own configuration
        // allows them (wp-config.php constants such as DISALLOW_FILE_EDIT,
        // DISALLOW_FILE_MODS and DISALLOW_UNFILTERED_HTML, and server checks):
        // unfiltered_upload, unfiltered_html, edit_files, edit_plugins,
        // edit_themes, install_plugins, install_themes, update_plugins,
        // update_themes, delete_plugins, delete_themes, update_core,
        // install_languages and update_languages. PressBridge cannot see that
        // configuration, so hasCapability() denies them unless you list them
        // here. Listed ones then follow the stored role and user grants.
        // On a multisite database the user, plugin, theme, core and
        // unfiltered_html capabilities stay denied even when listed.
        'allow' => [],
    ],

    // ACF fields ($post->acf->field_name on posts, terms, users and comments).
    'acf' => [
        // Turns the reader on. When false, reading $model->acf throws
        // Stallyons\PressBridge\Acf\Exception\AcfDisabled.
        'enabled' => true,

        // Folders of ACF local JSON (the acf-json folder of your theme or
        // plugin). Field definitions are read from the database first, then
        // from these folders. A file can hold one field group or, as ACF's
        // export does, a list of them.
        'json_paths' => [],
    ],

    'woocommerce' => [
        // Where orders are read from: 'auto', 'hpos' (WooCommerce's own order
        // tables) or 'posts'. 'auto' follows the store's own setting
        // (option woocommerce_custom_orders_table_enabled) and notices a
        // change within five minutes.
        'order_storage' => 'auto',

        // Product filters (priceBetween, inStock, stockStatus, onSale) read
        // WooCommerce's product lookup table when the site has it
        // (WooCommerce 3.6+). It holds what WooCommerce saved with each
        // product, so a scheduled sale shows as it was at that save. false
        // reads the product meta, which applies sale dates at query time.
        'lookup_table' => true,
    ],

    'blocks' => [
        // Your own block renderers, by block name or namespace: a class
        // implementing Stallyons\PressBridge\Blocks\BlockRenderer, a
        // 'Class::method' string or a closure, for example
        // 'core/latest-posts' => App\Blocks\LatestPosts::class or
        // 'acf/*' => App\Blocks\AcfBlocks::class. Use class names: closures
        // break config:cache. Renderers registered with
        // Blocks::registerRenderer() win for the same name.
        'renderers' => [],
    ],

    'content' => [
        // The steps that build $post->rendered_content, in order: 'blocks',
        // 'shortcodes' (its output is kept away from a later 'autop'),
        // 'autop' (skipped for block content), a class implementing
        // Stallyons\PressBridge\Content\ContentStep, or a closure taking
        // (string $html, Model $post). Use class names: closures break
        // config:cache. WordPress adds paragraphs before it runs shortcodes:
        // ['blocks', 'autop', 'shortcodes'] runs its order, without its
        // paragraph repair around shortcodes.
        'pipeline' => ['blocks', 'shortcodes', 'autop'],
    ],

    'media' => [
        // CDN or uploads base URL: a string for every connection, or ['connection' => 'url']. Skips reading the site options.
        'base_url' => null,
    ],

    'compat' => [
        // Let existing Corcel\... class names keep working.
        'corcel_aliases' => false,
    ],

];
