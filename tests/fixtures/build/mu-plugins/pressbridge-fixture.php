<?php

/*
 * Must-use plugin installed only while a test fixture is built.
 * It registers the custom post type "book" and the hierarchical taxonomy
 * "genre".
 *
 * On a profile build with plugins (none are active on a branch build), it
 * also keeps the build offline and quiet:
 *   - outgoing HTTP is refused, except the wordpress.org plugin API and
 *     downloads that `wp plugin install` uses;
 *   - no mail is sent;
 *   - WooCommerce's marketplace suggestions and remote admin features
 *     (remote inbox, extension and payment suggestions, shipping banner)
 *     are switched off through its documented filters.
 *
 * PHP 7.0 syntax: it runs on every builder image.
 */

add_action('init', function () {
    register_post_type('book', [
        'label' => 'Books',
        'public' => true,
        'has_archive' => true,
        'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'revisions'],
    ]);

    register_taxonomy('genre', ['book', 'post'], [
        'label' => 'Genres',
        'public' => true,
        'hierarchical' => true,
    ]);
});

function pb_fixture_has_plugins()
{
    $active = get_option('active_plugins');

    if (! empty($active)) {
        return true;
    }

    return is_multisite() && get_site_option('active_sitewide_plugins');
}

add_filter('pre_http_request', function ($pre, $args, $url) {
    if ($pre !== false || ! pb_fixture_has_plugins()) {
        return $pre;
    }

    $host = (string) parse_url($url, PHP_URL_HOST);
    $path = (string) parse_url($url, PHP_URL_PATH);

    if ($host === 'downloads.wordpress.org' || ($host === 'api.wordpress.org' && strpos($path, '/plugins/info/') === 0)) {
        return $pre;
    }

    return new WP_Error('pb_offline', 'Fixture build: outgoing HTTP to '.$host.' is disabled.');
}, 10, 3);

add_filter('pre_wp_mail', function ($pre) {
    return pb_fixture_has_plugins() ? false : $pre;
});

add_filter('woocommerce_mail_callback', function () {
    return '__return_true';
});

add_filter('woocommerce_allow_marketplace_suggestions', '__return_false');

add_filter('woocommerce_admin_features', function ($features) {
    return array_values(array_diff((array) $features, [
        'remote-inbox-notifications',
        'remote-free-extensions',
        'payment-gateway-suggestions',
        'shipping-label-banner',
    ]));
});
