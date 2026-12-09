<?php

/*
 * Profile "multisite": a subdirectory network with a second site, network
 * users and users flagged as spam and deleted. Run by build.php on the main
 * site (--url=pressbridge.test) after the common seed, in three modes:
 *
 *   wp eval-file profiles/multisite.php seed
 *   wp eval-file profiles/multisite.php manifest <manifest.json>   adds "multisite"
 *   wp eval-file profiles/multisite.php normalise
 *
 * build.php has already turned the site into a network with
 * `wp core multisite-convert --base=/`. Everything here goes through public
 * WordPress functions. PHP 7.0 syntax. All text is neutral placeholder text
 * written for these fixtures.
 */

global $wpdb;

$pb_mode = isset($args[0]) ? $args[0] : '';

if (! is_multisite()) {
    WP_CLI::error('The multisite profile needs a network: multisite-convert did not run.');
}

$pb_fail = function ($what, $result) {
    if (is_wp_error($result) || ! $result) {
        $message = is_wp_error($result) ? $result->get_error_message() : 'no id returned';
        WP_CLI::error("Seeding {$what} failed: {$message}");
    }

    return $result;
};

$pb_date = '2026-01-01 10:00:00';
$pb_flags = ['spammer1' => 'spam', 'deleted1' => 'deleted'];

