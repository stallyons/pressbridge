<?php

/*
 * Profile "acf": Advanced Custom Fields (free) field groups and values on
 * posts, a category term, a user and a comment. Run by build.php after the
 * common seed, in three modes:
 *
 *   wp eval-file profiles/acf.php seed
 *   wp eval-file profiles/acf.php manifest <manifest.json>   nothing to do (see acf-manifest.php)
 *   wp eval-file profiles/acf.php normalise
 *
 * Field groups and fields are our own definitions with fixed keys
 * (group_pb_*, field_pb_*), created through ACF's public API
 * (acf_import_field_group). Values are written with update_field() and the
 * field key. Only field types of the free plugin are used. PHP 7.0 syntax.
 * All text is neutral placeholder text written for these fixtures.
 */

global $wpdb;

$pb_mode = isset($args[0]) ? $args[0] : '';

if (! function_exists('acf_import_field_group') || ! function_exists('update_field') || ! defined('ACF_VERSION')) {
    WP_CLI::error('Advanced Custom Fields is not active.');
}

$pb_fail = function ($what, $result) {
    if (is_wp_error($result) || ! $result) {
        $message = is_wp_error($result) ? $result->get_error_message() : 'no id returned';
        WP_CLI::error("Seeding {$what} failed: {$message}");
    }

    return $result;
};

$pb_date = '2026-01-01 10:00:00';

