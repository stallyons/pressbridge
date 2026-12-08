<?php

/*
 * Profile "acf", second script: the "acf" manifest key and the field group
 * JSON. Run by build.php after the common manifest:
 *
 *   wp eval-file profiles/acf-manifest.php manifest <manifest.json>
 *
 * (In the seed and normalise modes it does nothing; acf.php does those.)
 *
 * The manifest records, for every ACF field stored on a post, category
 * term, user or comment, the value get_field() returns with formatting off
 * (the raw saved value) and with formatting on. Formatted WordPress objects
 * are recorded as {"class": ..., "id": ...}.
 *
 * Each group_pb_* field group is written with ACF's own JSON writer, merged
 * with its fields, to /tmp/pb-export/acf/json/<key>.json (build.php copies
 * it to tests/fixtures/acf/json/). The "modified" time is removed. PHP 7.0
 * syntax.
 */

global $wpdb;

$pb_mode = isset($args[0]) ? $args[0] : '';

if ($pb_mode === 'seed' || $pb_mode === 'normalise') {
    WP_CLI::success('Nothing to do: acf.php runs the '.$pb_mode.' mode.');

    return;
}

if ($pb_mode !== 'manifest' || ! isset($args[1])) {
    WP_CLI::error('Usage: wp eval-file profiles/acf-manifest.php manifest <manifest.json>');
}

