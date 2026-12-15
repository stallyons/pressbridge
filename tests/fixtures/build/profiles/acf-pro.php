<?php

/*
 * Profile "acf-pro": ACF Pro field types (repeater, flexible content,
 * clone, gallery), options pages and an ACF block, on posts, a category
 * term, a user, a comment and the options table. Run by build.php after the
 * common seed, in three modes:
 *
 *   wp eval-file profiles/acf-pro.php seed
 *   wp eval-file profiles/acf-pro.php manifest <manifest.json>   nothing to do (see acf-pro-manifest.php)
 *   wp eval-file profiles/acf-pro.php normalise
 *
 * Field groups and fields are our own definitions with fixed keys
 * (group_pbp_*, field_pbp_*, layout_pbp_*), created through ACF's public
 * API (acf_import_field_group). Values are written with update_field() and
 * field keys; a clone's values are keyed by the keys ACF gives its fields at
 * runtime, read from acf_get_field(). The block is saved with
 * wp_insert_post(). Every write is checked against the stored rows. PHP 7.0
 * syntax. All text is neutral placeholder text written for these fixtures.
 */

global $wpdb;

$pb_mode = isset($args[0]) ? $args[0] : '';

if (! function_exists('acf_import_field_group') || ! function_exists('update_field') || ! defined('ACF_VERSION')) {
    WP_CLI::error('Advanced Custom Fields is not active.');
}

$pb_date = '2026-01-01 10:00:00';

