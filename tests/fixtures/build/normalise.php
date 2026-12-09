<?php

/*
 * Makes the fixture data stable between builds: fixed dates, no transients,
 * no edit locks, an empty cron schedule and no other volatile options.
 * Run by build.php as the last step that loads WordPress:
 *   wp eval-file normalise.php
 *
 * PHP 7.0 syntax: it runs on every builder image.
 */

global $wpdb;

$pb_base = '2026-01-01 10:00:00';
$pb_base_unix = 1767261600; // 2026-01-01 10:00:00 UTC

// Runs one statement; any database error stops the build.
$pb_query = function ($sql) use ($wpdb) {
    if ($wpdb->query($sql) === false || $wpdb->last_error !== '') {
        WP_CLI::error('Normalising failed: '.$wpdb->last_error);
    }
};

// Dates: posts at the base date plus one minute per id, comments a day
// later, users a day earlier. Scheduled posts sit ten years after the base.
// The site runs on UTC, so local and GMT dates are equal.
$pb_query($wpdb->prepare(
    "UPDATE {$wpdb->posts} SET post_date = DATE_ADD(%s, INTERVAL ID MINUTE), post_date_gmt = DATE_ADD(%s, INTERVAL ID MINUTE), post_modified = DATE_ADD(%s, INTERVAL ID MINUTE), post_modified_gmt = DATE_ADD(%s, INTERVAL ID MINUTE)",
    $pb_base, $pb_base, $pb_base, $pb_base
));
$pb_query("UPDATE {$wpdb->posts} SET post_date = '2036-01-01 10:00:00', post_date_gmt = '2036-01-01 10:00:00', post_modified = '2036-01-01 10:00:00', post_modified_gmt = '2036-01-01 10:00:00' WHERE post_status = 'future'");
$pb_query($wpdb->prepare(
    "UPDATE {$wpdb->comments} SET comment_date = DATE_ADD(%s, INTERVAL (1440 + comment_ID) MINUTE), comment_date_gmt = DATE_ADD(%s, INTERVAL (1440 + comment_ID) MINUTE)",
    $pb_base, $pb_base
));
$pb_query($wpdb->prepare(
    "UPDATE {$wpdb->users} SET user_registered = DATE_ADD(%s, INTERVAL ID MINUTE)",
    '2025-12-31 10:00:00'
));

// Meta that records when something happened or who is editing.
$pb_query("DELETE FROM {$wpdb->postmeta} WHERE meta_key IN ('_edit_lock', '_edit_last')");
$pb_query($wpdb->prepare("UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_key = '_wp_trash_meta_time'", (string) $pb_base_unix));
$pb_query($wpdb->prepare("UPDATE {$wpdb->commentmeta} SET meta_value = %s WHERE meta_key = '_wp_trash_meta_time'", (string) $pb_base_unix));
$pb_query("DELETE FROM {$wpdb->usermeta} WHERE meta_key IN ('session_tokens') OR meta_key LIKE '%dashboard_quick_press_last_post_id'");

// Volatile options.
$pb_query($wpdb->prepare(
    "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name IN ('recently_activated', 'db_upgraded')",
    $wpdb->esc_like('_transient_').'%',
    $wpdb->esc_like('_site_transient_').'%'
));
if (is_multisite()) {
    // On a network, site transients live in the network options table.
    $pb_query($wpdb->prepare(
        "DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
        $wpdb->esc_like('_site_transient_').'%'
    ));
}
$pb_query($wpdb->prepare(
    "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = 'cron'",
    serialize(['version' => 2])
));
$pb_query($wpdb->prepare(
    "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = 'admin_email_lifespan'",
    (string) $pb_base_unix
));

// Application passwords (5.6+): keep WordPress's item structure and stored
// hash; fix the creation time and clear usage data.
// (The fixed password hash and uuid are set in seed.php: the manifest runs before this script.)
foreach ($wpdb->get_col("SELECT user_id FROM {$wpdb->usermeta} WHERE meta_key = '_application_passwords'") as $pb_user_id) {
    $pb_items = get_user_meta((int) $pb_user_id, '_application_passwords', true);
    if (! is_array($pb_items)) {
        continue;
    }
    foreach ($pb_items as $pb_index => $pb_item) {
        if (! is_array($pb_item)) {
            continue;
        }
        foreach (['created' => $pb_base_unix + 3600, 'last_used' => null, 'last_ip' => null] as $pb_key => $pb_value) {
            if (array_key_exists($pb_key, $pb_item)) {
                $pb_items[$pb_index][$pb_key] = $pb_value;
            }
        }
    }
    update_user_meta((int) $pb_user_id, '_application_passwords', $pb_items);
}

wp_cache_flush();

WP_CLI::success('Normalised the fixture data.');