if (! function_exists('acf_get_field_groups') || ! defined('ACF_VERSION')) {
    WP_CLI::error('Advanced Custom Fields is not active.');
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

// 1. Field groups: ours only, in ACF's order.
$pb_groups = [];
$pb_fields_by_kind = ['post' => [], 'term' => [], 'user' => [], 'comment' => []];
$pb_kind_of = ['post_type' => 'post', 'taxonomy' => 'term', 'user_form' => 'user', 'comment' => 'comment'];
$pb_describe = function ($fields) use (&$pb_describe) {
    $out = [];
    foreach ($fields as $field) {
        $out[$field['name']] = ['key' => $field['key'], 'type' => $field['type']];
        if (! empty($field['sub_fields'])) {
            $out[$field['name']]['sub_fields'] = $pb_describe($field['sub_fields']);
        }
    }

    return $out;
};

foreach (acf_get_field_groups() as $pb_group) {
    if (strpos($pb_group['key'], 'group_pb_') !== 0) {
        continue;
    }

    $pb_rules = [];
    $pb_kinds = [];
    foreach ($pb_group['location'] as $pb_or) {
        $pb_and = [];
        foreach ($pb_or as $pb_rule) {
            $pb_and[] = $pb_rule['param'].' '.$pb_rule['operator'].' '.$pb_rule['value'];
            if (isset($pb_kind_of[$pb_rule['param']])) {
                $pb_kinds[] = $pb_kind_of[$pb_rule['param']];
            }
        }
        $pb_rules[] = implode(' and ', $pb_and);
    }

    $pb_fields = acf_get_fields($pb_group);
    if (empty($pb_fields) || count(array_unique($pb_kinds)) !== 1) {
        WP_CLI::error("Field group {$pb_group['key']} has no fields or no single object kind.");
    }

    $pb_groups[$pb_group['key']] = [
        'title' => $pb_group['title'],
        'location' => implode(' or ', $pb_rules),
        'object' => $pb_kinds[0],
        'fields' => $pb_describe($pb_fields),
    ];
    foreach ($pb_fields as $pb_field) {
        $pb_fields_by_kind[$pb_kinds[0]][] = $pb_field;
    }

    // ACF's JSON writer, with the group's fields, as ACF saves Local JSON.
    $pb_dir = '/tmp/pb-export/acf/json';
    wp_mkdir_p($pb_dir);
    acf_update_setting('save_json', $pb_dir);
    $pb_export = acf_get_field_group($pb_group['key']);
    $pb_export['fields'] = acf_get_fields($pb_export);
    if (! acf_write_json_field_group($pb_export)) {
        WP_CLI::error("ACF did not write the JSON of {$pb_group['key']}.");
    }

    // Drop the "modified" time (a build-time value) from ACF's output.
    $pb_file = $pb_dir.'/'.$pb_group['key'].'.json';
    $pb_text = (string) file_get_contents($pb_file);
    $pb_stripped = preg_replace('/,\n    "modified": \d+(\n})/', '$1', $pb_text, -1, $pb_count);
    if ($pb_count !== 1 || strpos($pb_stripped, '"modified"') !== false) {
        WP_CLI::error("Could not remove \"modified\" from {$pb_file}.");
    }
    file_put_contents($pb_file, $pb_stripped);
}

$pb_expected = ['group_pb_comment_fields', 'group_pb_post_fields', 'group_pb_term_fields', 'group_pb_user_fields'];
$pb_have = array_keys($pb_groups);
sort($pb_have);
if ($pb_have !== $pb_expected) {
    WP_CLI::error('Unexpected field groups: '.implode(', ', $pb_have));
}

// 2. Objects holding ACF values: every meta row whose value is one of our
//    field keys is a reference row "_<name>".
$pb_tables = [
    'post' => [$wpdb->postmeta, 'post_id'],
    'term' => [$wpdb->termmeta, 'term_id'],
    'user' => [$wpdb->usermeta, 'user_id'],
    'comment' => [$wpdb->commentmeta, 'comment_id'],
];
$pb_comment_ids = array_map('intval', $wpdb->get_col("SELECT comment_ID FROM {$wpdb->comments} ORDER BY comment_ID"));
$pb_objects = [];

foreach ($pb_tables as $pb_kind => $pb_table) {
    $pb_ids = array_map('intval', $wpdb->get_col("SELECT DISTINCT {$pb_table[1]} FROM {$pb_table[0]} WHERE meta_value LIKE 'field\\_pb\\_%' ORDER BY {$pb_table[1]}"));

    foreach ($pb_ids as $pb_id) {
        if ($pb_kind === 'post') {
            $pb_name = 'post:'.get_post_field('post_name', $pb_id);
            $pb_acf_id = $pb_id;
        } elseif ($pb_kind === 'term') {
            $pb_term = get_term($pb_id);
            $pb_name = 'term:'.$pb_term->taxonomy.'/'.$pb_term->slug;
            $pb_acf_id = 'term_'.$pb_id;
        } elseif ($pb_kind === 'user') {
            $pb_name = 'user:'.get_userdata($pb_id)->user_login;
            $pb_acf_id = 'user_'.$pb_id;
        } else {
            $pb_name = 'comment:'.(array_search($pb_id, $pb_comment_ids, true) + 1);
            $pb_acf_id = 'comment_'.$pb_id;
        }

        $pb_values = [];
        foreach ($pb_fields_by_kind[$pb_kind] as $pb_field) {
            if (! metadata_exists($pb_kind, $pb_id, '_'.$pb_field['name'])) {
                continue;
            }
            $pb_values[$pb_field['name']] = [
                'key' => $pb_field['key'],
                'type' => $pb_field['type'],
                'raw' => get_field($pb_field['key'], $pb_acf_id, false),
                'formatted' => $pb_json(get_field($pb_field['key'], $pb_acf_id)),
            ];
        }

        if ($pb_values === []) {
            WP_CLI::error("{$pb_name} has a field reference but no field of its kind.");
        }
        $pb_objects[$pb_name] = $pb_values;
    }
}

foreach (['post:pb-post-featured', 'post:pb-post-sticky', 'term:category/pb-news', 'user:editor1', 'comment:1'] as $pb_name) {
    if (! isset($pb_objects[$pb_name])) {
        WP_CLI::error("No ACF values recorded for {$pb_name}.");
    }
}

// 3. Relationship target and decoy (the decoy's ID is "1" + the target's).
$pb_target = get_page_by_path('pb-acf-target', OBJECT, 'post');
$pb_decoy = get_page_by_path('pb-acf-decoy', OBJECT, 'post');
if (! $pb_target || ! $pb_decoy || (string) $pb_decoy->ID !== '1'.$pb_target->ID) {
    WP_CLI::error('The relationship target and decoy are missing or misnumbered.');
}

$pb_manifest['acf'] = [
    'version' => ACF_VERSION,
    'pro' => defined('ACF_PRO') && ACF_PRO,
    'field_groups' => $pb_groups,
    'objects' => $pb_objects,
    'relationship_target' => (int) $pb_target->ID,
    'relationship_decoy' => (int) $pb_decoy->ID,
];

if (file_put_contents($args[1], json_encode($pb_manifest)) === false) {
    WP_CLI::error('Could not write '.$args[1]);
}

WP_CLI::success('Added the acf manifest and wrote '.count($pb_groups).' field group JSON files.');