if ($pb_mode === 'seed') {
    if (! defined('ACF_PRO') || ! ACF_PRO) {
        WP_CLI::error('This profile needs ACF Pro; the free plugin is active.');
    }

    $pb_fail = function ($what, $result) {
        if (is_wp_error($result) || ! $result) {
            $message = is_wp_error($result) ? $result->get_error_message() : 'no id returned';
            WP_CLI::error("Seeding {$what} failed: {$message}");
        }

        return $result;
    };

    $pb_editor = (int) get_user_by('login', 'editor1')->ID;
    $pb_news = get_term_by('slug', 'pb-news', 'category');
    $pb_first_comment = (int) $wpdb->get_var("SELECT MIN(comment_ID) FROM {$wpdb->comments}");
    if ($pb_editor < 1 || ! $pb_news || $pb_first_comment < 1) {
        WP_CLI::error('The common seed has no editor1 user, pb-news category or comment.');
    }
    $pb_news_id = (int) $pb_news->term_id;

    // 1. Attachments: two images, a text file and a PDF (files generated
    //    here), plus one that is deleted after a gallery saves its ID.
    add_filter('intermediate_image_sizes_advanced', '__return_empty_array');
    add_filter('fallback_intermediate_image_sizes', '__return_empty_array');
    add_filter('big_image_size_threshold', '__return_false');
    require_once ABSPATH.'wp-admin/includes/image.php';
    $pb_upload = wp_upload_dir();
    wp_mkdir_p($pb_upload['basedir']);

    $pb_attach = function ($name, $slug, $title, $mime, $bytes) use ($pb_fail, $pb_upload, $pb_editor, $pb_date) {
        $file = $pb_upload['basedir'].'/'.$name;
        file_put_contents($file, $bytes);
        $id = (int) $pb_fail('attachment '.$name, wp_insert_attachment([
            'post_mime_type' => $mime,
            'post_title' => $title,
            'post_name' => $slug,
            'post_content' => '',
            'post_excerpt' => '',
            'post_status' => 'inherit',
            'post_author' => $pb_editor,
            'post_date' => $pb_date,
            'post_date_gmt' => $pb_date,
        ], $file, 0));
        wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $file));

        return $id;
    };
    // 2x2 PNGs, a short text file and a one-page PDF.
    $pb_png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAIAAAD91JpzAAAAEElEQVR42mOQK94HRAwQCgAiMgU9KY33VQAAAABJRU5ErkJggg==');
    $pb_pdf = "%PDF-1.4\n1 0 obj <</Type /Catalog /Pages 2 0 R>> endobj\n2 0 obj <</Type /Pages /Kids [3 0 R] /Count 1>> endobj\n3 0 obj <</Type /Page /Parent 2 0 R /MediaBox [0 0 72 72]>> endobj\ntrailer <</Root 1 0 R>>\n%%EOF\n";
    $pb_image1 = $pb_attach('pbp-image-1.png', 'pbp-image-1', 'PBP Image 1', 'image/png', $pb_png);
    $pb_image2 = $pb_attach('pbp-image-2.png', 'pbp-image-2', 'PBP Image 2', 'image/png', $pb_png);
    $pb_text = $pb_attach('pbp-text.txt', 'pbp-text', 'PBP Text', 'text/plain', "A text file for the PressBridge ACF Pro fixture.\n");
    $pb_pdf_id = $pb_attach('pbp-file.pdf', 'pbp-pdf', 'PBP PDF', 'application/pdf', $pb_pdf);
    $pb_deleted = $pb_attach('pbp-deleted.png', 'pbp-deleted', 'PBP Deleted', 'image/png', $pb_png);

    // 2. Posts.
    $pb_new_post = function ($slug, $title, $content = '<p>A post for the ACF Pro fields.</p>') use ($pb_fail, $pb_editor, $pb_date) {
        return (int) $pb_fail('post '.$slug, wp_insert_post(wp_slash([
            'post_type' => 'post',
            'post_status' => 'publish',
            'post_name' => $slug,
            'post_title' => $title,
            'post_content' => $content,
            'post_excerpt' => '',
            'post_author' => $pb_editor,
            'post_date' => $pb_date,
            'post_date_gmt' => $pb_date,
            'comment_status' => 'closed',
            'ping_status' => 'closed',
        ]), true));
    };
    $pb_target = $pb_new_post('pb-acf-target', 'PB ACF Target', '<p>A post for the relationship fields.</p>');

    // 3. Field groups. Keys are fixed; menu_order follows the list order.
    $pb_field = function ($key, $name, $type, $settings = []) {
        return array_merge([
            'key' => 'field_pbp_'.$key,
            'label' => 'PB '.$name,
            'name' => $name,
            'type' => $type,
            'instructions' => '',
            'required' => 0,
        ], $settings);
    };
    $pb_repeater = function ($key, $name, $subFields, $settings = []) use ($pb_field) {
        return $pb_field($key, $name, 'repeater', array_merge([
            'layout' => 'table',
            'min' => 0,
            'max' => 0,
            'collapsed' => '',
            'button_label' => '',
            'pagination' => 0,
            'rows_per_page' => 20,
            'sub_fields' => $subFields,
        ], $settings));
    };
    // $layouts: layout name => sub-fields; layout keys are layout_pbp_<prefix><name>.
    $pb_flexible = function ($key, $name, $layoutPrefix, $layouts) use ($pb_field) {
        $list = [];
        foreach ($layouts as $layoutName => $subFields) {
            $layoutKey = 'layout_pbp_'.$layoutPrefix.$layoutName;
            $list[$layoutKey] = [
                'key' => $layoutKey,
                'name' => $layoutName,
                'label' => 'PB '.$layoutName,
                'display' => 'block',
                'min' => '',
                'max' => '',
                'sub_fields' => $subFields,
            ];
        }

        return $pb_field($key, $name, 'flexible_content', ['layouts' => $list, 'min' => '', 'max' => '', 'button_label' => '']);
    };
    $pb_clone = function ($key, $name, $clone, $display, $prefix) use ($pb_field) {
        return $pb_field($key, $name, 'clone', [
            'clone' => $clone,
            'display' => $display,
            'layout' => 'block',
            'prefix_label' => $prefix,
            'prefix_name' => $prefix,
        ]);
    };
    $pb_image = function ($key, $name) use ($pb_field) {
        return $pb_field($key, $name, 'image', ['return_format' => 'id', 'preview_size' => 'medium', 'library' => 'all']);
    };
    $pb_gallery = function ($key, $name) use ($pb_field) {
        return $pb_field($key, $name, 'gallery', ['return_format' => 'id', 'preview_size' => 'medium', 'library' => 'all', 'insert' => 'append', 'mime_types' => '', 'min' => '', 'max' => '']);
    };
    $pb_text_field = function ($key, $name) use ($pb_field) {
        return $pb_field($key, $name, 'text');
    };
    $pb_on_posts = [[['param' => 'post_type', 'operator' => '==', 'value' => 'post']]];

    $pb_groups = [
        [
            'key' => 'group_pbp_repeater',
            'title' => 'PBP Repeater',
            'location' => $pb_on_posts,
            'fields' => [
                $pb_repeater('team', 'pbp_team', [
                    $pb_text_field('team_name', 'name'),
                    $pb_image('team_photo', 'photo'),
                    $pb_field('team_links', 'links', 'relationship', ['post_type' => ['post'], 'filters' => ['search'], 'return_format' => 'object']),
                    $pb_field('team_tags', 'tags', 'taxonomy', ['taxonomy' => 'category', 'field_type' => 'checkbox', 'add_term' => 0, 'save_terms' => 0, 'load_terms' => 0, 'return_format' => 'object']),
                    $pb_repeater('team_skills', 'skills', [$pb_text_field('team_skills_label', 'label')]),
                    $pb_field('team_meta', 'meta', 'group', ['layout' => 'block', 'sub_fields' => [$pb_text_field('team_meta_note', 'note')]]),
                ]),
                $pb_repeater('rep_empty', 'pbp_rep_empty', [$pb_text_field('rep_empty_t', 't')]),
                $pb_repeater('rep_never', 'pbp_rep_never', [$pb_text_field('rep_never_t', 't')]),
                $pb_repeater('rep_shrink', 'pbp_rep_shrink', [$pb_text_field('rep_shrink_t', 't')]),
                $pb_repeater('rep_paged', 'pbp_rep_paged', [$pb_text_field('rep_paged_t', 't')], ['pagination' => 1, 'rows_per_page' => 2]),
                $pb_field('box', 'pbp_box', 'group', ['layout' => 'block', 'sub_fields' => [
                    $pb_repeater('box_items', 'items', [$pb_text_field('box_items_t', 't')]),
                ]]),
            ],
        ],
        [
            'key' => 'group_pbp_flexible',
            'title' => 'PBP Flexible',
            'location' => $pb_on_posts,
            'fields' => [
                $pb_flexible('sections', 'pbp_sections', '', [
                    'hero' => [$pb_text_field('sections_hero_heading', 'heading'), $pb_image('sections_hero_bg', 'bg')],
                    'list' => [$pb_repeater('sections_list_entries', 'entries', [$pb_text_field('sections_list_entries_text', 'text')])],
                    'nested' => [$pb_flexible('sections_nested_inner', 'inner', '', [
                        'quote' => [$pb_text_field('sections_nested_inner_quote_q', 'q')],
                    ])],
                    'legacy' => [$pb_text_field('sections_legacy_old', 'old')],
                ]),
                $pb_flexible('flex_empty', 'pbp_flex_empty', 'flex_empty_', ['a' => [$pb_text_field('flex_empty_a_t', 't')]]),
            ],
        ],
        [
            'key' => 'group_pbp_clone_src',
            'title' => 'PBP Clone Source',
            'active' => 0,
            'location' => $pb_on_posts,
            'fields' => [
                $pb_text_field('c_text', 'c_text'),
                $pb_field('c_num', 'c_num', 'number'),
            ],
        ],
        [
            'key' => 'group_pbp_clone',
            'title' => 'PBP Clone',
            'location' => $pb_on_posts,
            'fields' => [
                $pb_clone('seo', 'pbp_seo', ['group_pbp_clone_src'], 'seamless', 0),
                $pb_clone('seo_pfx', 'pbp_seo_pfx', ['field_pbp_c_text'], 'seamless', 1),
                $pb_clone('card', 'pbp_card', ['group_pbp_clone_src'], 'group', 1),
                $pb_repeater('rows', 'pbp_rows', [
                    $pb_clone('rows_rc', 'rc', ['group_pbp_clone_src'], 'seamless', 0),
                    $pb_clone('rows_gc', 'gc', ['group_pbp_clone_src'], 'group', 1),
                ]),
                $pb_flexible('clone_flex', 'pbp_clone_flex', 'clone_flex_', [
                    'cl' => [$pb_clone('clone_flex_cl_lc', 'lc', ['group_pbp_clone_src'], 'seamless', 0)],
                ]),
                $pb_field('clone_grp', 'pbp_clone_grp', 'group', ['layout' => 'block', 'sub_fields' => [
                    $pb_text_field('clone_grp_title', 'title'),
                    $pb_clone('clone_grp_gs', 'gs', ['group_pbp_clone_src'], 'seamless', 0),
                ]]),
                $pb_field('clone_grp_pfx', 'pbp_clone_grp_pfx', 'group', ['layout' => 'block', 'sub_fields' => [
                    $pb_clone('clone_grp_pfx_gp', 'gp', ['group_pbp_clone_src'], 'seamless', 1),
                ]]),
            ],
        ],
        [
            'key' => 'group_pbp_collide',
            'title' => 'PBP Clone Collision',
            'location' => $pb_on_posts,
            'fields' => [
                $pb_clone('a', 'pbp_a', ['field_pbp_c_num'], 'seamless', 0),
                $pb_clone('b', 'pbp_b', ['field_pbp_c_num'], 'group', 0),
            ],
        ],
        [
            'key' => 'group_pbp_gallery',
            'title' => 'PBP Gallery',
            'location' => $pb_on_posts,
            'fields' => [
                $pb_gallery('gallery', 'pbp_gallery'),
                $pb_gallery('gallery_missing', 'pbp_gallery_missing'),
                $pb_gallery('gallery_empty', 'pbp_gallery_empty'),
            ],
        ],
    ];
    $pb_object_locations = [
        'term' => [[['param' => 'taxonomy', 'operator' => '==', 'value' => 'category']]],
        'user' => [[['param' => 'user_form', 'operator' => '==', 'value' => 'all']]],
        'comment' => [[['param' => 'comment', 'operator' => '==', 'value' => 'all']]],
    ];
    foreach ($pb_object_locations as $pb_kind => $pb_location) {
        $pb_groups[] = [
            'key' => 'group_pbp_'.$pb_kind,
            'title' => 'PBP '.ucfirst($pb_kind),
            'location' => $pb_location,
            'fields' => [
                $pb_repeater($pb_kind.'_rows', 'pbp_'.$pb_kind.'_rows', [$pb_text_field($pb_kind.'_rows_t', 't')]),
                $pb_flexible($pb_kind.'_layouts', 'pbp_'.$pb_kind.'_layouts', $pb_kind.'_', ['a' => [$pb_text_field($pb_kind.'_layouts_a_t', 't')]]),
                $pb_gallery($pb_kind.'_gallery', 'pbp_'.$pb_kind.'_gallery'),
            ],
        ];
    }
    $pb_groups[] = [
        'key' => 'group_pbp_options',
        'title' => 'PBP Options',
        'location' => [[['param' => 'options_page', 'operator' => '==', 'value' => 'pbp-settings']]],
        'fields' => [
            $pb_text_field('opt_text', 'pbp_opt_text'),
            $pb_repeater('opt_rows', 'pbp_opt_rows', [$pb_text_field('opt_rows_t', 't')]),
            $pb_flexible('opt_layouts', 'pbp_opt_layouts', 'opt_', ['a' => [$pb_text_field('opt_layouts_a_t', 't')]]),
            $pb_field('opt_box', 'pbp_opt_box', 'group', ['layout' => 'block', 'sub_fields' => [$pb_text_field('opt_box_x', 'x')]]),
            $pb_gallery('opt_gallery', 'pbp_opt_gallery'),
            $pb_clone('opt_seo', 'pbp_opt_seo', ['group_pbp_clone_src'], 'seamless', 1),
        ],
    ];
    $pb_groups[] = [
        'key' => 'group_pbp_block',
        'title' => 'PBP Block',
        'location' => [[['param' => 'block', 'operator' => '==', 'value' => 'acf/pbp-team']]],
        'fields' => [
            $pb_text_field('blk_heading', 'heading'),
            $pb_repeater('blk_members', 'members', [$pb_text_field('blk_members_name', 'name'), $pb_image('blk_members_photo', 'photo')]),
            $pb_gallery('blk_gal', 'gal'),
            $pb_flexible('blk_parts', 'parts', 'blk_', ['p' => [$pb_text_field('blk_parts_p_t', 't')]]),
        ],
    ];

    foreach ($pb_groups as $pb_index => $pb_group) {
        $pb_group['menu_order'] = $pb_index;
        $pb_group['active'] = isset($pb_group['active']) ? $pb_group['active'] : 1;
        $pb_group['description'] = '';
        $pb_imported = acf_import_field_group($pb_group);
        if (! is_array($pb_imported) || empty($pb_imported['ID'])) {
            WP_CLI::error('Importing field group '.$pb_group['key'].' failed.');
        }
        acf_flush_field_group_cache($pb_imported);
    }

    // Fields cached while their groups were imported in this process hold
    // no expanded clones: drop them, so ACF loads every field again.
    // (acf_get_raw_fields() takes the parent's post ID.)
    $pb_flush_tree = function ($parentId) use (&$pb_flush_tree) {
        foreach ((array) acf_get_raw_fields($parentId) as $field) {
            acf_flush_field_cache($field);
            if (in_array($field['type'], ['repeater', 'group', 'flexible_content'], true)) {
                $pb_flush_tree((int) $field['ID']);
            }
        }
    };
    foreach ($pb_groups as $pb_group) {
        $pb_flush_tree((int) acf_get_field_group($pb_group['key'])['ID']);
    }

    foreach (['repeater', 'flexible_content', 'clone', 'gallery', 'group'] as $pb_type) {
        if (! acf_get_field_type($pb_type)) {
            WP_CLI::error('ACF '.ACF_VERSION." does not register the field type {$pb_type}.");
        }
    }

    // 4. Helpers: save by key, and check the stored rows.
    $pb_set = function ($key, $value, $object) {
        update_field($key, $value, $object);
    };
    // $type: post, term, user, comment or option; $id: the object ID or the option prefix.
    $pb_expect = function ($type, $id, $rows) use ($wpdb) {
        foreach ($rows as $name => $expected) {
            // get_results(): get_var() and get_col() read '' as null.
            if ($type === 'option') {
                $found = $wpdb->get_results($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $id.'_'.$name), ARRAY_N);
            } else {
                $table = _get_meta_table($type);
                $column = $type.'_id';
                $order = $type === 'user' ? 'umeta_id' : 'meta_id';
                $found = $wpdb->get_results($wpdb->prepare("SELECT meta_value FROM {$table} WHERE {$column} = %d AND meta_key = %s ORDER BY {$order} DESC LIMIT 1", $id, $name), ARRAY_N);
            }
            $actual = $found === [] ? null : $found[0][0];
            if ($expected === null ? $actual !== null : $actual !== (string) $expected) {
                WP_CLI::error("Stored {$type} {$id} {$name}: expected ".var_export($expected, true).', found '.var_export($actual, true).'.');
            }
        }
    };
    // A field as ACF loads it at runtime (clones expanded), not the copy
    // cached when its group was imported in this process.
    $pb_runtime = function ($key) {
        $field = acf_get_field($key);
        if (! $field) {
            WP_CLI::error("No field {$key}.");
        }
        acf_flush_field_cache($field);

        return acf_get_field($key);
    };
    // A clone's value keyed by the keys ACF gives its fields at runtime:
    // the source key, or "<clone key>_<source key>". $values: source key => value.
    $pb_clone_value = function ($clone, $values) {
        $out = [];
        foreach (isset($clone['sub_fields']) ? $clone['sub_fields'] : [] as $sub) {
            foreach ($values as $source => $value) {
                if ($sub['key'] === $source || substr($sub['key'], -strlen('_'.$source)) === '_'.$source) {
                    $out[$sub['key']] = $value;
                }
            }
        }
        if (count($out) !== count($values)) {
            WP_CLI::error('Clone '.$clone['key'].': runtime fields '.implode(', ', array_column(isset($clone['sub_fields']) ? $clone['sub_fields'] : [], 'key')).' do not cover '.implode(', ', array_keys($values)).'.');
        }

        return $out;
    };
    // Adds a clone's values to a repeater row or layout: under the clone's
    // key when its siblings hold the clone field, else spliced in by the
    // composite keys ACF lists in its place.
    $pb_clone_into = function ($row, $siblings, $cloneKey, $values) use ($pb_clone_value) {
        foreach ($siblings as $sibling) {
            if ($sibling['key'] === $cloneKey) {
                $row[$cloneKey] = $pb_clone_value($sibling, $values);

                return $row;
            }
        }
        $keys = array_column($siblings, 'key');
        foreach ($values as $source => $value) {
            if (! in_array($cloneKey.'_'.$source, $keys, true)) {
                WP_CLI::error("Clone {$cloneKey}: no runtime field {$cloneKey}_{$source} among ".implode(', ', $keys).'.');
            }
            $row[$cloneKey.'_'.$source] = $value;
        }

        return $row;
    };
    $pb_layout = function ($flexibleKey, $layoutName) use ($pb_runtime) {
        $flexible = $pb_runtime($flexibleKey);
        foreach (isset($flexible['layouts']) ? $flexible['layouts'] : [] as $layout) {
            if ($layout['name'] === $layoutName) {
                return $layout;
            }
        }
        WP_CLI::error("{$flexibleKey} has no layout {$layoutName}.");
    };
    // Gallery values as the edit screen posts them: IDs as strings.
    $pb_ids = function ($ids) {
        return array_map('strval', $ids);
    };
    $pb_rows = function ($subKey, $texts) {
        $rows = [];
        foreach ($texts as $text) {
            $rows[] = [$subKey => $text];
        }

        return $rows;
    };

    // 5. Repeater.
    $pb_repeater_post = $pb_new_post('pbp-repeater', 'PBP Repeater');
    $pb_set('field_pbp_team', [
        [
            'field_pbp_team_name' => 'PB Ann',
            'field_pbp_team_photo' => $pb_image1,
            'field_pbp_team_links' => [$pb_target],
            'field_pbp_team_tags' => [$pb_news_id],
            'field_pbp_team_skills' => $pb_rows('field_pbp_team_skills_label', ['PB S1', 'PB S2']),
            'field_pbp_team_meta' => ['field_pbp_team_meta_note' => 'PB note A'],
        ],
        [
            'field_pbp_team_name' => '',
            'field_pbp_team_photo' => '',
            'field_pbp_team_links' => '',
            'field_pbp_team_tags' => '',
            'field_pbp_team_skills' => '',
            'field_pbp_team_meta' => ['field_pbp_team_meta_note' => ''],
        ],
        [
            'field_pbp_team_name' => 'PB Cy',
            'field_pbp_team_photo' => $pb_image2,
            'field_pbp_team_links' => [],
            'field_pbp_team_tags' => [],
            'field_pbp_team_skills' => $pb_rows('field_pbp_team_skills_label', ['PB S3']),
            'field_pbp_team_meta' => ['field_pbp_team_meta_note' => 'PB note C'],
        ],
    ], $pb_repeater_post);
    $pb_set('field_pbp_rep_empty', [], $pb_repeater_post);
    $pb_set('field_pbp_rep_shrink', $pb_rows('field_pbp_rep_shrink_t', ['PB s0', 'PB s1', 'PB s2']), $pb_repeater_post);
    $pb_set('field_pbp_rep_shrink', $pb_rows('field_pbp_rep_shrink_t', ['PB only']), $pb_repeater_post);
    $pb_set('field_pbp_rep_paged', $pb_rows('field_pbp_rep_paged_t', ['PB p0', 'PB p1', 'PB p2']), $pb_repeater_post);
    $pb_set('field_pbp_box', ['field_pbp_box_items' => $pb_rows('field_pbp_box_items_t', ['PB b0', 'PB b1'])], $pb_repeater_post);
    $pb_expect('post', $pb_repeater_post, [
        'pbp_team' => 3,
        'pbp_team_0_name' => 'PB Ann',
        'pbp_team_0_photo' => $pb_image1,
        'pbp_team_0_skills' => 2,
        'pbp_team_0_skills_1_label' => 'PB S2',
        'pbp_team_0_meta_note' => 'PB note A',
        'pbp_team_2_name' => 'PB Cy',
        'pbp_rep_empty' => '',
        'pbp_rep_never' => null,
        'pbp_rep_shrink' => 1,
        'pbp_rep_shrink_0_t' => 'PB only',
        'pbp_rep_paged' => 3,
        'pbp_box_items' => 2,
        'pbp_box_items_1_t' => 'PB b1',
    ]);

    // 6. Flexible content.
    $pb_flexible_post = $pb_new_post('pbp-flexible', 'PBP Flexible');
    $pb_set('field_pbp_sections', [
        ['acf_fc_layout' => 'hero', 'field_pbp_sections_hero_heading' => 'PB Welcome', 'field_pbp_sections_hero_bg' => $pb_image1],
        ['acf_fc_layout' => 'list', 'field_pbp_sections_list_entries' => $pb_rows('field_pbp_sections_list_entries_text', ['PB e0', 'PB e1'])],
        ['acf_fc_layout' => 'nested', 'field_pbp_sections_nested_inner' => [['acf_fc_layout' => 'quote', 'field_pbp_sections_nested_inner_quote_q' => 'PB Q0']]],
        ['acf_fc_layout' => 'legacy', 'field_pbp_sections_legacy_old' => 'PB old'],
        ['acf_fc_layout' => 'hero', 'field_pbp_sections_hero_heading' => 'PB Second', 'field_pbp_sections_hero_bg' => ''],
        ['acf_fc_layout' => 'hero', 'field_pbp_sections_hero_heading' => 'PB Hidden', 'field_pbp_sections_hero_bg' => $pb_image2],
    ], $pb_flexible_post);

    // The "legacy" layout and its sub-field leave the definition; the
    // stored row stays.
    $pb_sections = acf_get_field('field_pbp_sections');
    $pb_kept = [];
    foreach ($pb_sections['layouts'] as $pb_layout_key => $pb_layout_def) {
        if ($pb_layout_def['name'] !== 'legacy') {
            $pb_kept[$pb_layout_key] = $pb_layout_def;
        }
    }
    if (count($pb_kept) !== 3) {
        WP_CLI::error('pbp_sections: expected 4 layouts before removing legacy.');
    }
    $pb_sections['layouts'] = $pb_kept;
    acf_update_field($pb_sections);
    acf_delete_field('field_pbp_sections_legacy_old');
    acf_flush_field_cache(acf_get_field('field_pbp_sections'));
    foreach (acf_get_field('field_pbp_sections')['layouts'] as $pb_layout_def) {
        if ($pb_layout_def['name'] === 'legacy') {
            WP_CLI::error('pbp_sections still has the legacy layout.');
        }
    }
    if (acf_get_field('field_pbp_sections_legacy_old')) {
        WP_CLI::error('field_pbp_sections_legacy_old was not deleted.');
    }

    // Observed state: a row hidden in the admin. ACF 6.8.13 offers no
    // documented API for it; this is the stored shape observed for a hidden
    // row 5 ("disabled" holds integer row indices).
    update_post_meta($pb_flexible_post, '_pbp_sections_layout_meta', ['disabled' => [5], 'renamed' => []]);
    $pb_set('field_pbp_flex_empty', [], $pb_flexible_post);
    $pb_expect('post', $pb_flexible_post, [
        'pbp_sections' => serialize(['hero', 'list', 'nested', 'legacy', 'hero', 'hero']),
        'pbp_sections_0_heading' => 'PB Welcome',
        'pbp_sections_1_entries' => 2,
        'pbp_sections_2_inner_0_q' => 'PB Q0',
        'pbp_sections_3_old' => 'PB old',
        'pbp_sections_4_bg' => '',
        'pbp_sections_5_heading' => 'PB Hidden',
        '_pbp_sections_layout_meta' => serialize(['disabled' => [5], 'renamed' => []]),
        'pbp_flex_empty' => '',
    ]);

    // 7. Clone. Values keyed by the runtime keys (source key or
    //    "<clone key>_<source key>").
    $pb_clone_post = $pb_new_post('pbp-clone', 'PBP Clone');
    $pb_set('field_pbp_seo', $pb_clone_value($pb_runtime('field_pbp_seo'), ['field_pbp_c_text' => 'PB seo text', 'field_pbp_c_num' => 4]), $pb_clone_post);
    $pb_set('field_pbp_seo_pfx', $pb_clone_value($pb_runtime('field_pbp_seo_pfx'), ['field_pbp_c_text' => 'PB seo pfx']), $pb_clone_post);
    $pb_set('field_pbp_card', $pb_clone_value($pb_runtime('field_pbp_card'), ['field_pbp_c_text' => 'PB card', 'field_pbp_c_num' => 5]), $pb_clone_post);
    $pb_rows_def = $pb_runtime('field_pbp_rows');
    $pb_row = $pb_clone_into([], $pb_rows_def['sub_fields'], 'field_pbp_rows_rc', ['field_pbp_c_text' => 'PB rc0', 'field_pbp_c_num' => 1]);
    $pb_row = $pb_clone_into($pb_row, $pb_rows_def['sub_fields'], 'field_pbp_rows_gc', ['field_pbp_c_text' => 'PB gc0', 'field_pbp_c_num' => 2]);
    $pb_set('field_pbp_rows', [$pb_row], $pb_clone_post);
    $pb_cl = $pb_layout('field_pbp_clone_flex', 'cl');
    $pb_set('field_pbp_clone_flex', [
        $pb_clone_into(['acf_fc_layout' => 'cl'], $pb_cl['sub_fields'], 'field_pbp_clone_flex_cl_lc', ['field_pbp_c_text' => 'PB lc0', 'field_pbp_c_num' => 3]),
    ], $pb_clone_post);
    // Seamless clones inside a group, without and with a prefix.
    $pb_grp_def = $pb_runtime('field_pbp_clone_grp');
    $pb_set('field_pbp_clone_grp', $pb_clone_into(['field_pbp_clone_grp_title' => 'PB grp title'], $pb_grp_def['sub_fields'], 'field_pbp_clone_grp_gs', ['field_pbp_c_text' => 'PB gs', 'field_pbp_c_num' => 6]), $pb_clone_post);
    $pb_grp_pfx_def = $pb_runtime('field_pbp_clone_grp_pfx');
    $pb_set('field_pbp_clone_grp_pfx', $pb_clone_into([], $pb_grp_pfx_def['sub_fields'], 'field_pbp_clone_grp_pfx_gp', ['field_pbp_c_text' => 'PB gp', 'field_pbp_c_num' => 7]), $pb_clone_post);
    $pb_expect('post', $pb_clone_post, [
        'c_text' => 'PB seo text',
        'c_num' => 4,
        'pbp_seo_pfx_c_text' => 'PB seo pfx',
        'pbp_card_c_text' => 'PB card',
        'pbp_card_c_num' => 5,
        'pbp_rows' => 1,
        'pbp_rows_0_c_text' => 'PB rc0',
        'pbp_rows_0_c_num' => 1,
        'pbp_rows_0_gc_c_text' => 'PB gc0',
        'pbp_rows_0_gc_c_num' => 2,
        'pbp_clone_flex' => serialize(['cl']),
        'pbp_clone_flex_0_c_text' => 'PB lc0',
        'pbp_clone_flex_0_c_num' => 3,
    ]);

    // Two clones without prefix write the same row: the last save wins.
    $pb_collision_post = $pb_new_post('pbp-clone-collision', 'PBP Clone Collision');
    $pb_set('field_pbp_a', $pb_clone_value($pb_runtime('field_pbp_a'), ['field_pbp_c_num' => 7]), $pb_collision_post);
    $pb_expect('post', $pb_collision_post, ['c_num' => 7]);
    $pb_set('field_pbp_b', $pb_clone_value($pb_runtime('field_pbp_b'), ['field_pbp_c_num' => 9]), $pb_collision_post);
    $pb_expect('post', $pb_collision_post, ['c_num' => 9]);

    // 8. Gallery: custom order with non-images; an ID that no longer exists.
    $pb_gallery_post = $pb_new_post('pbp-gallery', 'PBP Gallery');
    $pb_set('field_pbp_gallery', $pb_ids([$pb_image2, $pb_text, $pb_image1, $pb_pdf_id]), $pb_gallery_post);
    $pb_set('field_pbp_gallery_missing', $pb_ids([$pb_image1, $pb_deleted]), $pb_gallery_post);
    $pb_set('field_pbp_gallery_empty', [], $pb_gallery_post);
    if (! wp_delete_attachment($pb_deleted, true) || get_post($pb_deleted)) {
        WP_CLI::error('Could not delete the attachment '.$pb_deleted.'.');
    }
    $pb_expect('post', $pb_gallery_post, [
        'pbp_gallery' => serialize(array_map('strval', [$pb_image2, $pb_text, $pb_image1, $pb_pdf_id])),
        'pbp_gallery_missing' => serialize(array_map('strval', [$pb_image1, $pb_deleted])),
    ]);

    // 9. Query budget: 20 posts with 25 repeater rows each.
    for ($pb_i = 1; $pb_i <= 20; $pb_i++) {
        $pb_slug = sprintf('pbp-budget-%02d', $pb_i);
        $pb_budget = $pb_new_post($pb_slug, sprintf('PBP Budget %02d', $pb_i));
        $pb_team = [];
        for ($pb_r = 0; $pb_r < 25; $pb_r++) {
            $pb_team[] = [
                'field_pbp_team_name' => 'PB r'.$pb_r,
                'field_pbp_team_photo' => $pb_r % 2 === 0 ? $pb_image1 : $pb_image2,
                'field_pbp_team_links' => [$pb_target],
            ];
        }
        $pb_set('field_pbp_team', $pb_team, $pb_budget);
        $pb_expect('post', $pb_budget, ['pbp_team' => 25, 'pbp_team_24_name' => 'PB r24']);
    }

    // 10. A term, a user and a comment: repeater, flexible, gallery each.
    foreach (['term' => $pb_news_id, 'user' => $pb_editor, 'comment' => $pb_first_comment] as $pb_kind => $pb_id) {
        $pb_acf_id = $pb_kind.'_'.$pb_id;
        $pb_set("field_pbp_{$pb_kind}_rows", $pb_rows("field_pbp_{$pb_kind}_rows_t", ["PB {$pb_kind}0", "PB {$pb_kind}1"]), $pb_acf_id);
        $pb_set("field_pbp_{$pb_kind}_layouts", [['acf_fc_layout' => 'a', "field_pbp_{$pb_kind}_layouts_a_t" => "PB {$pb_kind} a"]], $pb_acf_id);
        $pb_set("field_pbp_{$pb_kind}_gallery", $pb_ids([$pb_image1, $pb_image2]), $pb_acf_id);
        $pb_expect($pb_kind, $pb_id, [
            "pbp_{$pb_kind}_rows" => 2,
            "pbp_{$pb_kind}_rows_1_t" => "PB {$pb_kind}1",
            "pbp_{$pb_kind}_layouts" => serialize(['a']),
            "pbp_{$pb_kind}_layouts_0_t" => "PB {$pb_kind} a",
            "pbp_{$pb_kind}_gallery" => serialize(array_map('strval', [$pb_image1, $pb_image2])),
        ]);
    }

    // 11. Options: post_id "options", then "option" (the same rows), a
    //     custom post_id and a sub-page post_id.
    $pb_set('field_pbp_opt_text', 'PB options text', 'options');
    $pb_set('field_pbp_opt_rows', $pb_rows('field_pbp_opt_rows_t', ['PB o0', 'PB o1']), 'options');
    $pb_set('field_pbp_opt_layouts', [['acf_fc_layout' => 'a', 'field_pbp_opt_layouts_a_t' => 'PB oa']], 'options');
    $pb_set('field_pbp_opt_box', ['field_pbp_opt_box_x' => 'PB ox'], 'options');
    $pb_set('field_pbp_opt_gallery', $pb_ids([$pb_image1]), 'options');
    $pb_set('field_pbp_opt_seo', $pb_clone_value($pb_runtime('field_pbp_opt_seo'), ['field_pbp_c_text' => 'PB oseo', 'field_pbp_c_num' => 6]), 'options');
    $pb_set('field_pbp_opt_text', 'PB option text', 'option');
    $pb_set('field_pbp_opt_text', 'PB custom text', 'pbp_custom');
    $pb_set('field_pbp_opt_rows', $pb_rows('field_pbp_opt_rows_t', ['PB c0']), 'pbp_custom');
    $pb_set('field_pbp_opt_text', 'PB sub text', 'pbp_sub');
    $pb_expect('option', 'options', [
        'pbp_opt_text' => 'PB option text',
        'pbp_opt_rows' => 2,
        'pbp_opt_rows_1_t' => 'PB o1',
        'pbp_opt_layouts_0_t' => 'PB oa',
        'pbp_opt_box_x' => 'PB ox',
        'pbp_opt_gallery' => serialize([(string) $pb_image1]),
        'pbp_opt_seo_c_text' => 'PB oseo',
        'pbp_opt_seo_c_num' => 6,
    ]);
    $pb_expect('option', 'option', ['pbp_opt_text' => null]);
    $pb_expect('option', 'pbp_custom', ['pbp_opt_text' => 'PB custom text', 'pbp_opt_rows' => 1, 'pbp_opt_rows_0_t' => 'PB c0']);
    $pb_expect('option', 'pbp_sub', ['pbp_opt_text' => 'PB sub text']);

    // 12. ACF block (registered by mu-plugins/pressbridge-acf-pro-block.php).
    //     Block 0 is saved with field-key data, which ACF rewrites on save
    //     into its stored shape; block 1 holds named data without references.
    $pb_block = function ($data) {
        return serialize_block([
            'blockName' => 'acf/pbp-team',
            'attrs' => ['name' => 'acf/pbp-team', 'data' => $data, 'mode' => 'preview'],
            'innerBlocks' => [],
            'innerHTML' => '',
            'innerContent' => [],
        ]);
    };
    $pb_block_content = $pb_block([
        'field_pbp_blk_heading' => 'PB Team',
        'field_pbp_blk_members' => [
            'row-0' => ['field_pbp_blk_members_name' => 'PB Ann', 'field_pbp_blk_members_photo' => (string) $pb_image1],
            'row-1' => ['field_pbp_blk_members_name' => 'PB Bob', 'field_pbp_blk_members_photo' => ''],
        ],
        'field_pbp_blk_gal' => [(string) $pb_image2, (string) $pb_image1],
        'field_pbp_blk_parts' => [
            'row-0' => ['acf_fc_layout' => 'p', 'field_pbp_blk_parts_p_t' => 'PB p0'],
        ],
    ])."\n\n".$pb_block([
        'heading' => 'PB Raw',
        'members' => [['name' => 'PB Di', 'photo' => $pb_image1]],
    ]);
    $pb_block_post = $pb_new_post('pbp-block', 'PBP Block', $pb_block_content);
    $pb_blocks = array_values(array_filter(parse_blocks(get_post_field('post_content', $pb_block_post, 'raw')), function ($block) {
        return $block['blockName'] === 'acf/pbp-team';
    }));
    if (count($pb_blocks) !== 2) {
        WP_CLI::error('pbp-block: expected 2 acf/pbp-team blocks, found '.count($pb_blocks).'.');
    }
    $pb_stored = $pb_blocks[0]['attrs']['data'];
    foreach (['heading' => 'PB Team', '_heading' => 'field_pbp_blk_heading', 'members_0_name' => 'PB Ann', '_members' => 'field_pbp_blk_members', '_gal' => 'field_pbp_blk_gal', 'parts_0_t' => 'PB p0'] as $pb_name => $pb_value) {
        if (! isset($pb_stored[$pb_name]) || $pb_stored[$pb_name] !== $pb_value) {
            WP_CLI::error("pbp-block: ACF did not store block 0 in its flattened shape ({$pb_name}); stored keys: ".implode(', ', array_keys($pb_stored)).'.');
        }
    }
    if ($pb_blocks[1]['attrs']['data'] !== ['heading' => 'PB Raw', 'members' => [['name' => 'PB Di', 'photo' => $pb_image1]]]) {
        WP_CLI::error('pbp-block: block 1 data changed on save.');
    }

    WP_CLI::success('Seeded the ACF Pro fields (ACF '.ACF_VERSION.', target '.$pb_target.').');
} elseif ($pb_mode === 'manifest') {
    WP_CLI::success('The acf_pro manifest is written by acf-pro-manifest.php.');
} elseif ($pb_mode === 'normalise') {
    // ACF's site health option records when things happened (unix times):
    // fix every time stamp of this build to the fixture base time. (The
    // build deletes the option before the dump; this keeps a stray copy
    // stable.)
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
            }
        }
        update_option('acf_site_health', wp_json_encode($pb_data), false);
    }

    // No oEmbed field here, but a failed lookup would leave a cache post.
    foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'oembed_cache' ORDER BY ID") as $pb_id) {
        wp_delete_post((int) $pb_id, true);
        WP_CLI::log("Deleted the oEmbed cache post {$pb_id}.");
    }

    WP_CLI::success('Normalised the ACF Pro data.');
} else {
    WP_CLI::error('Usage: wp eval-file profiles/acf-pro.php seed|manifest <file>|normalise');
}
