<?php

/*
 * Profile "acf-pro", second script: the "acf_pro" manifest key and the
 * field group JSON. Run by build.php after the common manifest:
 *
 *   wp eval-file profiles/acf-pro-manifest.php manifest <manifest.json>
 *
 * (In the seed and normalise modes it does nothing; acf-pro.php does those.)
 *
 * For every top-level field of the seeded objects it records what
 * get_field() returns, formatted and unformatted ("raw"). WordPress objects
 * in formatted values are recorded as {"class": ..., "id": ...}. For the
 * pbp-block post it records, per block, the formatted values get_field()
 * returned inside the block's render callback.
 *
 * Each group_pbp_* field group is written with ACF's own JSON writer, merged
 * with its fields, to /tmp/pb-export/acf-pro/json/<key>.json (build.php
 * copies it to tests/fixtures/acf-pro/json/); ACF writes clones expanded.
 * group_pbp_clone is also written unexpanded, from the stored definitions
 * (acf_get_raw_fields(), sub-fields nested by parent), to
 * /tmp/pb-export/acf-pro/json-unexpanded/group_pbp_clone.json. PHP 7.0
 * syntax.
 */

global $wpdb;

$pb_mode = isset($args[0]) ? $args[0] : '';

if ($pb_mode === 'seed' || $pb_mode === 'normalise') {
    WP_CLI::success('Nothing to do: acf-pro.php runs the '.$pb_mode.' mode.');

    return;
}

if ($pb_mode !== 'manifest' || ! isset($args[1])) {
    WP_CLI::error('Usage: wp eval-file profiles/acf-pro-manifest.php manifest <manifest.json>');
}

if (! function_exists('acf_get_raw_fields') || ! defined('ACF_PRO') || ! ACF_PRO) {
    WP_CLI::error('ACF Pro is not active.');
}

$pb_manifest = json_decode((string) file_get_contents($args[1]), true);
if (! is_array($pb_manifest)) {
    WP_CLI::error('Could not read '.$args[1]);
}

// Formatted values: WordPress objects become {"class", "id"}.
$pb_json = function ($value) use (&$pb_json) {
    if ($value instanceof WP_Post) {
        return ['class' => 'WP_Post', 'id' => (int) $value->ID];
    }
    if ($value instanceof WP_Term) {
        return ['class' => 'WP_Term', 'id' => (int) $value->term_id];
    }
    if ($value instanceof WP_User) {
        return ['class' => 'WP_User', 'id' => (int) $value->ID];
    }
    if (is_object($value)) {
        return ['class' => get_class($value)];
    }
    if (is_array($value)) {
        foreach ($value as $key => $item) {
            $value[$key] = $pb_json($item);
        }
    }

    return $value;
};

// The post ID of a field group (acf_get_raw_fields() takes post IDs).
$pb_group_id = function ($groupKey) {
    $group = acf_get_field_group($groupKey);
    if (! $group || empty($group['ID'])) {
        WP_CLI::error("No field group {$groupKey}.");
    }

    return (int) $group['ID'];
};

// The stored top-level fields of a group (clones not expanded), by name.
$pb_top_fields = function ($groupKey) use ($pb_group_id) {
    $fields = [];
    foreach ((array) acf_get_raw_fields($pb_group_id($groupKey)) as $field) {
        $fields[$field['name']] = $field['key'];
    }
    if ($fields === []) {
        WP_CLI::error("Field group {$groupKey} has no fields.");
    }

    return $fields;
};

// get_field() for each field (name => key) on one ACF post_id.
$pb_record = function ($fields, $acfId) use ($pb_json) {
    $out = [];
    foreach ($fields as $name => $key) {
        $field = acf_get_field($key);
        $out[$name] = [
            'key' => $key,
            'type' => $field ? $field['type'] : null,
            'formatted' => $pb_json(get_field($key, $acfId)),
            'raw' => get_field($key, $acfId, false),
        ];
    }

    return $out;
};

$pb_post = function ($slug) {
    $post = get_page_by_path($slug, OBJECT, 'post');
    if (! $post) {
        WP_CLI::error("No post {$slug}.");
    }

    return $post;
};

