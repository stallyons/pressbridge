<?php

/*
 * Seeds the fixture site through public WordPress functions.
 * Run by build.php:  wp eval-file seed.php --user=admin
 *
 * PHP 7.0 syntax: it runs on every builder image. Version-aware: blocks are
 * only written when the WordPress version supports them (5.0+; group blocks
 * and text alignment classes 5.3+), and the application password only from
 * 5.6. All text below is neutral placeholder text written for these fixtures.
 */

global $wp_version, $wpdb;

$pb_fail = function ($what, $result) {
    if (is_wp_error($result) || ! $result) {
        $message = is_wp_error($result) ? $result->get_error_message() : 'no id returned';
        WP_CLI::error("Seeding {$what} failed: {$message}");
    }

    return $result;
};

$pb_date = '2026-01-01 10:00:00';
$pb_blocks = version_compare($wp_version, '5.0', '>=');
$pb_group_blocks = version_compare($wp_version, '5.3', '>=');

// 1. Remove the default content the installer created (posts, pages,
//    comments and their meta), so only our own seed data remains.
foreach ($wpdb->get_col("SELECT comment_ID FROM {$wpdb->comments}") as $pb_id) {
    wp_delete_comment((int) $pb_id, true);
}
foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts}") as $pb_id) {
    wp_delete_post((int) $pb_id, true);
}
if (get_option('wp_page_for_privacy_policy') !== false) {
    update_option('wp_page_for_privacy_policy', 0);
}

// Stable attachment paths and no generated image sub-sizes.
update_option('uploads_use_yearmonth_folders', 0);
add_filter('intermediate_image_sizes_advanced', '__return_empty_array');
add_filter('big_image_size_threshold', '__return_false');

// 2. Users. admin comes from the installer with the password pb-admin-pass.
$pb_users = ['admin' => (int) get_user_by('login', 'admin')->ID];
$pb_new_users = [
    ['editor1', 'editor', 'Editor One'],
    ['author1', 'author', 'Author One'],
    ['subscriber1', 'subscriber', 'Subscriber One'],
    ['multi', 'editor', 'Multi Role'],
];
foreach ($pb_new_users as $pb_user) {
    $pb_users[$pb_user[0]] = (int) $pb_fail('user '.$pb_user[0], wp_insert_user([
        'user_login' => $pb_user[0],
        'user_pass' => 'pb-'.$pb_user[0].'-pass',
        'user_email' => $pb_user[0].'@pressbridge.test',
        'user_url' => '',
        'display_name' => $pb_user[2],
        'nickname' => $pb_user[0],
        'role' => $pb_user[1],
    ]));
}
(new WP_User($pb_users['multi']))->add_role('author');
update_user_meta($pb_users['editor1'], 'pb_scalar', 'pb user meta value');
update_user_meta($pb_users['editor1'], 'pb_array', ['colour' => 'blue', 'tags' => ['one', 'two']]);

// 3. Terms.
$pb_term = function ($name, $slug, $taxonomy, $parent = 0) use ($pb_fail) {
    $result = $pb_fail("term {$taxonomy}/{$slug}", wp_insert_term($name, $taxonomy, ['slug' => $slug, 'parent' => $parent]));

    return (int) $result['term_id'];
};
$pb_terms = [];
$pb_terms['news'] = $pb_term('PB News', 'pb-news', 'category');
$pb_terms['local'] = $pb_term('PB Local News', 'pb-local-news', 'category', $pb_terms['news']);
$pb_terms['tag1'] = $pb_term('PB Tag One', 'pb-tag-one', 'post_tag');
$pb_terms['tag2'] = $pb_term('PB Tag Two', 'pb-tag-two', 'post_tag');
$pb_terms['tag3'] = $pb_term('PB Tag Three', 'pb-tag-three', 'post_tag');
$pb_terms['fiction'] = $pb_term('PB Fiction', 'pb-fiction', 'genre');
$pb_terms['fantasy'] = $pb_term('PB Fantasy', 'pb-fantasy', 'genre', $pb_terms['fiction']);
$pb_terms['nonfiction'] = $pb_term('PB Non-fiction', 'pb-non-fiction', 'genre');
add_term_meta($pb_terms['news'], 'pb_term_note', 'pb term meta value', true);