if ($pb_mode === 'seed') {
    $pb_network = get_network();
    $pb_admin = get_user_by('login', 'admin');

    if (! $pb_admin || ! is_super_admin($pb_admin->ID)) {
        WP_CLI::error('The installer admin should be the network super admin.');
    }

    // 1. Network users without a site, one flagged as spam and one as deleted.
    foreach ($pb_flags as $pb_login => $pb_flag) {
        $pb_id = (int) $pb_fail('user '.$pb_login, wpmu_create_user($pb_login, 'pb-'.$pb_login.'-pass', $pb_login.'@pressbridge.test'));

        if ($pb_flag === 'spam') {
            $pb_fail('spam flag', wp_update_user(['ID' => $pb_id, 'spam' => 1]));
        } else {
            // update_user_status() is deprecated since WordPress 5.3 and used
            // on purpose: no public replacement sets the deleted flag.
            update_user_status($pb_id, 'deleted', 1);
        }

        clean_user_cache($pb_id);
        if ((int) get_userdata($pb_id)->$pb_flag !== 1) {
            WP_CLI::error("User {$pb_login} is not flagged {$pb_flag}.");
        }
    }

    // 2. Site 2 at /site2/. WordPress writes its own sample content into the
    //    new site; it is not ours, so it is not recorded and is deleted below.
    $GLOBALS['pb_seeded_paused'] = true;
    $pb_site = (int) $pb_fail('site 2', wpmu_create_blog($pb_network->domain, $pb_network->path.'site2/', 'PB Site Two', $pb_admin->ID, [], $pb_network->id));
    $GLOBALS['pb_seeded_paused'] = false;

    if ($pb_site !== 2) {
        WP_CLI::error("The second site got blog id {$pb_site}, expected 2.");
    }

    switch_to_blog($pb_site);

    foreach ($wpdb->get_col("SELECT comment_ID FROM {$wpdb->comments}") as $pb_id) {
        wp_delete_comment((int) $pb_id, true);
    }
    foreach ($wpdb->get_col("SELECT ID FROM {$wpdb->posts}") as $pb_id) {
        wp_delete_post((int) $pb_id, true);
    }
    if (get_option('wp_page_for_privacy_policy') !== false) {
        update_option('wp_page_for_privacy_policy', 0);
    }

    // Site 2 content: a category, two posts, a page and an option.
    $pb_term = $pb_fail('site 2 category', wp_insert_term('PB Site Two News', 'category', ['slug' => 'pb-site-two-news']));
    $pb_site_post = function ($slug, $title, $type, $status) use ($pb_fail, $pb_date, $pb_admin, $pb_term) {
        return (int) $pb_fail("site 2 post {$slug}", wp_insert_post([
            'post_type' => $type,
            'post_status' => $status,
            'post_name' => $slug,
            'post_title' => $title,
            'post_content' => '<p>Content of '.$title.' on the second site.</p>',
            'post_excerpt' => '',
            'post_author' => $pb_admin->ID,
            'post_date' => $pb_date,
            'post_date_gmt' => $pb_date,
            'post_category' => $type === 'post' ? [(int) $pb_term['term_id']] : [],
            'comment_status' => 'closed',
            'ping_status' => 'closed',
        ], true));
    };
    $pb_site_post('pb-site2-post-one', 'PB Site Two Post One', 'post', 'publish');
    $pb_site_post('pb-site2-post-two', 'PB Site Two Post Two', 'post', 'draft');
    $pb_site_post('pb-site2-page', 'PB Site Two Page', 'page', 'publish');
    update_option('pb_site2_option', 'pb site two option value');

    // editor1 (from the common seed) is also a member of site 2.
    $pb_editor = get_user_by('login', 'editor1');
    $pb_fail('site 2 member', add_user_to_blog($pb_site, $pb_editor->ID, 'author'));

    restore_current_blog();

    // 3. Network options that hold WordPress's default texts for new sites
    //    and e-mails get our own short neutral text, whatever their length:
    //    that text is not ours. Only options WordPress stored are changed.
    //    (Long prose in any other option is deleted by build.php.)
    $pb_defaults = [
        'first_post' => 'PB placeholder for first_post.',
        'first_page' => 'PB placeholder for first_page.',
        'first_comment' => 'PB placeholder for first_comment.',
        'first_comment_author' => 'PB Commenter',
        'first_comment_url' => 'https://example.com/',
        'welcome_email' => 'PB placeholder for welcome_email.',
        'welcome_user_email' => 'PB placeholder for welcome_user_email.',
    ];
    foreach ($pb_defaults as $pb_key => $pb_value) {
        $pb_stored = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->sitemeta} WHERE site_id = %d AND meta_key = %s", $pb_network->id, $pb_key));
        if ((int) $pb_stored > 0) {
            update_network_option($pb_network->id, $pb_key, $pb_value);
            WP_CLI::log("Replaced WordPress's default text in network option {$pb_key}.");
        }
    }

    foreach (get_sites(['number' => 0]) as $pb_blog) {
        if ((int) $pb_blog->spam || (int) $pb_blog->deleted || (int) $pb_blog->archived) {
            WP_CLI::error("Site {$pb_blog->blog_id} was flagged; only users should be.");
        }
    }

    WP_CLI::success('Seeded the multisite network.');
} elseif ($pb_mode === 'manifest') {
    if (! isset($args[1])) {
        WP_CLI::error('Usage: wp eval-file profiles/multisite.php manifest <manifest.json>');
    }

    $pb_manifest = json_decode((string) file_get_contents($args[1]), true);
    if (! is_array($pb_manifest)) {
        WP_CLI::error('Could not read '.$args[1]);
    }

    $pb_sites = [];
    foreach (get_sites(['number' => 0, 'orderby' => 'id']) as $pb_blog) {
        switch_to_blog((int) $pb_blog->blog_id);
        $pb_posts = [];
        foreach ($wpdb->get_results("SELECT ID, post_name, post_type, post_status FROM {$wpdb->posts} WHERE post_type NOT IN ('revision', 'nav_menu_item', 'attachment') ORDER BY ID") as $pb_row) {
            $pb_posts[$pb_row->post_name] = ['id' => (int) $pb_row->ID, 'type' => $pb_row->post_type, 'status' => $pb_row->post_status];
        }
        $pb_sites[(string) $pb_blog->blog_id] = [
            'domain' => $pb_blog->domain,
            'path' => $pb_blog->path,
            'prefix' => $wpdb->get_blog_prefix((int) $pb_blog->blog_id),
            'posts' => $pb_posts,
        ];
        restore_current_blog();
    }

    $pb_logins = function ($column) use ($wpdb) {
        return array_values($wpdb->get_col("SELECT user_login FROM {$wpdb->users} WHERE {$column} = 1 ORDER BY ID"));
    };

    $pb_manifest['multisite'] = [
        'sites' => $pb_sites,
        'spam_users' => $pb_logins('spam'),
        'deleted_users' => $pb_logins('deleted'),
        'super_admins' => array_values(get_super_admins()),
    ];

    if ($pb_manifest['multisite']['spam_users'] !== ['spammer1'] || $pb_manifest['multisite']['deleted_users'] !== ['deleted1']) {
        WP_CLI::error('The spam and deleted users are not as seeded.');
    }

    if (file_put_contents($args[1], json_encode($pb_manifest)) === false) {
        WP_CLI::error('Could not write '.$args[1]);
    }

    WP_CLI::success('Added the multisite manifest.');
} elseif ($pb_mode === 'normalise') {
    // Network tables; each site's own tables (and the network's site
    // transients) are normalised by normalise.php, which build.php runs once
    // per site after this.
    $pb_query = function ($sql) use ($wpdb) {
        if ($wpdb->query($sql) === false || $wpdb->last_error !== '') {
            WP_CLI::error('Normalising failed: '.$wpdb->last_error);
        }
    };

    $pb_query($wpdb->prepare("UPDATE {$wpdb->blogs} SET registered = %s, last_updated = %s", $pb_date, $pb_date));
    $pb_query($wpdb->prepare("UPDATE {$wpdb->registration_log} SET date_registered = %s, IP = '127.0.0.1'", $pb_date));
    $pb_query($wpdb->prepare("UPDATE {$wpdb->signups} SET registered = %s, activated = %s", $pb_date, $pb_date));

    wp_cache_flush();

    WP_CLI::success('Normalised the network tables.');
} else {
    WP_CLI::error('Usage: wp eval-file profiles/multisite.php seed|manifest <file>|normalise');
}