if ($pb_mode === 'seed') {
    if (defined('ACF_PRO') && ACF_PRO) {
        WP_CLI::error('This profile is for the free plugin; ACF Pro is active.');
    }

    $pb_post_id = function ($slug, $type) {
        $post = get_page_by_path($slug, OBJECT, $type);
        if (! $post) {
            WP_CLI::error("The common seed has no {$type} {$slug}.");
        }

        return (int) $post->ID;
    };
    $pb_featured = $pb_post_id('pb-post-featured', 'post');
    $pb_sticky = $pb_post_id('pb-post-sticky', 'post');
    $pb_parent_page = $pb_post_id('pb-parent-page', 'page');
    $pb_editor = (int) get_user_by('login', 'editor1')->ID;
    $pb_author = (int) get_user_by('login', 'author1')->ID;
    $pb_news = get_term_by('slug', 'pb-news', 'category');
    $pb_local = get_term_by('slug', 'pb-local-news', 'category');
    $pb_first_comment = (int) $wpdb->get_var("SELECT MIN(comment_ID) FROM {$wpdb->comments}");
    if (! $pb_news || ! $pb_local || $pb_first_comment < 1) {
        WP_CLI::error('The common seed has no pb-news / pb-local-news category or no comment.');
    }

    // 1. Attachments for the image and file fields: files generated here.
    add_filter('intermediate_image_sizes_advanced', '__return_empty_array');
    add_filter('big_image_size_threshold', '__return_false');
    require_once ABSPATH.'wp-admin/includes/image.php';
    $pb_upload = wp_upload_dir();
    wp_mkdir_p($pb_upload['basedir']);

    $pb_attach = function ($name, $title, $mime, $bytes) use ($pb_fail, $pb_upload, $pb_featured, $pb_editor, $pb_date) {
        $file = $pb_upload['basedir'].'/'.$name;
        file_put_contents($file, $bytes);
        $id = (int) $pb_fail('attachment '.$name, wp_insert_attachment([
            'post_mime_type' => $mime,
            'post_title' => $title,
            'post_name' => sanitize_title($title),
            'post_content' => '',
            'post_excerpt' => '',
            'post_status' => 'inherit',
            'post_author' => $pb_editor,
            'post_date' => $pb_date,
            'post_date_gmt' => $pb_date,
        ], $file, $pb_featured));
        wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $file));

        return $id;
    };
    // A 2x2 PNG and a short text file.
    $pb_image = $pb_attach('pb-acf-image.png', 'PB ACF Image', 'image/png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR42mOQK94HRAwQCgAiMgU9KY33VQAAAABJRU5ErkJggg=='));
    $pb_file = $pb_attach('pb-acf-file.txt', 'PB ACF File', 'text/plain', "A text file for the PressBridge ACF fixture.\n");

    // 2. Relationship target and decoy: the decoy's ID is "1" followed by
    //    the target's ID, so the target's ID is a substring of the decoy's.
    $pb_new_post = function ($slug, $title, $extra = []) use ($pb_fail, $pb_editor, $pb_date) {
        return (int) $pb_fail('post '.$slug, wp_insert_post(array_merge([
            'post_type' => 'post',
            'post_status' => 'publish',
            'post_name' => $slug,
            'post_title' => $title,
            'post_content' => '<p>A post for the relationship fields.</p>',
            'post_excerpt' => '',
            'post_author' => $pb_editor,
            'post_date' => $pb_date,
            'post_date_gmt' => $pb_date,
            'comment_status' => 'closed',
            'ping_status' => 'closed',
        ], $extra), true));
    };
    $pb_target = $pb_new_post('pb-acf-target', 'PB ACF Target');
    $pb_decoy_id = (int) ('1'.$pb_target);
    if (get_post($pb_decoy_id)) {
        WP_CLI::error("Post {$pb_decoy_id} already exists: cannot place the relationship decoy.");
    }
    $pb_decoy = $pb_new_post('pb-acf-decoy', 'PB ACF Decoy', ['import_id' => $pb_decoy_id]);
    if ($pb_decoy !== $pb_decoy_id) {
        WP_CLI::error("WordPress gave the decoy ID {$pb_decoy}, expected {$pb_decoy_id}.");
    }

    // 3. Field groups. Keys are fixed; menu_order follows the list order.
    $pb_choices = ['red' => 'PB Red', 'green' => 'PB Green', 'blue' => 'PB Blue'];
    $pb_field = function ($name, $type, $label, $settings = []) {
        return array_merge([
            'key' => 'field_'.$name,
            'label' => $label,
            'name' => $name,
            'type' => $type,
            'instructions' => '',
            'required' => 0,
        ], $settings);
    };
    $pb_groups = [
        [
            'key' => 'group_pb_post_fields',
            'title' => 'PB Post Fields',
            'location' => [[['param' => 'post_type', 'operator' => '==', 'value' => 'post']]],
            'fields' => [
                $pb_field('pb_text', 'text', 'PB Text'),
                $pb_field('pb_textarea', 'textarea', 'PB Textarea', ['new_lines' => 'br']),
                $pb_field('pb_number', 'number', 'PB Number'),
                $pb_field('pb_range', 'range', 'PB Range', ['min' => 0, 'max' => 10, 'step' => 1]),
                $pb_field('pb_email', 'email', 'PB Email'),
                $pb_field('pb_url', 'url', 'PB URL'),
                $pb_field('pb_password', 'password', 'PB Password'),
                $pb_field('pb_wysiwyg', 'wysiwyg', 'PB Wysiwyg', ['tabs' => 'all', 'toolbar' => 'basic', 'media_upload' => 0]),
                $pb_field('pb_oembed', 'oembed', 'PB oEmbed'),
                $pb_field('pb_image', 'image', 'PB Image', ['return_format' => 'array', 'preview_size' => 'medium', 'library' => 'all']),
                $pb_field('pb_file', 'file', 'PB File', ['return_format' => 'url', 'library' => 'all']),
                $pb_field('pb_select', 'select', 'PB Select', ['choices' => $pb_choices, 'multiple' => 0, 'allow_null' => 0, 'ui' => 0, 'return_format' => 'value']),
                $pb_field('pb_select_multiple', 'select', 'PB Select Multiple', ['choices' => $pb_choices, 'multiple' => 1, 'allow_null' => 0, 'ui' => 0, 'return_format' => 'array']),
                $pb_field('pb_checkbox', 'checkbox', 'PB Checkbox', ['choices' => ['one' => 'PB One', 'two' => 'PB Two', 'three' => 'PB Three'], 'layout' => 'vertical', 'return_format' => 'value']),
                $pb_field('pb_radio', 'radio', 'PB Radio', ['choices' => ['a' => 'PB Choice A', 'b' => 'PB Choice B'], 'layout' => 'vertical', 'return_format' => 'label']),
                $pb_field('pb_button_group', 'button_group', 'PB Button Group', ['choices' => ['left' => 'PB Left', 'right' => 'PB Right'], 'layout' => 'horizontal', 'return_format' => 'value']),
                $pb_field('pb_true_false', 'true_false', 'PB True False', ['default_value' => 0, 'ui' => 0]),
                $pb_field('pb_link', 'link', 'PB Link', ['return_format' => 'array']),
                $pb_field('pb_post_object', 'post_object', 'PB Post Object', ['post_type' => ['post'], 'multiple' => 0, 'allow_null' => 0, 'return_format' => 'object']),
                $pb_field('pb_page_link', 'page_link', 'PB Page Link', ['post_type' => ['page'], 'multiple' => 0, 'allow_null' => 0, 'allow_archives' => 0]),
                $pb_field('pb_relationship', 'relationship', 'PB Relationship', ['post_type' => ['post'], 'filters' => ['search'], 'return_format' => 'id']),
                $pb_field('pb_taxonomy', 'taxonomy', 'PB Taxonomy', ['taxonomy' => 'category', 'field_type' => 'multi_select', 'add_term' => 0, 'save_terms' => 0, 'load_terms' => 0, 'return_format' => 'id']),
                $pb_field('pb_user', 'user', 'PB User', ['role' => '', 'multiple' => 0, 'allow_null' => 0, 'return_format' => 'object']),
                $pb_field('pb_google_map', 'google_map', 'PB Google Map', ['center_lat' => '', 'center_lng' => '', 'zoom' => '', 'height' => '']),
                $pb_field('pb_date', 'date_picker', 'PB Date', ['display_format' => 'd/m/Y', 'return_format' => 'd/m/Y', 'first_day' => 1]),
                $pb_field('pb_date_empty', 'date_picker', 'PB Date Empty', ['display_format' => 'd/m/Y', 'return_format' => 'd/m/Y', 'first_day' => 1]),
                $pb_field('pb_time', 'time_picker', 'PB Time', ['display_format' => 'g:i a', 'return_format' => 'g:i a']),
                $pb_field('pb_datetime', 'date_time_picker', 'PB Date Time', ['display_format' => 'd/m/Y g:i a', 'return_format' => 'd/m/Y g:i a', 'first_day' => 1]),
                $pb_field('pb_datetime_empty', 'date_time_picker', 'PB Date Time Empty', ['display_format' => 'd/m/Y g:i a', 'return_format' => 'd/m/Y g:i a', 'first_day' => 1]),
                $pb_field('pb_color', 'color_picker', 'PB Color', ['enable_opacity' => 0, 'return_format' => 'string']),
                $pb_field('pb_group', 'group', 'PB Group', ['layout' => 'block', 'sub_fields' => [
                    $pb_field('pb_group_title', 'text', 'PB Group Title'),
                    $pb_field('pb_group_count', 'number', 'PB Group Count'),
                ]]),
            ],
        ],
        [
            'key' => 'group_pb_term_fields',
            'title' => 'PB Category Fields',
            'location' => [[['param' => 'taxonomy', 'operator' => '==', 'value' => 'category']]],
            'fields' => [
                $pb_field('pb_term_text', 'text', 'PB Term Text'),
                $pb_field('pb_term_color', 'color_picker', 'PB Term Color', ['enable_opacity' => 0, 'return_format' => 'string']),
                $pb_field('pb_term_image', 'image', 'PB Term Image', ['return_format' => 'id', 'preview_size' => 'medium', 'library' => 'all']),
                $pb_field('pb_term_flag', 'true_false', 'PB Term Flag', ['default_value' => 0, 'ui' => 0]),
            ],
        ],
        [
            'key' => 'group_pb_user_fields',
            'title' => 'PB User Fields',
            'location' => [[['param' => 'user_form', 'operator' => '==', 'value' => 'all']]],
            'fields' => [
                $pb_field('pb_user_text', 'text', 'PB User Text'),
                $pb_field('pb_user_select', 'select', 'PB User Select', ['choices' => $pb_choices, 'multiple' => 0, 'allow_null' => 0, 'ui' => 0, 'return_format' => 'label']),
                $pb_field('pb_user_date', 'date_picker', 'PB User Date', ['display_format' => 'd/m/Y', 'return_format' => 'Ymd', 'first_day' => 1]),
                $pb_field('pb_user_manager', 'user', 'PB User Manager', ['role' => '', 'multiple' => 0, 'allow_null' => 0, 'return_format' => 'id']),
            ],
        ],
        [
            'key' => 'group_pb_comment_fields',
            'title' => 'PB Comment Fields',
            'location' => [[['param' => 'comment', 'operator' => '==', 'value' => 'all']]],
            'fields' => [
                $pb_field('pb_comment_text', 'text', 'PB Comment Text'),
                $pb_field('pb_comment_rating', 'radio', 'PB Comment Rating', ['choices' => ['1' => 'PB One Star', '2' => 'PB Two Stars', '3' => 'PB Three Stars'], 'layout' => 'horizontal', 'return_format' => 'value']),
                $pb_field('pb_comment_email', 'email', 'PB Comment Email'),
            ],
        ],
    ];

    foreach ($pb_groups as $pb_index => $pb_group) {
        $pb_group['menu_order'] = $pb_index;
        $pb_group['active'] = true;
        $pb_group['description'] = '';
        $pb_imported = acf_import_field_group($pb_group);
        if (! is_array($pb_imported) || empty($pb_imported['ID'])) {
            WP_CLI::error('Importing field group '.$pb_group['key'].' failed.');
        }
        acf_flush_field_group_cache($pb_imported);
    }

    // Every field type of the free plugin this fixture promises.
    $pb_types = [];
    foreach (acf_get_fields('group_pb_post_fields') as $pb_defined) {
        $pb_types[] = $pb_defined['type'];
    }
    $pb_wanted_types = ['text', 'textarea', 'number', 'range', 'email', 'url', 'password', 'wysiwyg', 'oembed', 'image', 'file', 'select', 'checkbox', 'radio', 'button_group', 'true_false', 'link', 'post_object', 'page_link', 'relationship', 'taxonomy', 'user', 'google_map', 'date_picker', 'time_picker', 'date_time_picker', 'color_picker', 'group'];
    $pb_missing = array_diff($pb_wanted_types, $pb_types);
    if ($pb_missing !== []) {
        WP_CLI::error('Field types missing from group_pb_post_fields: '.implode(', ', $pb_missing));
    }
    foreach (array_unique($pb_types) as $pb_type) {
        if (! acf_get_field_type($pb_type)) {
            WP_CLI::error('ACF '.ACF_VERSION." does not register the field type {$pb_type}.");
        }
    }

    // 4. Values, by field key.
    $pb_set = function ($key, $value, $object) {
        if (! update_field($key, $value, $object)) {
            WP_CLI::error("update_field({$key}) on {$object} failed.");
        }
    };
    $pb_values = [
        'field_pb_text' => 'PB text value',
        'field_pb_textarea' => "PB first line.\nPB second line.",
        'field_pb_number' => 42,
        'field_pb_range' => 7,
        'field_pb_email' => 'acf@pressbridge.test',
        'field_pb_url' => 'https://example.com/pb-url',
        'field_pb_password' => 'pb-field-secret',
        'field_pb_wysiwyg' => '<p>PB rich text with <strong>bold</strong> words.</p>',
        'field_pb_oembed' => 'https://example.com/pb-video',
        'field_pb_image' => $pb_image,
        'field_pb_file' => $pb_file,
        'field_pb_select' => 'green',
        'field_pb_select_multiple' => ['red', 'blue'],
        'field_pb_checkbox' => ['one', 'three'],
        'field_pb_radio' => 'b',
        'field_pb_button_group' => 'left',
        'field_pb_true_false' => 1,
        'field_pb_link' => ['title' => 'PB Link Title', 'url' => 'https://example.com/pb-link', 'target' => '_blank'],
        'field_pb_post_object' => $pb_target,
        'field_pb_page_link' => $pb_parent_page,
        'field_pb_relationship' => [$pb_target, $pb_sticky],
        'field_pb_taxonomy' => [(int) $pb_news->term_id, (int) $pb_local->term_id],
        'field_pb_user' => $pb_author,
        'field_pb_google_map' => ['address' => 'PB Street 1, PB City', 'lat' => 51.5, 'lng' => -0.125, 'zoom' => 14],
        'field_pb_date' => '20260115',
        'field_pb_date_empty' => '',
        'field_pb_time' => '14:30:00',
        'field_pb_datetime' => '2026-01-15 14:30:00',
        'field_pb_datetime_empty' => '',
        'field_pb_color' => '#1e73be',
        'field_pb_group' => ['field_pb_group_title' => 'PB group title', 'field_pb_group_count' => 3],
    ];
    foreach ($pb_values as $pb_key => $pb_value) {
        $pb_set($pb_key, $pb_value, $pb_featured);
    }
    // A second post holds only the decoy in its relationship.
    $pb_set('field_pb_relationship', [$pb_decoy], $pb_sticky);

    $pb_set('field_pb_term_text', 'PB term text', 'term_'.$pb_news->term_id);
    $pb_set('field_pb_term_color', '#dd3333', 'term_'.$pb_news->term_id);
    $pb_set('field_pb_term_image', $pb_image, 'term_'.$pb_news->term_id);
    $pb_set('field_pb_term_flag', 0, 'term_'.$pb_news->term_id);

    $pb_set('field_pb_user_text', 'PB user text', 'user_'.$pb_editor);
    $pb_set('field_pb_user_select', 'blue', 'user_'.$pb_editor);
    $pb_set('field_pb_user_date', '20251231', 'user_'.$pb_editor);
    $pb_set('field_pb_user_manager', $pb_author, 'user_'.$pb_editor);

    $pb_set('field_pb_comment_text', 'PB comment text', 'comment_'.$pb_first_comment);
    $pb_set('field_pb_comment_rating', '3', 'comment_'.$pb_first_comment);
    $pb_set('field_pb_comment_email', 'commenter@pressbridge.test', 'comment_'.$pb_first_comment);

    // The relationship on the featured post holds the target and not the decoy.
    $pb_related = array_map('intval', (array) get_field('field_pb_relationship', $pb_featured, false));
    if (! in_array($pb_target, $pb_related, true) || in_array($pb_decoy, $pb_related, true)) {
        WP_CLI::error('The relationship field does not hold the target without the decoy.');
    }

    // 5. Date the attachments now as normalise.php will (base + ID
    //    minutes), so the formatted image values the manifest records
    //    match the dump.
    foreach ([$pb_image, $pb_file] as $pb_id) {
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->posts} SET post_date = DATE_ADD(%s, INTERVAL ID MINUTE), post_date_gmt = DATE_ADD(%s, INTERVAL ID MINUTE), post_modified = DATE_ADD(%s, INTERVAL ID MINUTE), post_modified_gmt = DATE_ADD(%s, INTERVAL ID MINUTE) WHERE ID = %d",
            $pb_date, $pb_date, $pb_date, $pb_date, $pb_id
        ));
        clean_post_cache($pb_id);
    }

    WP_CLI::success('Seeded the ACF fields (ACF '.ACF_VERSION.', target '.$pb_target.', decoy '.$pb_decoy.').');
} elseif ($pb_mode === 'manifest') {
    WP_CLI::success('The acf manifest is written by acf-manifest.php.');
} elseif ($pb_mode === 'normalise') {
    // ACF's site health option records when things happened (unix times):
    // fix every time stamp of this build to the fixture base time.
    $pb_base_unix = 1767261600; // 2026-01-01 10:00:00 UTC
    $pb_health = get_option('acf_site_health');
    if (is_string($pb_health) && $pb_health !== '') {
        $pb_data = json_decode($pb_health, true);
        if (! is_array($pb_data)) {
            WP_CLI::error('acf_site_health is not JSON.');
        }
        foreach ($pb_data as $pb_key => $pb_value) {
            if (is_int($pb_value) && abs($pb_value - time()) < 2 * DAY_IN_SECONDS) {
                $pb_data[$pb_key] = $pb_base_unix;
                WP_CLI::log("acf_site_health: {$pb_key} set to the base time.");
            }
        }
        update_option('acf_site_health', wp_json_encode($pb_data), false);
    }

    // Formatting the oEmbed field for the manifest made WordPress cache a
    // failed lookup (the build is offline) as an oembed_cache post: a cache
    // entry of the build, not data.
    foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'oembed_cache' ORDER BY ID") as $pb_id) {
        wp_delete_post((int) $pb_id, true);
        WP_CLI::log("Deleted the oEmbed cache post {$pb_id}.");
    }

    WP_CLI::success('Normalised the ACF data.');
} else {
    WP_CLI::error('Usage: wp eval-file profiles/acf.php seed|manifest <file>|normalise');
}