// 1. Attachments.
$pb_attachments = [];
foreach (['image1' => 'pbp-image-1', 'image2' => 'pbp-image-2', 'text' => 'pbp-text', 'pdf' => 'pbp-pdf'] as $pb_name => $pb_slug) {
    $pb_id = (int) $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_name = %s", $pb_slug));
    if ($pb_id < 1) {
        WP_CLI::error("No attachment {$pb_slug}.");
    }
    $pb_attachments[$pb_name] = $pb_id;
}
// The deleted attachment: the gallery's ID that is not image1.
$pb_missing = array_map('intval', (array) get_post_meta($pb_post('pbp-gallery')->ID, 'pbp_gallery_missing', true));
$pb_deleted = array_values(array_diff($pb_missing, [$pb_attachments['image1']]));
if (count($pb_deleted) !== 1 || get_post($pb_deleted[0])) {
    WP_CLI::error('pbp_gallery_missing does not hold exactly one deleted attachment.');
}
$pb_attachments['deleted'] = $pb_deleted[0];

// 2. Posts.
$pb_source = ['c_text' => 'field_pbp_c_text', 'c_num' => 'field_pbp_c_num'];
$pb_post_fields = [
    'pbp-repeater' => $pb_top_fields('group_pbp_repeater'),
    'pbp-flexible' => $pb_top_fields('group_pbp_flexible'),
    // A seamless clone's fields also read by their own names.
    'pbp-clone' => $pb_top_fields('group_pbp_clone') + $pb_source,
    'pbp-clone-collision' => $pb_top_fields('group_pbp_collide') + ['c_num' => 'field_pbp_c_num'],
    'pbp-gallery' => $pb_top_fields('group_pbp_gallery'),
    'pbp-block' => [],
];
for ($pb_i = 1; $pb_i <= 20; $pb_i++) {
    $pb_post_fields[sprintf('pbp-budget-%02d', $pb_i)] = ['pbp_team' => 'field_pbp_team'];
}
$pb_posts = [];
foreach ($pb_post_fields as $pb_slug => $pb_fields) {
    $pb_id = (int) $pb_post($pb_slug)->ID;
    $pb_posts[$pb_slug] = ['id' => $pb_id, 'fields' => $pb_record($pb_fields, $pb_id)];
}

// 3. A term, a user and a comment.
$pb_news = get_term_by('slug', 'pb-news', 'category');
$pb_editor = get_user_by('login', 'editor1');
$pb_first_comment = (int) $wpdb->get_var("SELECT MIN(comment_ID) FROM {$wpdb->comments}");
$pb_objects = [
    'terms' => ['pb-news', 'term', (int) $pb_news->term_id],
    'users' => ['editor1', 'user', (int) $pb_editor->ID],
    'comments' => ['first', 'comment', $pb_first_comment],
];
$pb_by_kind = [];
foreach ($pb_objects as $pb_kind => $pb_object) {
    list($pb_name, $pb_type, $pb_id) = $pb_object;
    $pb_by_kind[$pb_kind] = [$pb_name => ['id' => $pb_id, 'fields' => $pb_record($pb_top_fields('group_pbp_'.$pb_type), $pb_type.'_'.$pb_id)]];
}

// 4. Options: every options field under each post_id.
$pb_option_fields = $pb_top_fields('group_pbp_options');
$pb_options = [];
foreach (['options', 'option', 'pbp_custom', 'pbp_sub'] as $pb_post_id) {
    $pb_options[$pb_post_id] = ['fields' => $pb_record($pb_option_fields, $pb_post_id)];
}

// 5. The block post, rendered: the mu-plugin's render callback records
//    get_field() per block.
$pb_block_post = $pb_post('pbp-block');
$GLOBALS['post'] = $pb_block_post;
setup_postdata($pb_block_post);
$GLOBALS['pb_acf_pro_block_values'] = [];
do_blocks($pb_block_post->post_content);
wp_reset_postdata();
$pb_rendered = $GLOBALS['pb_acf_pro_block_values'];
$pb_parsed = array_values(array_filter(parse_blocks($pb_block_post->post_content), function ($block) {
    return $block['blockName'] === 'acf/pbp-team';
}));
if (count($pb_rendered) !== 2 || count($pb_parsed) !== 2) {
    WP_CLI::error('pbp-block: expected 2 rendered acf/pbp-team blocks, got '.count($pb_rendered).'.');
}
$pb_blocks = [];
foreach ($pb_rendered as $pb_index => $pb_values) {
    $pb_blocks[] = ['index' => $pb_index, 'data' => $pb_parsed[$pb_index]['attrs']['data'], 'fields' => $pb_json($pb_values)];
}

