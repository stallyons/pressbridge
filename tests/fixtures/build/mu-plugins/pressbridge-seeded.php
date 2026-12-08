<?php

/*
 * Must-use plugin present only while the seed scripts run. It records the
 * posts, comments and terms they insert, as table name => ids, in
 * /tmp/pb-seeded.json, for the build's long-text check. It writes nothing to
 * the database. A seed script sets $GLOBALS['pb_seeded_paused'] = true while
 * WordPress itself writes rows (for example a new site's sample content).
 *
 * PHP 7.0 syntax: it runs on every builder image.
 */

$GLOBALS['pb_seeded_rows'] = [];

function pb_seeded_record($table, $id)
{
    if (empty($GLOBALS['pb_seeded_paused'])) {
        $GLOBALS['pb_seeded_rows'][$table][] = (int) $id;
    }
}

add_action('wp_insert_post', function ($id, $post, $update) {
    global $wpdb;

    if (! $update) {
        pb_seeded_record($wpdb->posts, $id);
    }
}, 10, 3);

add_action('wp_insert_comment', function ($id) {
    global $wpdb;

    pb_seeded_record($wpdb->comments, $id);
});

add_action('created_term', function ($term_id, $term_taxonomy_id) {
    global $wpdb;

    pb_seeded_record($wpdb->term_taxonomy, $term_taxonomy_id);
}, 10, 2);

register_shutdown_function(function () {
    if ($GLOBALS['pb_seeded_rows'] === []) {
        return;
    }

    $file = '/tmp/pb-seeded.json';
    $rows = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    $rows = is_array($rows) ? $rows : [];

    foreach ($GLOBALS['pb_seeded_rows'] as $table => $ids) {
        $rows[$table] = array_values(array_unique(array_merge(isset($rows[$table]) ? $rows[$table] : [], $ids)));
    }

    file_put_contents($file, json_encode($rows));
});