// 4. Posts.
$pb_post = function ($slug, $title, $content, $extra = []) use ($pb_fail, $pb_date, $pb_users) {
    return (int) $pb_fail("post {$slug}", wp_insert_post(array_merge([
        'post_type' => 'post',
        'post_status' => 'publish',
        'post_name' => $slug,
        'post_title' => $title,
        'post_content' => $content,
        'post_excerpt' => '',
        'post_author' => $pb_users['editor1'],
        'post_date' => $pb_date,
        'post_date_gmt' => $pb_date,
        'comment_status' => 'open',
        'ping_status' => 'closed',
    ], $extra), true));
};

$pb_featured = $pb_post('pb-post-featured', 'PB Featured Post', '<p>A post with a featured image, meta and comments.</p>', [
    'post_category' => [$pb_terms['news']],
]);
wp_set_post_terms($pb_featured, [$pb_terms['tag1'], $pb_terms['tag2']], 'post_tag');
add_post_meta($pb_featured, 'pb_scalar', 'pb post meta value');
add_post_meta($pb_featured, 'pb_array', ['size' => 'large', 'flags' => [1, 2, 3]]);
add_post_meta($pb_featured, 'pb_multi', 'first');
add_post_meta($pb_featured, 'pb_multi', 'second');

// Attachment: a 1x1 PNG written at build time.
$pb_upload = wp_upload_dir();
wp_mkdir_p($pb_upload['basedir']);
$pb_file = $pb_upload['basedir'].'/pb-pixel.png';
file_put_contents($pb_file, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg=='));
$pb_attachment = (int) $pb_fail('attachment', wp_insert_attachment([
    'post_mime_type' => 'image/png',
    'post_title' => 'PB Pixel',
    'post_name' => 'pb-pixel',
    'post_content' => '',
    'post_excerpt' => '',
    'post_status' => 'inherit',
    'post_author' => $pb_users['editor1'],
    'post_date' => $pb_date,
    'post_date_gmt' => $pb_date,
], $pb_file, $pb_featured));
require_once ABSPATH.'wp-admin/includes/image.php';
wp_update_attachment_metadata($pb_attachment, wp_generate_attachment_metadata($pb_attachment, $pb_file));
set_post_thumbnail($pb_featured, $pb_attachment);

$pb_sticky = $pb_post('pb-post-sticky', 'PB Sticky Post', '<p>This post is sticky.</p>', [
    'post_category' => [$pb_terms['local']],
]);
stick_post($pb_sticky);
wp_set_post_terms($pb_sticky, [$pb_terms['tag3']], 'post_tag');

$pb_revised = $pb_post('pb-post-revised', 'PB Revised Post', '<p>First version of the text.</p>');
$pb_fail('revision update', wp_update_post(['ID' => $pb_revised, 'post_content' => '<p>Second version of the text.</p>'], true));

$pb_post('pb-post-shortcodes', 'PB Shortcode Post', "<p>Text before the shortcodes.</p>\n\n[gallery ids=\"{$pb_attachment}\"]\n\n[pb_note type=\"info\"]A note inside a shortcode.[/pb_note]");

if ($pb_group_blocks) {
    $pb_block_content = implode("\n", [
        '<!-- wp:paragraph -->',
        '<p>An opening paragraph block.</p>',
        '<!-- /wp:paragraph -->',
        '',
        '<!-- wp:group {"className":"pb-group"} -->',
        '<div class="wp-block-group pb-group"><!-- wp:heading {"level":3} -->',
        '<h3>A heading inside a group</h3>',
        '<!-- /wp:heading -->',
        '',
        '<!-- wp:columns -->',
        '<div class="wp-block-columns"><!-- wp:column -->',
        '<div class="wp-block-column"><!-- wp:paragraph {"align":"center"} -->',
        '<p class="has-text-align-center">Left column.</p>',
        '<!-- /wp:paragraph --></div>',
        '<!-- /wp:column -->',
        '',
        '<!-- wp:column -->',
        '<div class="wp-block-column"><!-- wp:paragraph -->',
        '<p>Right column.</p>',
        '<!-- /wp:paragraph --></div>',
        '<!-- /wp:column --></div>',
        '<!-- /wp:columns --></div>',
        '<!-- /wp:group -->',
        '',
        '<!-- wp:latest-posts {"postsToShow":2} /-->',
    ]);
} elseif ($pb_blocks) {
    // 5.0-5.2: no group block and no has-text-align-* classes yet.
    $pb_block_content = implode("\n", [
        '<!-- wp:paragraph -->',
        '<p>An opening paragraph block.</p>',
        '<!-- /wp:paragraph -->',
        '',
        '<!-- wp:heading {"level":3} -->',
        '<h3>A heading block</h3>',
        '<!-- /wp:heading -->',
        '',
        '<!-- wp:paragraph -->',
        '<p>A closing paragraph block.</p>',
        '<!-- /wp:paragraph -->',
    ]);
} else {
    $pb_block_content = '<p>Classic content: this WordPress version has no blocks.</p>';
}
$pb_post('pb-post-blocks', 'PB Block Post', $pb_block_content);

$pb_post('pb-draft-post', 'PB Draft Post', '<p>A draft.</p>', ['post_status' => 'draft']);
$pb_post('pb-future-post', 'PB Future Post', '<p>A scheduled post.</p>', [
    'post_status' => 'future',
    'post_date' => '2036-01-01 10:00:00',
    'post_date_gmt' => '2036-01-01 10:00:00',
]);
$pb_post('pb-private-post', 'PB Private Post', '<p>A private post.</p>', ['post_status' => 'private']);
$pb_trashed = $pb_post('pb-trashed-post', 'PB Trashed Post', '<p>A post in the trash.</p>');
$pb_fail('trash', wp_trash_post($pb_trashed));

// 5. Pages and books.
$pb_parent_page = $pb_post('pb-parent-page', 'PB Parent Page', '<p>A parent page.</p>', [
    'post_type' => 'page', 'post_author' => $pb_users['admin'], 'comment_status' => 'closed',
]);
$pb_post('pb-child-page', 'PB Child Page', '<p>A child page.</p>', [
    'post_type' => 'page', 'post_parent' => $pb_parent_page, 'post_author' => $pb_users['admin'], 'comment_status' => 'closed',
]);

$pb_books = [
    ['pb-book-one', 'PB Book One', [$pb_terms['fiction']]],
    ['pb-book-two', 'PB Book Two', [$pb_terms['fantasy']]],
    ['pb-book-three', 'PB Book Three', [$pb_terms['nonfiction']]],
];
foreach ($pb_books as $pb_book) {
    $pb_id = $pb_post($pb_book[0], $pb_book[1], '<p>A book entry.</p>', [
        'post_type' => 'book', 'post_author' => $pb_users['author1'], 'comment_status' => 'closed',
    ]);
    $pb_fail('genre on '.$pb_book[0], wp_set_object_terms($pb_id, $pb_book[2], 'genre'));
}

// 6. Comments on the featured post.
$pb_comment = function ($content, $approved, $parent = 0, $user = 'subscriber1') use ($pb_fail, $pb_featured, $pb_users, $pb_date) {
    return (int) $pb_fail('comment', wp_insert_comment([
        'comment_post_ID' => $pb_featured,
        'comment_author' => $user === '' ? 'PB Visitor' : $user,
        'comment_author_email' => ($user === '' ? 'visitor' : $user).'@pressbridge.test',
        'comment_author_url' => '',
        'comment_author_IP' => '127.0.0.1',
        'comment_agent' => 'pressbridge-fixture',
        'comment_content' => $content,
        'comment_approved' => $approved,
        'comment_parent' => $parent,
        'comment_date' => $pb_date,
        'comment_date_gmt' => $pb_date,
        'user_id' => $user === '' ? 0 : $pb_users[$user],
    ]));
};
$pb_first_comment = $pb_comment('An approved comment.', 1);
add_comment_meta($pb_first_comment, 'pb_comment_note', 'pb comment meta value', true);
$pb_comment('An approved reply.', 1, $pb_first_comment, 'editor1');
$pb_comment('A comment waiting for moderation.', 0);
$pb_comment('A comment marked as spam.', 'spam', 0, '');

// 7. Menu "Main": page, post (nested under the page), category, custom link.
$pb_menu = (int) $pb_fail('menu', wp_create_nav_menu('Main'));
$pb_item = function ($args) use ($pb_fail, $pb_menu) {
    return (int) $pb_fail('menu item', wp_update_nav_menu_item($pb_menu, 0, array_merge(['menu-item-status' => 'publish'], $args)));
};
$pb_page_item = $pb_item([
    'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $pb_parent_page, 'menu-item-position' => 1,
]);
$pb_item([
    'menu-item-type' => 'post_type', 'menu-item-object' => 'post', 'menu-item-object-id' => $pb_sticky,
    'menu-item-parent-id' => $pb_page_item, 'menu-item-position' => 2,
]);
$pb_item([
    'menu-item-type' => 'taxonomy', 'menu-item-object' => 'category', 'menu-item-object-id' => $pb_terms['news'], 'menu-item-position' => 3,
]);
$pb_item([
    'menu-item-type' => 'custom', 'menu-item-title' => 'PB Link', 'menu-item-url' => 'https://example.com/pressbridge', 'menu-item-position' => 4,
]);

// 8. Options.
update_option('pb_scalar_option', 'pb option value');
update_option('pb_array_option', ['enabled' => true, 'items' => ['one', 'two'], 'count' => 3]);

// 9. Application password (5.6+) for editor1, created through the public
//    API. The generated secret is replaced by a fixed test plaintext, hashed
//    by this WordPress version's own function, and must pass its own checker.
if (class_exists('WP_Application_Passwords') && method_exists('WP_Application_Passwords', 'create_new_application_password')) {
    $pb_app_plain = 'PBfixtureAppPassword0001';
    $pb_app_uuid = '0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c';
    $pb_app_user = $pb_users['editor1'];

    $pb_created = WP_Application_Passwords::create_new_application_password($pb_app_user, ['name' => 'PressBridge fixture']);
    if (is_wp_error($pb_created)) {
        WP_CLI::error('Seeding the application password failed: '.$pb_created->get_error_message());
    }

    $pb_app_hash = method_exists('WP_Application_Passwords', 'hash_password')
        ? WP_Application_Passwords::hash_password($pb_app_plain)
        : wp_hash_password($pb_app_plain);

    $pb_items = get_user_meta($pb_app_user, '_application_passwords', true);
    $pb_found = false;
    foreach ((array) $pb_items as $pb_index => $pb_app_item) {
        if (is_array($pb_app_item) && isset($pb_app_item['uuid']) && $pb_app_item['uuid'] === $pb_created[1]['uuid']) {
            $pb_items[$pb_index]['password'] = $pb_app_hash;
            $pb_items[$pb_index]['uuid'] = $pb_app_uuid;
            $pb_found = true;
        }
    }
    if (! $pb_found || ! update_user_meta($pb_app_user, '_application_passwords', $pb_items)) {
        WP_CLI::error('Could not store the fixed application password.');
    }

    // Read back what WordPress stored and check it with its own checker
    // (no user id is passed, so the checker never rehashes or writes).
    $pb_stored = null;
    foreach ((array) WP_Application_Passwords::get_user_application_passwords($pb_app_user) as $pb_app_item) {
        if (isset($pb_app_item['uuid']) && $pb_app_item['uuid'] === $pb_app_uuid) {
            $pb_stored = $pb_app_item['password'];
        }
    }
    $pb_accepts = method_exists('WP_Application_Passwords', 'check_password')
        ? WP_Application_Passwords::check_password($pb_app_plain, (string) $pb_stored)
        : wp_check_password($pb_app_plain, (string) $pb_stored);
    if ($pb_stored === null || ! $pb_accepts) {
        WP_CLI::error('WordPress does not accept the fixed application password.');
    }
}

// 10. Term evidence, appended so the rows above keep their ids.
//     Categories created with no slug, so WordPress picks the slug and the
//     stored form of the name. The term_id of each, by the name as typed,
//     goes to the option pb_term_evidence.
$pb_evidence = [];
foreach (['PB Arts & Crafts <b>bold</b>', 'PB Email @ Work', 'PB خبر', 'PB Café Crème', 'PB "Quoted" Name'] as $pb_name) {
    $pb_result = $pb_fail("category {$pb_name}", wp_insert_term($pb_name, 'category'));
    $pb_evidence[$pb_name] = (int) $pb_result['term_id'];
}
update_option('pb_term_evidence', $pb_evidence);

// A tag on two attachments: one under a published post, one under the
// draft post. Both reuse the pixel file.
$pb_media_tag = $pb_term('PB Media Tag', 'pb-media-tag', 'post_tag');
$pb_draft_id = (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_name = 'pb-draft-post' AND post_type = 'post'");
if ($pb_draft_id === 0) {
    WP_CLI::error('Seeding the media tag failed: pb-draft-post not found.');
}
foreach ([['pb-media-published', 'PB Media Published', $pb_sticky], ['pb-media-draft', 'PB Media Draft', $pb_draft_id]] as $pb_row) {
    $pb_media = (int) $pb_fail('attachment '.$pb_row[0], wp_insert_attachment([
        'post_mime_type' => 'image/png',
        'post_title' => $pb_row[1],
        'post_name' => $pb_row[0],
        'post_content' => '',
        'post_excerpt' => '',
        'post_status' => 'inherit',
        'post_author' => $pb_users['editor1'],
        'post_date' => $pb_date,
        'post_date_gmt' => $pb_date,
    ], $pb_file, $pb_row[2]));
    wp_update_attachment_metadata($pb_media, wp_generate_attachment_metadata($pb_media, $pb_file));
    $pb_fail('media tag on '.$pb_row[0], wp_set_object_terms($pb_media, [$pb_media_tag], 'post_tag'));
}

// A draft custom link in the menu "Main".
$pb_item([
    'menu-item-type' => 'custom', 'menu-item-title' => 'PB Draft Item', 'menu-item-url' => 'https://example.com/pressbridge-draft',
    'menu-item-position' => 5, 'menu-item-status' => 'draft',
]);

// 11. Parent evidence, appended so the rows above keep their ids.
//     One inserted-then-deleted terms row moves the terms counter one ahead
//     of the term_taxonomy counter, so the two terms below get a term_id that
//     differs from their term_taxonomy_id. The ids of the pair go to the
//     option pb_tree_evidence.
$wpdb->insert($wpdb->terms, ['name' => 'pb-gap', 'slug' => 'pb-gap', 'term_group' => 0]);
$wpdb->delete($wpdb->terms, ['term_id' => (int) $wpdb->insert_id]);
$pb_tree_parent = $pb_term('PB Tree Parent', 'pb-tree-parent', 'category');
$pb_tree_child = $pb_term('PB Tree Child', 'pb-tree-child', 'category', $pb_tree_parent);
update_option('pb_tree_evidence', ['parent' => $pb_tree_parent, 'child' => $pb_tree_child]);

// 12. Role and capability evidence, appended so the rows above keep their ids.
//     Order matters: create, then add caps and roles, then remove, and only
//     then record what user_can() answers. The answers go to the option
//     pb_cap_evidence, the new user ids to pb_user_ids.
foreach (['description' => 'PB editor bio', 'first_name' => 'Ed', 'last_name' => 'One'] as $pb_key => $pb_value) {
    update_user_meta($pb_users['editor1'], $pb_key, $pb_value);
}

add_role('pb_role', 'PB Role', ['read' => true, 'pb_role_cap' => true, 'level_3' => true]);
add_role('pb_gone', 'PB Gone', ['read' => true, 'pb_gone_cap' => true]);

$pb_role_users = [
    ['pbcaps', 'subscriber'],
    ['pbcustom', 'pb_role'],
    ['pbgone', 'pb_gone'],
    ['pbassign', 'subscriber'],
    ['pbassign_twin', 'subscriber'],
    ['pbremove', 'editor'],
    ['pbremove_twin', 'editor'],
    ['pblevel', 'subscriber'],
    ['pblevel_twin', 'subscriber'],
    ['pbsiteadmin', 'administrator'],
];
$pb_role_ids = [];
foreach ($pb_role_users as $pb_user) {
    $pb_role_ids[$pb_user[0]] = (int) $pb_fail('user '.$pb_user[0], wp_insert_user([
        'user_login' => $pb_user[0],
        'user_pass' => 'pb-'.$pb_user[0].'-pass',
        'user_email' => $pb_user[0].'@pressbridge.test',
        'user_url' => '',
        'display_name' => $pb_user[0],
        'nickname' => $pb_user[0],
        'role' => $pb_user[1],
    ]));
}

$pb_caps_user = new WP_User($pb_role_ids['pbcaps']);
$pb_caps_user->add_cap('pb_custom_cap');
$pb_caps_user->add_cap('read', false);

(new WP_User($pb_role_ids['pbassign']))->add_role('author');
(new WP_User($pb_role_ids['pbremove']))->add_role('author');
(new WP_User($pb_role_ids['pbremove_twin']))->add_role('author');
(new WP_User($pb_role_ids['pbremove']))->remove_role('editor');

// A user's own level_N grant next to a role write: WordPress adds author to
// pblevel; pblevel_twin is left for the role-write test to do the same.
foreach (['pblevel', 'pblevel_twin'] as $pb_login) {
    (new WP_User($pb_role_ids[$pb_login]))->add_cap('level_8');
}
(new WP_User($pb_role_ids['pblevel']))->add_role('author');

// The definition is deleted after the user was given the role.
remove_role('pb_gone');

// Every user seeded here gets answers, twins included (before any test
// changes them), so role tests have WordPress's answer for each of them.
$pb_cap_logins = [
    'admin' => $pb_users['admin'],
    'editor1' => $pb_users['editor1'],
    'author1' => $pb_users['author1'],
    'subscriber1' => $pb_users['subscriber1'],
    'multi' => $pb_users['multi'],
] + $pb_role_ids;
$pb_cap_names = [
    'read', 'edit_posts', 'publish_posts', 'manage_options', 'upload_files', 'pb_custom_cap',
    'pb_role_cap', 'pb_gone_cap', 'level_7', 'level_3', 'editor', 'author', 'pb_gone',
    'do_not_allow', 'unfiltered_upload', 'unfiltered_html', 'edit_files', 'edit_plugins',
    'edit_themes', 'install_plugins', 'update_core', 'edit_users', 'create_users', 'delete_users',
    'level_8', 'level_10',
];
$pb_cap_evidence = [];
foreach ($pb_cap_logins as $pb_login => $pb_id) {
    foreach ($pb_cap_names as $pb_cap) {
        $pb_cap_evidence[$pb_login][$pb_cap] = (bool) user_can($pb_id, $pb_cap);
    }
}
update_option('pb_cap_evidence', $pb_cap_evidence);
update_option('pb_user_ids', $pb_role_ids);

// 13. Comment evidence, appended so the rows above keep their ids.
//     Two posts: one gets five comments written by wp_insert_comment (guest,
//     reply, pending, pingback, note), the twin stays empty. The ids, the
//     count WordPress reports and the stored comment_count go to the option
//     pb_comment_evidence.
$pb_evidence_post = $pb_post('pb-comment-evidence', 'PB Comment Evidence', '<p>Comment evidence.</p>', [
    'post_author' => $pb_users['admin'],
]);
$pb_twin_post = $pb_post('pb-comment-evidence-twin', 'PB Comment Evidence Twin', '<p>Comment evidence twin.</p>', [
    'post_author' => $pb_users['admin'],
]);
$pb_evidence_user = get_userdata($pb_users['editor1']);
$pb_evidence_comment = function ($row) use ($pb_fail, $pb_evidence_post, $pb_date) {
    return (int) $pb_fail('evidence comment', wp_insert_comment(array_merge([
        'comment_post_ID' => $pb_evidence_post,
        'comment_date' => $pb_date,
        'comment_date_gmt' => $pb_date,
    ], $row)));
};
$pb_evidence_guest = $pb_evidence_comment([
    'comment_author' => 'PB Guest',
    'comment_author_email' => 'guest@pressbridge.test',
    'comment_content' => 'PB evidence comment',
    'comment_approved' => 1,
]);
$pb_evidence_reply = $pb_evidence_comment([
    'user_id' => $pb_users['editor1'],
    'comment_author' => $pb_evidence_user->display_name,
    'comment_author_email' => $pb_evidence_user->user_email,
    'comment_author_url' => $pb_evidence_user->user_url,
    'comment_content' => 'PB evidence reply',
    'comment_parent' => $pb_evidence_guest,
    'comment_approved' => 1,
]);
$pb_evidence_pending = $pb_evidence_comment([
    'comment_author' => 'PB Pending',
    'comment_author_email' => 'pending@pressbridge.test',
    'comment_content' => 'PB pending comment',
    'comment_approved' => 0,
]);
$pb_evidence_pingback = $pb_evidence_comment([
    'comment_author' => 'PB Ping',
    'comment_author_url' => 'https://example.com/ping',
    'comment_content' => 'PB pingback',
    'comment_type' => 'pingback',
    'comment_approved' => 1,
]);
$pb_evidence_note = $pb_evidence_comment([
    'comment_author' => 'PB Note',
    'comment_content' => 'PB note',
    'comment_type' => 'note',
    'comment_approved' => 1,
]);
clean_post_cache($pb_evidence_post);
update_option('pb_comment_evidence', [
    'post' => $pb_evidence_post,
    'twin' => $pb_twin_post,
    'ids' => [
        'guest' => $pb_evidence_guest,
        'reply' => $pb_evidence_reply,
        'pending' => $pb_evidence_pending,
        'pingback' => $pb_evidence_pingback,
        'note' => $pb_evidence_note,
    ],
    'count' => (int) get_comments_number($pb_evidence_post),
    'stored' => (int) get_post($pb_evidence_post)->comment_count,
]);

// 14. Menu evidence, appended so the rows above keep their ids. More items
//     in the menu "Main": a third level, a page item with its own label, a
//     genre term, items whose target is a draft post or a trashed page, and
//     the menu assigned to the theme location "header". The manifest records
//     which of them WordPress lists for visitors.
$pb_menu_position = function () use ($wpdb, $pb_menu) {
    $pb_taxonomy_id = (int) $wpdb->get_var($wpdb->prepare("SELECT term_taxonomy_id FROM {$wpdb->term_taxonomy} WHERE term_id = %d AND taxonomy = 'nav_menu'", $pb_menu));

    return 1 + (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->term_relationships} WHERE term_taxonomy_id = %d", $pb_taxonomy_id));
};
$pb_sticky_item = (int) $wpdb->get_var($wpdb->prepare(
    "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_menu_item_object_id' WHERE p.post_type = 'nav_menu_item' AND m.meta_value = %s",
    (string) $pb_sticky
));
$pb_child_page = (int) $wpdb->get_var("SELECT ID FROM {$wpdb->posts} WHERE post_name = 'pb-child-page' AND post_type = 'page' AND post_status = 'publish'");
$pb_fiction = get_term_by('slug', 'pb-fiction', 'genre');
if ($pb_sticky_item === 0 || $pb_child_page === 0 || ! $pb_fiction) {
    WP_CLI::error('Seeding the menu evidence failed: the sticky post item, pb-child-page or pb-fiction is missing.');
}
$pb_item([
    'menu-item-type' => 'custom', 'menu-item-title' => 'PB Grandchild Link', 'menu-item-url' => 'https://example.com/pressbridge-grandchild',
    'menu-item-parent-id' => $pb_sticky_item, 'menu-item-position' => $pb_menu_position(),
]);
$pb_item([
    'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $pb_child_page,
    'menu-item-title' => 'PB Custom Label', 'menu-item-position' => $pb_menu_position(),
]);
$pb_item([
    'menu-item-type' => 'taxonomy', 'menu-item-object' => 'genre', 'menu-item-object-id' => (int) $pb_fiction->term_id,
    'menu-item-position' => $pb_menu_position(),
]);
// The draft post seeded in section 4 (pb-draft-post) is the draft target.
$pb_item([
    'menu-item-type' => 'post_type', 'menu-item-object' => 'post', 'menu-item-object-id' => $pb_draft_id,
    'menu-item-position' => $pb_menu_position(),
]);
$pb_trashed_page = $pb_post('pb-menu-trashed-target', 'PB Menu Trashed Target', '<p>A page in the trash.</p>', [
    'post_type' => 'page', 'post_author' => $pb_users['admin'], 'comment_status' => 'closed',
]);
$pb_fail('trash pb-menu-trashed-target', wp_trash_post($pb_trashed_page));
$pb_item([
    'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $pb_trashed_page,
    'menu-item-position' => $pb_menu_position(),
]);
set_theme_mod('nav_menu_locations', ['header' => $pb_menu]);

WP_CLI::success('Seeded the fixture site.');