// 6. Field group JSON, with ACF's writer (clones expanded).
$pb_group_keys = [
    'group_pbp_repeater', 'group_pbp_flexible', 'group_pbp_clone_src', 'group_pbp_clone', 'group_pbp_collide', 'group_pbp_gallery',
    'group_pbp_term', 'group_pbp_user', 'group_pbp_comment', 'group_pbp_options', 'group_pbp_block',
];
$pb_dir = '/tmp/pb-export/acf-pro/json';
wp_mkdir_p($pb_dir);
acf_update_setting('save_json', $pb_dir);
foreach ($pb_group_keys as $pb_key) {
    $pb_export = acf_get_field_group($pb_key);
    if (! $pb_export) {
        WP_CLI::error("No field group {$pb_key}.");
    }
    $pb_export['fields'] = acf_get_fields($pb_export);
    if (! acf_write_json_field_group($pb_export)) {
        WP_CLI::error("ACF did not write the JSON of {$pb_key}.");
    }

    // Drop the "modified" time (a build-time value) from ACF's output.
    $pb_file = $pb_dir.'/'.$pb_key.'.json';
    $pb_text = (string) file_get_contents($pb_file);
    $pb_stripped = preg_replace('/,\n    "modified": \d+(\n})/', '$1', $pb_text, -1, $pb_count);
    if ($pb_count !== 1 || strpos($pb_stripped, '"modified"') !== false) {
        WP_CLI::error("Could not remove \"modified\" from {$pb_file}.");
    }
    file_put_contents($pb_file, $pb_stripped);
}

// 7. group_pbp_clone unexpanded: the stored definitions, sub-fields nested
//    by parent (flexible sub-fields into their layout), clone lists kept.
$pb_clean = function ($field) {
    foreach (['ID', 'id', 'parent', 'menu_order', 'prefix', 'value', 'class', '_name', '_valid'] as $pb_drop) {
        unset($field[$pb_drop]);
    }

    return $field;
};
$pb_tree = function ($parentId) use (&$pb_tree, $pb_clean) {
    $out = [];
    foreach ((array) acf_get_raw_fields($parentId) as $field) {
        // Only containers have stored children (a clone's fields are not
        // stored under it).
        $children = in_array($field['type'], ['repeater', 'group', 'flexible_content'], true) ? $pb_tree((int) $field['ID']) : [];
        $field = $pb_clean($field);
        if ($field['type'] === 'flexible_content') {
            foreach ($field['layouts'] as $layoutKey => $layout) {
                $field['layouts'][$layoutKey]['sub_fields'] = array_values(array_filter($children, function ($child) use ($layout) {
                    return isset($child['parent_layout']) && $child['parent_layout'] === $layout['key'];
                }));
            }
        } elseif ($children !== [] || in_array($field['type'], ['repeater', 'group'], true)) {
            $field['sub_fields'] = $children;
        }
        $out[] = $field;
    }

    return $out;
};
$pb_unexpanded = acf_get_field_group('group_pbp_clone');
foreach (['ID', 'local', 'modified', '_valid', 'local_file'] as $pb_drop) {
    unset($pb_unexpanded[$pb_drop]);
}
$pb_unexpanded = ['key' => $pb_unexpanded['key'], 'title' => $pb_unexpanded['title'], 'fields' => $pb_tree($pb_group_id('group_pbp_clone'))] + $pb_unexpanded;
$pb_clone_types = [];
foreach ($pb_unexpanded['fields'] as $pb_field) {
    $pb_clone_types[] = $pb_field['type'];
}
if (count(array_keys($pb_clone_types, 'clone', true)) !== 3) {
    WP_CLI::error('group_pbp_clone unexpanded: expected 3 top-level clone fields, found types '.implode(', ', $pb_clone_types).'.');
}
wp_mkdir_p('/tmp/pb-export/acf-pro/json-unexpanded');
file_put_contents('/tmp/pb-export/acf-pro/json-unexpanded/group_pbp_clone.json', json_encode($pb_unexpanded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");

$pb_manifest['acf_pro'] = [
    'version' => ACF_VERSION,
    'pro' => true,
    'attachments' => $pb_attachments,
    'posts' => $pb_posts,
    'terms' => $pb_by_kind['terms'],
    'users' => $pb_by_kind['users'],
    'comments' => $pb_by_kind['comments'],
    'options' => $pb_options,
    'blocks' => ['pbp-block' => $pb_blocks],
];

if (file_put_contents($args[1], json_encode($pb_manifest)) === false) {
    WP_CLI::error('Could not write '.$args[1]);
}

WP_CLI::success('Added the acf_pro manifest and wrote '.count($pb_group_keys).' field group JSON files and 1 unexpanded clone group.');
