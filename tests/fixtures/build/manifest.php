<?php

/*
 * Writes the facts tests assert against, measured from the built site.
 * Run by build.php:  wp eval-file manifest.php <output.json>
 *
 * PHP 7.0 syntax: it runs on every builder image. build.php sorts the keys.
 */

global $wp_version, $wpdb;

if (! isset($args[0])) {
    WP_CLI::error('Usage: wp eval-file manifest.php <output.json>');
}

$pb_features = [];
if (version_compare($wp_version, '5.0', '>=')) {
    $pb_features[] = 'blocks';
}
if (version_compare($wp_version, '5.6', '>=')) {
    $pb_features[] = 'application_passwords';
}

$pb_users = [];
foreach (get_users(['orderby' => 'ID', 'order' => 'ASC']) as $pb_user) {
    $pb_users[$pb_user->user_login] = [
        'id' => (int) $pb_user->ID,
        'roles' => array_values($pb_user->roles),
        'password' => 'pb-'.$pb_user->user_login.'-pass',
    ];
}

$pb_posts = [];
$pb_rows = $wpdb->get_results("SELECT ID, post_name, post_type, post_status FROM {$wpdb->posts} WHERE post_type NOT IN ('revision', 'nav_menu_item', 'attachment') ORDER BY ID");
foreach ($pb_rows as $pb_row) {
    $pb_posts[$pb_row->post_name] = ['id' => (int) $pb_row->ID, 'type' => $pb_row->post_type, 'status' => $pb_row->post_status];
}

$pb_counts = [];
foreach ($wpdb->get_results("SELECT post_type, post_status, COUNT(*) AS n FROM {$wpdb->posts} GROUP BY post_type, post_status") as $pb_row) {
    $pb_counts[$pb_row->post_type][$pb_row->post_status] = (int) $pb_row->n;
}

$pb_terms = [];
$pb_rows = $wpdb->get_results("SELECT t.term_id, t.slug, tt.term_taxonomy_id, tt.taxonomy, tt.parent FROM {$wpdb->terms} t JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id ORDER BY tt.term_taxonomy_id");
foreach ($pb_rows as $pb_row) {
    $pb_terms[$pb_row->taxonomy.'/'.$pb_row->slug] = [
        'term_id' => (int) $pb_row->term_id,
        'term_taxonomy_id' => (int) $pb_row->term_taxonomy_id,
        'parent' => (int) $pb_row->parent,
    ];
}

$pb_menus = [];
foreach (wp_get_nav_menus() as $pb_menu) {
    $pb_items = [];
    foreach ((array) wp_get_nav_menu_items($pb_menu->term_id) as $pb_item) {
        $pb_items[] = [
            'id' => (int) $pb_item->ID,
            'title' => $pb_item->title,
            'type' => $pb_item->type,
            'object' => $pb_item->object,
            'object_id' => (int) $pb_item->object_id,
            'parent' => (int) $pb_item->menu_item_parent,
            'order' => (int) $pb_item->menu_order,
            'url' => $pb_item->url,
            'status' => $pb_item->post_status,
        ];
        if (isset($pb_item->_invalid)) {
            $pb_items[count($pb_items) - 1]['invalid'] = (bool) $pb_item->_invalid;
        }
    }
    // Every item row of the menu, whatever its status or target, read from
    // the tables: the rows WordPress left out of "items" are the difference.
    $pb_all_items = [];
    $pb_rows = $wpdb->get_results($wpdb->prepare(
        "SELECT p.ID, p.post_status, p.post_title, p.menu_order FROM {$wpdb->posts} p JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID WHERE r.term_taxonomy_id = %d AND p.post_type = 'nav_menu_item' ORDER BY p.menu_order, p.ID",
        (int) $pb_menu->term_taxonomy_id
    ));
    foreach ($pb_rows as $pb_row) {
        $pb_all_items[] = [
            'id' => (int) $pb_row->ID,
            'status' => $pb_row->post_status,
            'parent' => (int) get_post_meta($pb_row->ID, '_menu_item_menu_item_parent', true),
            'order' => (int) $pb_row->menu_order,
            'type' => (string) get_post_meta($pb_row->ID, '_menu_item_type', true),
            'object' => (string) get_post_meta($pb_row->ID, '_menu_item_object', true),
            'object_id' => (int) get_post_meta($pb_row->ID, '_menu_item_object_id', true),
            'title' => $pb_row->post_title,
        ];
    }
    $pb_menus[$pb_menu->name] = ['term_id' => (int) $pb_menu->term_id, 'items' => $pb_items, 'all_items' => $pb_all_items];
}

$pb_menu_locations = (object) array_map('intval', (array) get_theme_mod('nav_menu_locations', []));

$pb_options = [];
foreach (['pb_scalar_option', 'pb_array_option'] as $pb_name) {
    $pb_options[$pb_name] = get_option($pb_name);
}

$pb_attachments = [];
foreach ($wpdb->get_results("SELECT ID, post_name FROM {$wpdb->posts} WHERE post_type = 'attachment' ORDER BY ID") as $pb_row) {
    $pb_attachments[$pb_row->post_name] = (int) $pb_row->ID;
}

// The seeded application password (5.6+); an empty object before 5.6.
$pb_app_passwords = new stdClass();
if (class_exists('WP_Application_Passwords')) {
    $pb_app_passwords = [];
    foreach (get_users(['orderby' => 'ID', 'order' => 'ASC']) as $pb_user) {
        foreach ((array) WP_Application_Passwords::get_user_application_passwords($pb_user->ID) as $pb_item) {
            if (isset($pb_item['name']) && $pb_item['name'] === 'PressBridge fixture') {
                $pb_app_passwords[$pb_user->user_login][] = [
                    'name' => $pb_item['name'],
                    'uuid' => $pb_item['uuid'],
                    'password' => 'PBfixtureAppPassword0001',
                ];
            }
        }
    }
    if ($pb_app_passwords === []) {
        WP_CLI::error('The seeded application password is missing.');
    }
}

$pb_manifest = [
    'wordpress' => $wp_version,
    'php' => PHP_VERSION,
    'wp_cli' => WP_CLI_VERSION,
    'prefix' => $wpdb->prefix,
    'features' => $pb_features,
    'users' => $pb_users,
    'posts' => $pb_posts,
    'counts' => ['posts_by_type_status' => $pb_counts],
    'terms' => $pb_terms,
    'menus' => $pb_menus,
    'menu_locations' => $pb_menu_locations,
    'options' => $pb_options,
    'attachments' => $pb_attachments,
    'application_passwords' => $pb_app_passwords,
];

if (file_put_contents($args[0], json_encode($pb_manifest)) === false) {
    WP_CLI::error('Could not write '.$args[0]);
}

WP_CLI::success('Manifest written.');
