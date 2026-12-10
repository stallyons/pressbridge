<?php

/*
 * Profile "content": block markup, reusable blocks and classic content,
 * with the output WordPress gives for them. Run by build.php after the
 * common seed, in three modes:
 *
 *   wp eval-file profiles/content.php seed
 *   wp eval-file profiles/content.php manifest <manifest.json>
 *   wp eval-file profiles/content.php normalise                nothing to do
 *
 * seed: a reusable block (wp_block "pb-reusable"), a post using it
 * ("pb-blocks"), a reusable block that refers to itself ("pb-reusable-cycle")
 * with a post using it ("pb-cycle"), a classic post ("pb-classic"), and
 * reusable blocks in the draft, private, trash and password-protected states
 * ("pb-reusable-draft", "-private", "-trash", "-password"); then a page tree
 * for the path lookup ($pb_path_items), one post per excerpt sample
 * ("pb-excerpt-*") and the password posts ($pb_password_posts).
 *
 * manifest: adds the "content" key (the reusable block's ID, the seeded
 * posts' IDs by slug, and "path_ids": the path items' IDs by label) and runs
 * WordPress over the inputs defined below, writing seven files to
 * /tmp/pb-export/content/ (build.php copies them to tests/fixtures/content/).
 * Each file is {"wordpress": <version>, "samples": [...]}; the first four
 * hold {"name", "input", "output"} samples:
 *
 *   blocks.json   parse_blocks($input)
 *   autop.json    wpautop($input), at least 20 samples; names listed in
 *                 $pb_autop_without_br run wpautop($input, false) and carry
 *                 "br": false
 *   render.json   render_block() of each top-level block, concatenated.
 *                 Only blocks WordPress leaves as saved: the build fails if
 *                 an output differs from the blocks' saved HTML.
 *   content.json  the_content with only do_blocks (9) and wpautop (10); its
 *                 block samples use only the static blocks of render.json,
 *                 plus a core/block reference to the seeded pb-reusable;
 *                 also the pb-cycle post, a reference to each reusable
 *                 block in another state, and a core/shortcode block
 *   paths.json    {"name", "path", "type", "expected_id"}: the ID (one of
 *                 path_ids) get_page_by_path($path, OBJECT, $type)
 *                 returned, or null
 *   excerpts.json {"name", "post_content", "post_excerpt", "length",
 *                 "output", "post_password"?, "divergent"?}:
 *                 get_the_excerpt() of an excerpt post with only
 *                 wp_trim_excerpt hooked (no display filters) and no
 *                 wp-postpass_ cookie; "length" is the word limit in force;
 *                 "post_password" is set only for a protected post. Also
 *                 "registered_shortcodes": every shortcode registered
 *                 while recording
 *   passwords.json {"name", "slug", "stored", "required"}: the stored
 *                 post_password of a password post and what
 *                 post_password_required() returns for it with no
 *                 wp-postpass_ cookie
 *
 * Only public WordPress functions are called. Every input is neutral
 * placeholder text written for these fixtures. PHP 7.0 syntax.
 */

global $wpdb;

$pb_mode = isset($args[0]) ? $args[0] : '';

$pb_fail = function ($what, $result) {
    if (is_wp_error($result) || ! $result) {
        $message = is_wp_error($result) ? $result->get_error_message() : 'no id returned';
        WP_CLI::error("Seeding {$what} failed: {$message}");
    }

    return $result;
};

$pb_date = '2026-01-01 10:00:00';
$pb_slugs = [
    'pb-reusable' => 'wp_block',
    'pb-reusable-cycle' => 'wp_block',
    'pb-blocks' => 'post',
    'pb-cycle' => 'post',
    'pb-classic' => 'post',
    'pb-reusable-draft' => 'wp_block',
    'pb-reusable-private' => 'wp_block',
    'pb-reusable-trash' => 'wp_block',
    'pb-reusable-password' => 'wp_block',
];
// The reusable blocks seeded in a state other than published: slug => the
// post fields that set the state.
$pb_reusable_states = [
    'pb-reusable-draft' => ['post_status' => 'draft'],
    'pb-reusable-private' => ['post_status' => 'private'],
    'pb-reusable-trash' => ['post_status' => 'trash'],
    'pb-reusable-password' => ['post_password' => 'pb-placeholder'],
];

// The password posts: slug => post_password as written. "pb-classic"
// (no password) is recorded with them in passwords.json.
$pb_password_posts = [
    'pb-password-zero' => '0',
    'pb-password-abc' => 'abc',
];
foreach (array_keys($pb_password_posts) as $pb_slug) {
    $pb_slugs[$pb_slug] = 'post';
}

// The path lookup tree, seeded in this order: label => [type, slug as
// written, parent label or null, status ("trashed-by-wordpress": published,
// then trashed with wp_trash_post)]. The label is the item's key in
// the manifest's "path_ids". Duplicate slugs sit under different parents.
$pb_path_items = [
    'pb-about' => ['page', 'pb-about', null, 'publish'],
    'pb-about/pb-team' => ['page', 'pb-team', 'pb-about', 'publish'],
    'pb-about/pb-draft-child' => ['page', 'pb-draft-child', 'pb-about', 'draft'],
    'pb-private' => ['page', 'pb-private', null, 'private'],
    'pb-trashed' => ['page', 'pb-trashed', null, 'trash'],
    'pb-auto-draft' => ['page', 'pb-auto-draft', null, 'auto-draft'],
    'pb-other' => ['page', 'pb-other', null, 'publish'],
    'pb-about/pb-dup' => ['page', 'pb-dup', 'pb-about', 'publish'],
    'pb-other/pb-dup' => ['page', 'pb-dup', 'pb-other', 'publish'],
    'pb-dup' => ['page', 'pb-dup', null, 'publish'],
    'café' => ['page', 'café', null, 'publish'],
    'صفحة' => ['page', 'صفحة', null, 'publish'],
    'post:pb-about' => ['post', 'pb-about', null, 'publish'],
    'pb-about/pb-team/pb-lead' => ['page', 'pb-lead', 'pb-about/pb-team', 'publish'],
    // Published, then trashed through WordPress (wp_trash_post, as
    // "wp post delete" without --force), which renames the slug.
    'pb-trashed-wp' => ['page', 'pb-trashed-wp', null, 'trashed-by-wordpress'],
];
// The slug WordPress stores for a non-ASCII one: accents removed from Latin
// letters, other letters lower-case percent-encoded (observed on 7.1).
$pb_stored_slug = function ($slug) {
    $stored = ['café' => 'cafe', 'صفحة' => '%d8%b5%d9%81%d8%ad%d8%a9', 'pb-trashed-wp' => 'pb-trashed-wp__trashed'];

    return isset($stored[$slug]) ? $stored[$slug] : $slug;
};

// Posts for the excerpt samples: slug => [post_content, post_excerpt,
// post_password (optional, default '')]. All published posts, inserted
// after everything above.
$pb_long_text = "<!-- wp:paragraph -->\n<p>This placeholder paragraph exists only to show how an excerpt is trimmed. It repeats plain words so that the count is easy to follow from the start.</p>\n<!-- /wp:paragraph -->\n\n"
    ."<!-- wp:paragraph -->\n<p>A second paragraph block continues the text: one two three four five six seven eight nine ten, eleven twelve thirteen fourteen fifteen sixteen seventeen eighteen nineteen twenty, and a few more words to pass the default limit by a clear margin.</p>\n<!-- /wp:paragraph -->";
$pb_multibyte_words = ['café', 'naïve', 'façade', 'déjà', 'élève', 'نص', 'تجريبي', 'قصير'];
$pb_multibyte = [];
for ($pb_i = 0; $pb_i < 64; $pb_i++) {
    $pb_multibyte[] = $pb_multibyte_words[$pb_i % count($pb_multibyte_words)];
}
$pb_excerpt_posts = [
    'pb-excerpt-long' => [$pb_long_text, ''],
    'pb-excerpt-short' => ["<!-- wp:paragraph -->\n<p>A short placeholder post with only a few words.</p>\n<!-- /wp:paragraph -->", ''],
    'pb-excerpt-shortcodes' => [
        "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Heading with shortcodes below</h2>\n<!-- /wp:heading -->\n\n"
        ."<!-- wp:paragraph -->\n<p>Text before [pb_excerpt_box]words inside the registered shortcode[/pb_excerpt_box] and after it.</p>\n<!-- /wp:paragraph -->\n\n"
        ."<!-- wp:paragraph -->\n<p>A self-closing [pb_excerpt_box id=\"3\"/] registered shortcode and an [pb_unregistered id=\"4\"] one.</p>\n<!-- /wp:paragraph -->\n\n"
        ."<!-- wp:shortcode -->\n[pb_excerpt_box]Inside a shortcode block[/pb_excerpt_box]\n<!-- /wp:shortcode -->",
        '',
    ],
    'pb-excerpt-html' => [
        "Bread &amp; butter&nbsp;with <strong>bold</strong>, <em>italic</em> and <a href=\"https://example.com/\">a link</a>.\n\n"
        ."<p>A second paragraph with &lt;escaped&gt; tags, &quot;quoted&quot; words, a dash &#8211; here and caf&eacute;.</p>\n"
        ."<ul>\n<li>List item one</li>\n<li>List item two</li>\n</ul>",
        '',
    ],
    'pb-excerpt-manual' => [$pb_long_text, '<em>Manual</em> excerpt &amp; kept as written: '.implode(' ', array_fill(0, 60, 'word'))],
    'pb-excerpt-nested' => [
        "<!-- wp:group {\"layout\":{\"type\":\"constrained\"}} -->\n<div class=\"wp-block-group\"><!-- wp:columns -->\n<div class=\"wp-block-columns\"><!-- wp:column -->\n"
        ."<div class=\"wp-block-column\"><!-- wp:paragraph -->\n<p>Left column text.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column -->\n\n"
        ."<!-- wp:column -->\n<div class=\"wp-block-column\"><!-- wp:heading {\"level\":3} -->\n<h3 class=\"wp-block-heading\">Right column</h3>\n<!-- /wp:heading -->\n\n"
        ."<!-- wp:paragraph -->\n<p>Right column text.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:column --></div>\n<!-- /wp:columns -->\n\n"
        ."<!-- wp:paragraph -->\n<p>Paragraph inside the group, after the columns.</p>\n<!-- /wp:paragraph --></div>\n<!-- /wp:group -->\n\n"
        ."<!-- wp:paragraph -->\n<p>Top-level paragraph after the group.</p>\n<!-- /wp:paragraph -->",
        '',
    ],
    'pb-excerpt-image' => ["<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://example.com/pb.png\" alt=\"Placeholder image\"/><figcaption class=\"wp-element-caption\">An image caption</figcaption></figure>\n<!-- /wp:image -->", ''],
    'pb-excerpt-shortcode-block' => [
        "<!-- wp:paragraph -->
<p>A paragraph before the shortcode block.</p>
<!-- /wp:paragraph -->

"
        ."<!-- wp:shortcode -->
[pb_unregistered id=\"5\"]Text inside an unregistered shortcode[/pb_unregistered]
<!-- /wp:shortcode -->

"
        ."<!-- wp:paragraph -->
<p>A paragraph after it.</p>
<!-- /wp:paragraph -->",
        '',
    ],
    'pb-excerpt-dynamic' => ['<!-- wp:latest-posts {"postsToShow":3} /-->', ''],
    'pb-excerpt-multibyte' => ["<!-- wp:paragraph -->\n<p>".implode(' ', $pb_multibyte)."</p>\n<!-- /wp:paragraph -->", ''],
    'pb-excerpt-more' => ["Text before the more tag in a classic post.\n\n<!--more-->\n\nText after the more tag, which a reader sees on the full post only.", ''],
];
// One post per block type: the block between two paragraphs, so the
// recording shows whether that block's text reaches the excerpt.
$pb_excerpt_blocks = [
    'list' => "<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>First list item<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>Nested list item</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list --></li>\n<!-- /wp:list-item -->\n\n<!-- wp:list-item -->\n<li>Second list item</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->",
    'quote' => "<!-- wp:quote -->\n<blockquote class=\"wp-block-quote\"><!-- wp:paragraph -->\n<p>Quoted placeholder text.</p>\n<!-- /wp:paragraph --><cite>Quote citation</cite></blockquote>\n<!-- /wp:quote -->",
    'pullquote' => "<!-- wp:pullquote -->\n<figure class=\"wp-block-pullquote\"><blockquote><p>Pullquote placeholder text.</p><cite>Pullquote citation</cite></blockquote></figure>\n<!-- /wp:pullquote -->",
    'table' => "<!-- wp:table -->\n<figure class=\"wp-block-table\"><table><tbody><tr><td>Cell one</td><td>Cell two</td></tr></tbody></table><figcaption class=\"wp-element-caption\">Table caption</figcaption></figure>\n<!-- /wp:table -->",
    'preformatted' => "<!-- wp:preformatted -->\n<pre class=\"wp-block-preformatted\">Preformatted placeholder text</pre>\n<!-- /wp:preformatted -->",
    'code' => "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>code placeholder text</code></pre>\n<!-- /wp:code -->",
    'verse' => "<!-- wp:verse -->\n<pre class=\"wp-block-verse\">Verse line one\nVerse line two</pre>\n<!-- /wp:verse -->",
    'buttons' => "<!-- wp:buttons -->\n<div class=\"wp-block-buttons\"><!-- wp:button -->\n<div class=\"wp-block-button\"><a class=\"wp-block-button__link wp-element-button\" href=\"https://example.com/\">Button label</a></div>\n<!-- /wp:button --></div>\n<!-- /wp:buttons -->",
    'image-caption' => "<!-- wp:image -->\n<figure class=\"wp-block-image\"><img src=\"https://example.com/pb.png\" alt=\"Placeholder image\"/><figcaption class=\"wp-element-caption\">Image caption text</figcaption></figure>\n<!-- /wp:image -->",
    'details' => "<!-- wp:details -->\n<details class=\"wp-block-details\"><summary>Details summary</summary><!-- wp:paragraph -->\n<p>Details hidden text.</p>\n<!-- /wp:paragraph --></details>\n<!-- /wp:details -->",
    'media-text' => "<!-- wp:media-text -->\n<div class=\"wp-block-media-text is-stacked-on-mobile\"><figure class=\"wp-block-media-text__media\"></figure><div class=\"wp-block-media-text__content\"><!-- wp:paragraph -->\n<p>Media text placeholder.</p>\n<!-- /wp:paragraph --></div></div>\n<!-- /wp:media-text -->",
    'cover' => "<!-- wp:cover {\"dimRatio\":50} -->\n<div class=\"wp-block-cover\"><span aria-hidden=\"true\" class=\"wp-block-cover__background has-background-dim\"></span><div class=\"wp-block-cover__inner-container\"><!-- wp:paragraph -->\n<p>Cover inner text.</p>\n<!-- /wp:paragraph --></div></div>\n<!-- /wp:cover -->",
    'html' => "<!-- wp:html -->\n<div>Custom HTML block text</div>\n<!-- /wp:html -->",
    'separator' => "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->",
    'spacer' => "<!-- wp:spacer -->\n<div style=\"height:100px\" aria-hidden=\"true\" class=\"wp-block-spacer\"></div>\n<!-- /wp:spacer -->",
    'custom' => "<!-- wp:pb/custom -->\n<div class=\"wp-block-pb-custom\">Custom static block text</div>\n<!-- /wp:pb/custom -->",
];
foreach ($pb_excerpt_blocks as $pb_block_name => $pb_block_markup) {
    $pb_excerpt_posts['pb-excerpt-block-'.$pb_block_name] = [
        "<!-- wp:paragraph -->\n<p>Paragraph before the block.</p>\n<!-- /wp:paragraph -->\n\n"
        .$pb_block_markup."\n\n"
        ."<!-- wp:paragraph -->\n<p>Paragraph after the block.</p>\n<!-- /wp:paragraph -->",
        '',
    ];
}
$pb_excerpt_posts['pb-excerpt-script-style'] = [
    "<p>Text before the script.</p>\n<script>var pbHidden = 'script text';</script>\n<style>.pb-hidden { color: red; }</style>\n<p>Text after the style.</p>",
    '',
];
// Password-protected posts, without and with a manual excerpt.
$pb_excerpt_posts['pb-excerpt-protected'] = [$pb_long_text, '', 'abc'];
$pb_excerpt_posts['pb-excerpt-protected-manual'] = [$pb_long_text, 'Manual excerpt of a password-protected post.', 'abc'];
// Multi-page posts: a short first page (under 55 words), then a long second
// page, split by a classic <!--nextpage--> and by a page-break block.
$pb_long_page = 'The second page is long: '.implode(' ', array_fill(0, 70, 'page'));
$pb_excerpt_posts['pb-excerpt-multipage'] = ["A short first page of a classic multi-page post.\n\n<!--nextpage-->\n\n".$pb_long_page, ''];
$pb_excerpt_posts['pb-excerpt-multipage-blocks'] = [
    "<!-- wp:paragraph -->\n<p>A short first page of a block multi-page post.</p>\n<!-- /wp:paragraph -->\n\n"
    ."<!-- wp:nextpage -->\n<!--nextpage-->\n<!-- /wp:nextpage -->\n\n"
    ."<!-- wp:paragraph -->\n<p>".$pb_long_page."</p>\n<!-- /wp:paragraph -->",
    '',
];
foreach (array_keys($pb_excerpt_posts) as $pb_slug) {
    $pb_slugs[$pb_slug] = 'post';
}
// excerpts.json: sample name => [post slug, word limit set through the
// excerpt_length filter, or null for WordPress's default].
$pb_excerpt_samples = [
    'long' => ['pb-excerpt-long', null],
    'short' => ['pb-excerpt-short', null],
    'blocks-and-shortcodes' => ['pb-excerpt-shortcodes', null],
    'html-and-entities' => ['pb-excerpt-html', null],
    'manual-excerpt' => ['pb-excerpt-manual', null],
    'nested-blocks' => ['pb-excerpt-nested', null],
    'image-only' => ['pb-excerpt-image', null],
    'unregistered-shortcode-block' => ['pb-excerpt-shortcode-block', null],
    'dynamic-block-only' => ['pb-excerpt-dynamic', null],
    'multibyte' => ['pb-excerpt-multibyte', null],
    'more-tag' => ['pb-excerpt-more', null],
    'long-length-20' => ['pb-excerpt-long', 20],
];
foreach (array_keys($pb_excerpt_blocks) as $pb_block_name) {
    $pb_excerpt_samples['block-'.$pb_block_name] = ['pb-excerpt-block-'.$pb_block_name, null];
}
$pb_excerpt_samples['script-and-style'] = ['pb-excerpt-script-style', null];
$pb_excerpt_samples['protected'] = ['pb-excerpt-protected', null];
$pb_excerpt_samples['protected-manual-excerpt'] = ['pb-excerpt-protected-manual', null];
$pb_excerpt_samples['multi-page'] = ['pb-excerpt-multipage', null];
$pb_excerpt_samples['multi-page-blocks'] = ['pb-excerpt-multipage-blocks', null];

if ($pb_mode === 'seed') {
    $pb_author = (int) get_user_by('login', 'admin')->ID;

    // Inserts a post and checks WordPress stored the content unchanged.
    $pb_insert = function ($slug, $type, $title, $content, $fields = []) use ($pb_fail, $pb_author, $pb_date) {
        $id = (int) $pb_fail($type.' '.$slug, wp_insert_post(wp_slash($fields + [
            'post_type' => $type,
            'post_status' => 'publish',
            'post_name' => $slug,
            'post_title' => $title,
            'post_content' => $content,
            'post_excerpt' => '',
            'post_author' => $pb_author,
            'post_date' => $pb_date,
            'post_date_gmt' => $pb_date,
            'comment_status' => 'closed',
            'ping_status' => 'closed',
        ]), true));

        return $id;
    };
    $pb_check = function ($id, $content) {
        clean_post_cache($id);
        if (get_post_field('post_content', $id, 'raw') !== $content) {
            WP_CLI::error("Post {$id} was not stored as written.");
        }
    };

    // Static blocks only (heading, html, list) in every post below: WordPress
    // renders them as saved, so resolved references are reproducible.
    $pb_reusable_content = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Heading from the reusable block</h2>\n<!-- /wp:heading -->\n\n"
        ."<!-- wp:html -->\n<div class=\"pb-reused\">HTML from the reusable block.</div>\n<!-- /wp:html -->";
    $pb_reusable = $pb_insert('pb-reusable', 'wp_block', 'PB Reusable', $pb_reusable_content);
    $pb_check($pb_reusable, $pb_reusable_content);

    $pb_blocks_content = "<!-- wp:html -->\n<div class=\"pb-before\">HTML before the reusable block.</div>\n<!-- /wp:html -->\n\n"
        ."<!-- wp:block {\"ref\":{$pb_reusable}} /-->\n\n"
        ."<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">A heading after it</h2>\n<!-- /wp:heading -->\n\n"
        ."<!-- wp:list -->\n<ul class=\"wp-block-list\"><!-- wp:list-item -->\n<li>First item</li>\n<!-- /wp:list-item -->\n\n<!-- wp:list-item -->\n<li>Second item</li>\n<!-- /wp:list-item --></ul>\n<!-- /wp:list -->";
    $pb_blocks = $pb_insert('pb-blocks', 'post', 'PB Blocks', $pb_blocks_content);
    $pb_check($pb_blocks, $pb_blocks_content);

    // The cycle: the reusable block's content refers to its own ID, so it
    // is written once its ID is known (a direct update: no revision).
    $pb_cycle_block = $pb_insert('pb-reusable-cycle', 'wp_block', 'PB Reusable Cycle', '');
    $pb_cycle_block_content = "<!-- wp:html -->\n<div class=\"pb-cycle-block\">HTML from the block that includes itself.</div>\n<!-- /wp:html -->\n\n<!-- wp:block {\"ref\":{$pb_cycle_block}} /-->";
    if ($wpdb->update($wpdb->posts, ['post_content' => $pb_cycle_block_content], ['ID' => $pb_cycle_block]) !== 1) {
        WP_CLI::error('Could not write the content of pb-reusable-cycle.');
    }
    $pb_check($pb_cycle_block, $pb_cycle_block_content);

    $pb_cycle_content = "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Heading before the cycle</h2>\n<!-- /wp:heading -->\n\n<!-- wp:block {\"ref\":{$pb_cycle_block}} /-->";
    $pb_cycle = $pb_insert('pb-cycle', 'post', 'PB Cycle', $pb_cycle_content);
    $pb_check($pb_cycle, $pb_cycle_content);

    $pb_classic_content = "A classic post without blocks.\nThis line follows a single line break.\n\nA second paragraph after a blank line.";
    $pb_classic = $pb_insert('pb-classic', 'post', 'PB Classic', $pb_classic_content);
    $pb_check($pb_classic, $pb_classic_content);

    // Reusable blocks in each other state, inserted last so the IDs above
    // stay as they were. Their slugs must be stored as written: the
    // manifest finds them by slug.
    foreach ($pb_reusable_states as $pb_slug => $pb_fields) {
        $pb_state = substr($pb_slug, strlen('pb-reusable-'));
        $pb_state_content = "<!-- wp:html -->\n<div class=\"pb-reused-{$pb_state}\">HTML from the {$pb_state} reusable block.</div>\n<!-- /wp:html -->";
        $pb_state_id = $pb_insert($pb_slug, 'wp_block', 'PB Reusable '.ucfirst($pb_state), $pb_state_content, $pb_fields);
        $pb_check($pb_state_id, $pb_state_content);
        if (get_post_field('post_name', $pb_state_id, 'raw') !== $pb_slug) {
            WP_CLI::error("The {$pb_state} reusable block was not stored with the slug {$pb_slug}.");
        }
    }

    // The path lookup tree, after everything above so its IDs stay. Each
    // slug must be stored as $pb_stored_slug says: duplicates under
    // different parents keep their slug.
    $pb_path_ids = [];
    foreach ($pb_path_items as $pb_label => $pb_item) {
        list($pb_type, $pb_slug, $pb_parent, $pb_status) = $pb_item;
        $pb_id = $pb_insert($pb_slug, $pb_type, 'PB Path '.$pb_label, 'Placeholder text of a page found by its path.', [
            'post_status' => $pb_status === 'trashed-by-wordpress' ? 'publish' : $pb_status,
            'post_parent' => $pb_parent === null ? 0 : $pb_path_ids[$pb_parent],
        ]);
        if ($pb_status === 'trashed-by-wordpress') {
            $pb_fail('trash '.$pb_label, wp_trash_post($pb_id));
            clean_post_cache($pb_id);
        }
        $pb_stored = get_post_field('post_name', $pb_id, 'raw');
        if ($pb_stored !== $pb_stored_slug($pb_slug)) {
            WP_CLI::error("The {$pb_type} {$pb_label} was stored with the slug {$pb_stored}, not ".$pb_stored_slug($pb_slug).'.');
        }
        $pb_path_ids[$pb_label] = $pb_id;
    }

    // The excerpt posts, last.
    foreach ($pb_excerpt_posts as $pb_slug => $pb_post) {
        $pb_password = isset($pb_post[2]) ? $pb_post[2] : '';
        $pb_id = $pb_insert($pb_slug, 'post', 'PB Excerpt '.substr($pb_slug, strlen('pb-excerpt-')), $pb_post[0], ['post_excerpt' => $pb_post[1], 'post_password' => $pb_password]);
        $pb_check($pb_id, $pb_post[0]);
        if (get_post_field('post_excerpt', $pb_id, 'raw') !== $pb_post[1]) {
            WP_CLI::error("The excerpt of {$pb_slug} was not stored as written.");
        }
        if (get_post_field('post_password', $pb_id, 'raw') !== $pb_password) {
            WP_CLI::error("The password of {$pb_slug} was not stored as written.");
        }
    }

    // The password posts, last.
    foreach ($pb_password_posts as $pb_slug => $pb_password) {
        $pb_id = $pb_insert($pb_slug, 'post', 'PB Password '.substr($pb_slug, strlen('pb-password-')), 'Placeholder text of a password-protected post.', ['post_password' => $pb_password]);
        clean_post_cache($pb_id);
        if (get_post_field('post_password', $pb_id, 'raw') !== $pb_password) {
            WP_CLI::error("The password of {$pb_slug} was not stored as written.");
        }
    }

    WP_CLI::success("Seeded the content posts (reusable {$pb_reusable}, cycle {$pb_cycle_block}).");

    return;
}

if ($pb_mode === 'normalise') {
    WP_CLI::success('Nothing to normalise for the content profile.');

    return;
}

if ($pb_mode !== 'manifest' || ! isset($args[1])) {
    WP_CLI::error('Usage: wp eval-file profiles/content.php seed|manifest <manifest.json>|normalise');
}

$pb_manifest = json_decode((string) file_get_contents($args[1]), true);
if (! is_array($pb_manifest)) {
    WP_CLI::error('Could not read '.$args[1]);
}

// 1. The manifest key: seeded post IDs by slug.
$pb_ids = [];
foreach ($pb_slugs as $pb_slug => $pb_type) {
    // Any status: some reusable blocks are drafts, private or trashed.
    $pb_id = $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s", $pb_slug, $pb_type));
    if (! $pb_id) {
        WP_CLI::error("The seed has no {$pb_type} {$pb_slug}.");
    }
    $pb_ids[$pb_slug] = (int) $pb_id;
}
ksort($pb_ids);

// The path lookup items by label, found through their stored slug, type
// and parent.
$pb_path_ids = [];
foreach ($pb_path_items as $pb_label => $pb_item) {
    list($pb_type, $pb_slug, $pb_parent) = $pb_item;
    $pb_parent_id = $pb_parent === null ? 0 : $pb_path_ids[$pb_parent];
    $pb_found = $wpdb->get_col($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_name = %s AND post_type = %s AND post_parent = %d", $pb_stored_slug($pb_slug), $pb_type, $pb_parent_id));
    if (count($pb_found) !== 1) {
        WP_CLI::error("The seed has ".count($pb_found)." {$pb_type} items for {$pb_label}, not one.");
    }
    $pb_path_ids[$pb_label] = (int) $pb_found[0];
}
ksort($pb_path_ids);

$pb_manifest['content'] = [
    'reusable_block_id' => $pb_ids['pb-reusable'],
    'post_ids' => $pb_ids,
    'path_ids' => $pb_path_ids,
];

if (file_put_contents($args[1], json_encode($pb_manifest)) === false) {
    WP_CLI::error('Could not write '.$args[1]);
}

// 2. Inputs. Nowdoc closers stay in column 0 (PHP 7.0).

$pb_blocks_inputs = [
    'empty' => '',
    'whitespace-only' => "\n\n  \n",
    'classic-html' => "<p>Plain classic text.</p>\n\n<p>No block comments here.</p>",
    'single-paragraph' => "<!-- wp:paragraph -->\n<p>A single paragraph block.</p>\n<!-- /wp:paragraph -->",
    'freeform-between-blocks' => <<<'PB'
Loose text before the blocks.

<!-- wp:paragraph -->
<p>First block.</p>
<!-- /wp:paragraph -->

<p>Loose HTML between blocks.</p>

<!-- wp:paragraph -->
<p>Second block.</p>
<!-- /wp:paragraph -->
Loose text after the blocks.
PB
    ,
    'nested' => <<<'PB'
<!-- wp:group {"layout":{"type":"constrained"}} -->
<div class="wp-block-group"><!-- wp:columns -->
<div class="wp-block-columns"><!-- wp:column -->
<div class="wp-block-column"><!-- wp:paragraph -->
<p>Left column.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column -->

<!-- wp:column {"width":"33%"} -->
<div class="wp-block-column" style="flex-basis:33%"><!-- wp:heading {"level":3} -->
<h3 class="wp-block-heading">Right column</h3>
<!-- /wp:heading -->

<!-- wp:paragraph -->
<p>Right column text.</p>
<!-- /wp:paragraph --></div>
<!-- /wp:column --></div>
<!-- /wp:columns --></div>
<!-- /wp:group -->
PB
    ,
    'self-closing' => '<!-- wp:latest-posts /-->',
    'self-closing-with-attributes' => '<!-- wp:latest-posts {"postsToShow":3,"displayPostDate":true,"order":"desc"} /-->',
    'self-closing-variants' => <<<'PB'
<!-- wp:spacer /-->
<!-- wp:spacer {"height":"20px"}/-->
<!-- wp:archives {"displayAsDropdown":false} /-->
<!-- wp:spacer -->
<!-- /wp:spacer -->
PB
    ,
    'void-blocks-between-static' => <<<'PB'
<!-- wp:paragraph -->
<p>Before the void block.</p>
<!-- /wp:paragraph -->

<!-- wp:latest-comments {"commentsToShow":2} /-->

<!-- wp:paragraph -->
<p>After the void block.</p>
<!-- /wp:paragraph -->
PB
    ,
    'namespaced-block' => <<<'PB'
<!-- wp:pb-plugin/card {"title":"Card title"} -->
<div class="pb-card">Card body</div>
<!-- /wp:pb-plugin/card -->
PB
    ,
    'attribute-types' => '<!-- wp:pb/types {"text":"value","int":42,"float":1.5,"whole":2.0,"negative":-3,"exponent":1e3,"yes":true,"no":false,"none":null,"list":[1,"two",{"three":3}],"object":{"nested":{"deep":"yes"}},"emptyObject":{},"emptyList":[]} /-->',
    // %uXXXX% stands for a JSON escape (backslash, "u", four hex digits); it
    // is turned into those ASCII bytes below, so the inputs hold the escapes
    // exactly as the editor saves them.
    'escaped-json' => <<<'PB'
<!-- wp:paragraph {"escaped":"caf%u00e9% %u003c%b%u003e% %u0026% %u0022%quoted%u0022% %u002d%%u002d%%u003e%"} -->
<p>Escaped characters in attributes.</p>
<!-- /wp:paragraph -->
PB
    ,
    'raw-unicode-json' => <<<'PB'
<!-- wp:paragraph {"raw":"naïve 日本語 😀"} -->
<p>Raw unicode attributes.</p>
<!-- /wp:paragraph -->
PB
    ,
    'mixed-raw-and-escaped-json' => <<<'PB'
<!-- wp:paragraph {"escaped":"caf%u00e9% %u003c%b%u003e%","raw":"naïve 日本語","slashes":"a\/b \\ c","emoji":"%ud83d%%ude00%"} -->
<p>Raw and escaped attributes together.</p>
<!-- /wp:paragraph -->
PB
    ,
    'accent-escape-json' => '<!-- wp:paragraph {"escaped":"caf%u00e9%"} /-->',
    'angle-escapes-json' => '<!-- wp:paragraph {"escaped":"%u003c%b%u003e%"} /-->',
    'ampersand-escape-json' => '<!-- wp:paragraph {"escaped":"a %u0026% b"} /-->',
    'unicode-quote-escape-self-closing' => '<!-- wp:pb/note {"text":"say %u0022%hello%u0022%"} /-->',
    'backslash-quote-escape-self-closing' => '<!-- wp:pb/note {"text":"say \"hello\""} /-->',
    'comment-closer-escaped-json' => <<<'PB'
<!-- wp:paragraph {"text":"before %u002d%%u002d%%u003e% after"} -->
<p>An escaped comment closer in attributes.</p>
<!-- /wp:paragraph -->
PB
    ,
    'raw-comment-closer-in-json' => <<<'PB'
<!-- wp:paragraph {"text":"before --> after"} -->
<p>A raw comment closer in attributes.</p>
<!-- /wp:paragraph -->
PB
    ,
    'slash-escapes-json' => <<<'PB'
<!-- wp:paragraph {"slashes":"a\/b \\ c"} -->
<p>Slash escapes in attributes.</p>
<!-- /wp:paragraph -->
PB
    ,
    'surrogate-pair-json' => '<!-- wp:paragraph {"emoji":"%ud83d%%ude00%"} /-->',
    'invalid-json' => <<<'PB'
<!-- wp:paragraph {"align":} -->
<p>Broken attributes.</p>
<!-- /wp:paragraph -->
PB
    ,
    'json-not-object' => <<<'PB'
<!-- wp:paragraph ["a","b"] -->
<p>Attributes are a list.</p>
<!-- /wp:paragraph -->
PB
    ,
    'unclosed-block' => "<!-- wp:paragraph -->\n<p>This block is never closed.</p>",
    'unclosed-outer-block' => <<<'PB'
<!-- wp:group -->
<div class="wp-block-group"><!-- wp:paragraph -->
<p>The inner block is closed.</p>
<!-- /wp:paragraph --></div>
PB
    ,
    'stray-closer' => "<p>Before the stray closer.</p>\n<!-- /wp:paragraph -->\n<p>After the stray closer.</p>",
    'stray-closer-after-block' => <<<'PB'
<!-- wp:paragraph -->
<p>A closed block.</p>
<!-- /wp:paragraph -->
<!-- /wp:paragraph -->
<p>Trailing text.</p>
PB
    ,
    'stray-closer-then-block' => '<!-- /wp:paragraph --><!-- wp:paragraph --><p>A</p><!-- /wp:paragraph -->',
    'closer-with-attrs' => "<!-- wp:paragraph -->\n<p>Closed by a closer with attributes.</p>\n<!-- /wp:paragraph {\"a\":1} -->\n<p>After it.</p>",
    'mismatched-closer' => <<<'PB'
<!-- wp:group -->
<div class="wp-block-group"><!-- wp:paragraph -->
<p>Closed with the wrong name.</p>
<!-- /wp:heading --></div>
<!-- /wp:group -->
PB
    ,
    'core-block-ref' => <<<'PB'
<!-- wp:paragraph -->
<p>Before the reference.</p>
<!-- /wp:paragraph -->

<!-- wp:block {"ref":123} /-->
PB
    ,
    'acf-block' => '<!-- wp:acf/pb-testimonial {"name":"acf/pb-testimonial","data":{"pb_quote":"A short placeholder quote.","_pb_quote":"field_pb_quote","pb_person":"PB Person","_pb_person":"field_pb_person"},"mode":"preview"} /-->',
    'non-block-comments' => <<<'PB'
<!-- a plain comment -->
<!--wp:paragraph-->
<p>No spaces inside the delimiters.</p>
<!--/wp:paragraph-->
<!-- wp:Paragraph -->
<p>Upper-case name.</p>
<!-- /wp:Paragraph -->
<!-- wp:2col -->
<p>Name starts with a digit.</p>
<!-- /wp:2col -->
PB
    ,
    'extra-whitespace' => <<<'PB'
<!--   wp:paragraph    {"dropCap":true}   -->
<p>Extra spaces in the delimiters.</p>
<!--   /wp:paragraph   -->
PB
    ,
];

$pb_autop_inputs = [
    'paragraphs' => "First paragraph of text.\n\nSecond paragraph of text.\n\n\n\nThird paragraph after several blank lines.",
    'single-breaks' => "Line one\nLine two\nLine three",
    'existing-paragraphs' => "<p>Already wrapped.</p>\n\nNot wrapped yet.\n<br>\nAfter a manual break.",
    'div' => "<div>Inside a div</div>\n\nText after the div.\n<div class=\"pb-box\">\nLine a\nLine b\n</div>",
    'table' => "<table>\n<tr>\n<td>Cell one</td>\n<td>Cell two\nsecond line</td>\n</tr>\n</table>\n\nText after the table.",
    'list' => "Intro line.\n<ul>\n<li>One</li>\n<li>Two</li>\n</ul>\nOutro line.",
    'blockquote' => "<blockquote>Quoted line one\nQuoted line two\n\nQuoted second paragraph</blockquote>\n\nText after the quote.",
    'headings' => "<h1>Heading one</h1>\nText under one.\n<h2>Heading two</h2>\n\n<h3>Heading three</h3>\n<h4>Heading four</h4>\n<h5>Heading five</h5>\n<h6>Heading six</h6>\nLast text.",
    'hr' => "Above the rule.\n<hr>\nBelow the rule.\n\n<hr />\n\nAfter the second rule.",
    'figure' => "<figure class=\"pb-figure\"><img src=\"https://example.com/pb.png\" alt=\"\" />\n<figcaption>A caption</figcaption></figure>\n\nText after the figure.",
    'pre' => "Before the code.\n\n<pre>line one\n\nline three\n    indented</pre>\n\nAfter the code.",
    'inline-tags' => "Some <strong>bold</strong> and <em>italic</em>\ntext with <a href=\"https://example.com/\">a link</a> and <code>code</code>.\n\n<span>A span line.</span>",
    'comments' => "<!-- a comment -->\nText after a comment.\n\n<!-- another comment -->\n\nText after the second comment.",
    'script-and-style' => "<script>var pbA = 1;\n\nvar pbB = 2;</script>\n\n<style>.pb {\n\ncolor: red; }</style>\n\nText after.",
    'mixed-line-endings' => "Line one\r\nLine two\r\n\r\nNew paragraph\rOld line ending\n\nLast paragraph.",
    'surrounding-whitespace' => "\n\n   Padded text   \n\n\t",
    'shortcode-lines' => "[pb_shortcode]\n\nText between shortcodes.\n\n[pb_box]Inside the box[/pb_box]\n[pb_inline id=\"3\"] followed by text.",
    'nested-lists' => "<ul>\n<li>Outer one\n<ul>\n<li>Inner one</li>\n<li>Inner two</li>\n</ul>\n</li>\n<li>Outer two</li>\n</ul>\n\n<ol>\n<li>Numbered</li>\n</ol>",
    'split-tag-attributes' => "Text with <a\nhref=\"https://example.com/\">a split tag</a>\nnext line.\n\n<img\nsrc=\"https://example.com/pb.png\" alt=\"\">",
    'empty' => '',
    'text-after-heading-before-div-close' => "<div class=\"pb-x\">
<h2>Title</h2>
Body text
</div>",
    'div-blank-line' => "<div>Para A

Para B</div>",
    'section-blank-line' => "<section>Para A

Para B</section>",
    'list-item-blank-line' => "<ul>
<li>Item A

Item B</li>
</ul>",
    'cell-with-list' => "<table>
<tr>
<td>Cell text
<ul><li>a</li></ul></td>
</tr>
</table>",
    'div-with-list' => "<div>Intro text
<ul><li>a</li></ul></div>",
    'text-before-div-close' => "<div>
Text line
</div>",
    'details' => "<details><summary>More</summary>
Body text
</details>",
    'select' => "<form>
<select>
<option>a</option>
<option>b</option>
</select>
</form>",
    'inline-svg' => "Text with <svg>
<circle r=\"1\"/>
</svg> inline.
Next line.",
    'inline-math' => "Text with <math>
<mi>x</mi>
</math> inline.
Next line.",
    'trailing-spaces' => "Line with trailing spaces   
Next line.",
    'figcaption-then-newline' => "<figure><img src=\"https://example.com/pb.png\" alt=\"\" /><figcaption>A caption</figcaption>
</figure>",
    'blockquote-blank-lines' => "<blockquote>

Quoted text

</blockquote>",
    'without-line-breaks' => "Line one
Line two<br>
Line three<br/>

Second paragraph
and its second line.",
    'without-line-breaks-trailing-spaces' => "Line with trailing spaces   
Next line.",
    'trailing-spaces-next-to-tags' => "<div>   
Text   
</div>",
    'cell-blank-line' => "<table><tr><td>A\n\nB</td></tr></table>",
    'div-blank-line-inline-markup' => "<div>A\n\nB <em>x</em></div>",
    'address-blank-line' => "<address>A\n\nB</address>",
    'form-blank-line' => "<form>A\n\nB</form>",
    'table-colgroup' => "<table>\n<colgroup>\n<col span=\"2\">\n<col>\n</colgroup>\n<tr>\n<td>A</td>\n</tr>\n</table>",
    'map-area' => "<map name=\"m\">\n<area shape=\"rect\">\n</map>",
    'prefix-tags-mid-line' => "Lead <link rel=\"x\">\nTail one\nLead <param name=\"x\">\nTail two\nLead <menuitem>\nTail three",
    'prefix-tags-line-start' => "<link rel=\"x\">\nText one\n\n<param name=\"x\">\nText two\n\n<menuitem>\nText three\n\nLead\n<link rel=\"x\">\nLead\n<param name=\"x\">\nLead\n<menuitem>\nEnd",
];
$pb_autop_without_br = ['without-line-breaks', 'without-line-breaks-trailing-spaces'];

// One sample per probe over many elements: whether an element starts its own
// paragraph, and whether a newline next to its tags becomes <br />.
$pb_autop_elements = ['address', 'article', 'aside', 'audio', 'canvas', 'caption', 'center', 'dd', 'details', 'dialog', 'dl', 'dt', 'embed', 'fieldset', 'figcaption', 'figure', 'footer', 'form', 'header', 'hgroup', 'iframe', 'legend', 'main', 'map', 'menu', 'nav', 'noscript', 'object', 'ol', 'output', 'p', 'section', 'select', 'source', 'summary', 'table', 'tbody', 'td', 'textarea', 'tfoot', 'th', 'thead', 'tr', 'track', 'ul', 'li', 'video'];
$pb_autop_elements_more = ['h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'colgroup', 'style', 'script', 'svg', 'math', 'picture', 'progress', 'optgroup', 'option', 'label', 'button', 'span', 'strong', 'ins', 'del', 'small', 'dfn', 'li', 'tt', 'tbody'];
$pb_autop_inputs['more-elements-on-one-line'] = implode("

", array_map(function ($tag) {
    return "Before
<{$tag}>Inside</{$tag}>
After";
}, $pb_autop_elements_more));
$pb_autop_inputs['more-elements-on-own-lines'] = implode("

", array_map(function ($tag) {
    return "<p>Lead
<{$tag}>
Text
</{$tag}>
Tail</p>";
}, $pb_autop_elements_more));
$pb_autop_inputs['element-on-one-line'] = implode("

", array_map(function ($tag) {
    return "Before
<{$tag}>Inside</{$tag}>
After";
}, $pb_autop_elements));
$pb_autop_inputs['element-on-own-lines'] = implode("

", array_map(function ($tag) {
    return "<{$tag}>
Text
</{$tag}>";
}, $pb_autop_elements));

$pb_render_inputs = [
    'heading' => "<!-- wp:heading -->\n<h2 class=\"wp-block-heading\">Section title</h2>\n<!-- /wp:heading -->",
    'heading-level' => "<!-- wp:heading {\"level\":4} -->\n<h4 class=\"wp-block-heading\">Smaller title</h4>\n<!-- /wp:heading -->",
    'list' => <<<'PB'
<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li>First item</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li>Second item</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->
PB
    ,
    'ordered-list' => <<<'PB'
<!-- wp:list {"ordered":true} -->
<ol class="wp-block-list"><!-- wp:list-item -->
<li>Step one</li>
<!-- /wp:list-item -->

<!-- wp:list-item -->
<li>Step two</li>
<!-- /wp:list-item --></ol>
<!-- /wp:list -->
PB
    ,
    'nested-list' => <<<'PB'
<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li>Outer item<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li>Inner item</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list --></li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->
PB
    ,
    'preformatted' => "<!-- wp:preformatted -->\n<pre class=\"wp-block-preformatted\">Line one\n  Line two\n\nLine four</pre>\n<!-- /wp:preformatted -->",
    'code' => "<!-- wp:code -->\n<pre class=\"wp-block-code\"><code>echo 'placeholder';\n\nexit;</code></pre>\n<!-- /wp:code -->",
    'separator' => "<!-- wp:separator -->\n<hr class=\"wp-block-separator has-alpha-channel-opacity\"/>\n<!-- /wp:separator -->",
    'html' => "<!-- wp:html -->\n<div class=\"pb-custom\">Custom <b>HTML</b>\n\nwith a blank line</div>\n<!-- /wp:html -->",
    'freeform-only' => "<p>Classic HTML without block comments.</p>\n\nA loose line.",
    'mixed-document' => <<<'PB'
Loose text before the blocks.

<!-- wp:heading -->
<h2 class="wp-block-heading">Mixed document</h2>
<!-- /wp:heading -->

<!-- wp:html -->
<p>A paragraph written as an HTML block.</p>
<!-- /wp:html -->

<p>Loose HTML between blocks.</p>

<!-- wp:separator -->
<hr class="wp-block-separator has-alpha-channel-opacity"/>
<!-- /wp:separator -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li>A listed line</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->
Loose text after the blocks.
PB
    ,
];

$pb_content_inputs = [
    'block-post-with-freeform' => <<<'PB'
<!-- wp:html -->
<div class="pb-intro">An HTML block first.</div>
<!-- /wp:html -->

Loose text between blocks.
A line after a single break.

A second loose paragraph.

<!-- wp:heading -->
<h2 class="wp-block-heading">A heading</h2>
<!-- /wp:heading -->

<!-- wp:list -->
<ul class="wp-block-list"><!-- wp:list-item -->
<li>A list after the heading</li>
<!-- /wp:list-item --></ul>
<!-- /wp:list -->
PB
    ,
    'classic-post' => "A classic post without blocks.\nThis line follows a single line break.\n\nA second paragraph after a blank line.",
    'classic-post-with-list' => "Intro paragraph.\n\n<ul>\n<li>First point</li>\n<li>Second point</li>\n</ul>\n\nClosing paragraph.",
    // A shortcode block whose shortcode has no handler: does WordPress add
    // paragraphs to its text?
    'shortcode-block' => "<!-- wp:shortcode -->\n[pb_unknown]\nA second line.\n\nA third line after a blank line.\n<!-- /wp:shortcode -->",
];

if (count($pb_autop_inputs) < 20) {
    WP_CLI::error('autop.json must have at least 20 samples, not '.count($pb_autop_inputs).'.');
}

// The %uXXXX% placeholders become JSON escapes: a backslash (chr 92), "u"
// and the four hex digits, all ASCII.
foreach ($pb_blocks_inputs as $pb_name => $pb_input) {
    $pb_blocks_inputs[$pb_name] = preg_replace_callback('/%u([0-9a-f]{4})%/', function ($match) {
        return chr(92).'u'.$match[1];
    }, $pb_input);
    if (strpos($pb_blocks_inputs[$pb_name], '%u') !== false) {
        WP_CLI::error("blocks.json sample {$pb_name} has a malformed escape placeholder.");
    }
}
foreach (['escaped-json', 'mixed-raw-and-escaped-json', 'accent-escape-json', 'angle-escapes-json', 'ampersand-escape-json', 'unicode-quote-escape-self-closing', 'comment-closer-escaped-json', 'surrogate-pair-json'] as $pb_name) {
    if (strpos($pb_blocks_inputs[$pb_name], chr(92).'u') === false) {
        WP_CLI::error("blocks.json sample {$pb_name} holds no JSON unicode escape.");
    }
}

// 3. Run WordPress over the inputs.
$pb_version = get_bloginfo('version');
$pb_dir = '/tmp/pb-export/content';
wp_mkdir_p($pb_dir);

$pb_write = function ($file, $samples) use ($pb_version, $pb_dir) {
    $list = [];
    foreach ($samples as $name => $pair) {
        $list[] = ['name' => $name, 'input' => $pair[0], 'output' => $pair[1]] + (isset($pair[2]) ? $pair[2] : []);
    }
    $json = json_encode(
        ['wordpress' => $pb_version, 'samples' => $list],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
    );
    if ($json === false || file_put_contents($pb_dir.'/'.$file, $json."\n") === false) {
        WP_CLI::error("Could not write {$file}: ".json_last_error_msg());
    }
};

// blocks.json
$pb_samples = [];
foreach ($pb_blocks_inputs as $pb_name => $pb_input) {
    $pb_samples[$pb_name] = [$pb_input, parse_blocks($pb_input)];
}
$pb_write('blocks.json', $pb_samples);

// autop.json
$pb_samples = [];
foreach ($pb_autop_inputs as $pb_name => $pb_input) {
    $pb_samples[$pb_name] = in_array($pb_name, $pb_autop_without_br, true)
        ? [$pb_input, wpautop($pb_input, false), ['br' => false]]
        : [$pb_input, wpautop($pb_input)];
}
$pb_write('autop.json', $pb_samples);

// The static check: render_block() of each top-level block must give the
// block's saved HTML (its innerContent with inner blocks filled in). Only
// these blocks may be used. On 7.1 paragraph and quote are not static
// (rendering adds the wp-block-paragraph class and the quote's layout
// classes), so no sample or seeded post relies on them being rendered.
// core/block references are skipped where $refs allows them.
$pb_static_names = [null, 'core/heading', 'core/list', 'core/list-item', 'core/preformatted', 'core/code', 'core/separator', 'core/html'];
$pb_saved = function ($block, $where) use (&$pb_saved, $pb_static_names) {
    if (! in_array($block['blockName'], $pb_static_names, true)) {
        WP_CLI::error("{$where} may only use static blocks, not {$block['blockName']}.");
    }
    $html = '';
    $inner = 0;
    foreach ($block['innerContent'] as $chunk) {
        $html .= is_string($chunk) ? $chunk : $pb_saved($block['innerBlocks'][$inner++], $where);
    }

    return $html;
};
$pb_changed = [];
$pb_static_render = function ($where, $input, $refs = false) use ($pb_saved, &$pb_changed) {
    $rendered = '';
    $expected = '';
    foreach (parse_blocks($input) as $block) {
        $html = render_block($block);
        $rendered .= $html;
        $expected .= $refs && $block['blockName'] === 'core/block' ? $html : $pb_saved($block, $where);
    }
    if ($rendered !== $expected) {
        $pb_changed[] = "{$where}\n  saved:    ".json_encode($expected, JSON_UNESCAPED_SLASHES)."\n  rendered: ".json_encode($rendered, JSON_UNESCAPED_SLASHES);
    }

    return $rendered;
};

// render.json
$pb_samples = [];
foreach ($pb_render_inputs as $pb_name => $pb_input) {
    $pb_samples[$pb_name] = [$pb_input, $pb_static_render("render.json sample {$pb_name}", $pb_input)];
}

// The seeded reusable blocks and the posts referring to them are static too
// (the excerpt posts are not rendered, only trimmed).
foreach ($pb_ids as $pb_slug => $pb_id) {
    if ($pb_slug !== 'pb-classic' && ! isset($pb_excerpt_posts[$pb_slug])) {
        $pb_static_render("seeded post {$pb_slug}", get_post_field('post_content', $pb_id, 'raw'), true);
    }
}

// content.json: the_content with only do_blocks and wpautop hooked. The
// block samples are static apart from their core/block references; the
// reusable-block sample is the seeded pb-blocks post, whose reference
// resolves to the seeded pb-reusable block.
$pb_content_inputs['reusable-block-post'] = get_post_field('post_content', $pb_ids['pb-blocks'], 'raw');
if (strpos($pb_content_inputs['reusable-block-post'], '<!-- wp:block {"ref":'.$pb_ids['pb-reusable'].'} /-->') === false) {
    WP_CLI::error('pb-blocks does not refer to pb-reusable.');
}
// The cycle post, and a reference to each reusable block in another state
// (the_content as an anonymous visitor sees it: WP-CLI runs without a user).
$pb_content_inputs['cycle-post'] = get_post_field('post_content', $pb_ids['pb-cycle'], 'raw');
$pb_state_samples = [];
foreach (array_keys($pb_reusable_states) as $pb_slug) {
    $pb_state = substr($pb_slug, strlen('pb-reusable-'));
    $pb_name = 'reusable-'.$pb_state.'-post';
    $pb_state_samples[] = $pb_name;
    $pb_content_inputs[$pb_name] = "<!-- wp:html -->\n<div class=\"pb-before\">HTML before the {$pb_state} reusable block.</div>\n<!-- /wp:html -->\n\n<!-- wp:block {\"ref\":{$pb_ids[$pb_slug]}} /-->";
}
foreach (array_merge(['block-post-with-freeform', 'reusable-block-post', 'cycle-post'], $pb_state_samples) as $pb_name) {
    $pb_static_render("content.json sample {$pb_name}", $pb_content_inputs[$pb_name], true);
}

if ($pb_changed !== []) {
    WP_CLI::error("WordPress changed the saved HTML of these, so they are not static:\n".implode("\n", $pb_changed));
}
$pb_write('render.json', $pb_samples);

$pb_the_content = function ($input) {
    remove_all_filters('the_content');
    add_filter('the_content', 'do_blocks', 9);
    add_filter('the_content', 'wpautop', 10);

    return apply_filters('the_content', $input);
};
$pb_samples = [];
foreach ($pb_content_inputs as $pb_name => $pb_input) {
    $pb_samples[$pb_name] = [$pb_input, $pb_the_content($pb_input)];
}
$pb_write('content.json', $pb_samples);

$pb_write_list = function ($file, $samples, $extra = []) use ($pb_version, $pb_dir) {
    $json = json_encode(
        ['wordpress' => $pb_version] + $extra + ['samples' => $samples],
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
    );
    if ($json === false || file_put_contents($pb_dir.'/'.$file, $json."\n") === false) {
        WP_CLI::error("Could not write {$file}: ".json_last_error_msg());
    }
};

// paths.json: get_page_by_path($path, OBJECT, $type). expected_id is the
// ID of the path item (manifest content.path_ids) WordPress returned, or
// null. The build fails if WordPress returns a post outside the seeded
// path items.
$pb_path_cases = [
    'top-level' => ['pb-about', 'page'],
    'child' => ['pb-about/pb-team', 'page'],
    'child-extra-slashes' => ['/pb-about//pb-team/', 'page'],
    'child-outer-slashes' => ['/pb-about/pb-team/', 'page'],
    'child-double-slash' => ['pb-about//pb-team', 'page'],
    'draft-child' => ['pb-about/pb-draft-child', 'page'],
    'private' => ['pb-private', 'page'],
    'trashed' => ['pb-trashed', 'page'],
    'auto-draft' => ['pb-auto-draft', 'page'],
    'trashed-by-wordpress' => ['pb-trashed-wp', 'page'],
    'trashed-by-wordpress-stored' => ['pb-trashed-wp__trashed', 'page'],
    'child-slug-alone' => ['pb-team', 'page'],
    'wrong-parent' => ['pb-other/pb-team', 'page'],
    'grandchild' => ['pb-about/pb-team/pb-lead', 'page'],
    'grandchild-slug-alone' => ['pb-lead', 'page'],
    'duplicate-top-level' => ['pb-dup', 'page'],
    'duplicate-under-about' => ['pb-about/pb-dup', 'page'],
    'duplicate-under-other' => ['pb-other/pb-dup', 'page'],
    'accented-slug' => ['café', 'page'],
    'accented-slug-stored' => ['cafe', 'page'],
    'accented-slug-encoded' => ['caf%C3%A9', 'page'],
    'non-latin-slug' => ['صفحة', 'page'],
    'non-latin-slug-encoded-upper' => ['%D8%B5%D9%81%D8%AD%D8%A9', 'page'],
    'non-latin-slug-encoded-lower' => ['%d8%b5%d9%81%d8%ad%d8%a9', 'page'],
    'missing-child' => ['pb-about/missing', 'page'],
    'empty' => ['', 'page'],
    'post-type' => ['pb-about', 'post'],
    'mixed-case-child' => ['PB-ABOUT/PB-TEAM', 'page'],
    'mixed-case-top-level' => ['Pb-About', 'page'],
];
$pb_path_labels = array_flip($pb_path_ids);
$pb_samples = [];
foreach ($pb_path_cases as $pb_name => $pb_case) {
    $pb_found = get_page_by_path($pb_case[0], OBJECT, $pb_case[1]);
    $pb_found_id = $pb_found ? (int) $pb_found->ID : null;
    if ($pb_found_id !== null && ! isset($pb_path_labels[$pb_found_id])) {
        WP_CLI::error("paths.json sample {$pb_name} found post {$pb_found_id}, which is not a seeded path item.");
    }
    $pb_samples[] = ['name' => $pb_name, 'path' => $pb_case[0], 'type' => $pb_case[1], 'expected_id' => $pb_found_id];
}
if (count($pb_samples) < 14) {
    WP_CLI::error('paths.json must have at least 14 samples, not '.count($pb_samples).'.');
}
$pb_write_list('paths.json', $pb_samples);
$pb_path_count = count($pb_samples);

// excerpts.json: get_the_excerpt() of each excerpt post with only
// wp_trim_excerpt hooked on get_the_excerpt, and no filter on the_content
// (which the trimming runs), excerpt_length (except the samples that set
// one), excerpt_more or wp_trim_words: the samples isolate trimming from
// display filters. pb_excerpt_box is a registered shortcode; pb_unregistered
// is not. "length" is the word limit in force. No wp-postpass_ cookie is
// set and nothing is hooked on post_password_required, so a protected post
// is recorded as a visitor without its password sees it.
unset($_COOKIE['wp-postpass_'.COOKIEHASH]);
remove_all_filters('post_password_required');
add_shortcode('pb_excerpt_box', function ($atts, $content = '') {
    return '<span class="pb-excerpt-box">'.$content.'</span>';
});
// Samples PressBridge cannot reproduce without WordPress running: name =>
// reason, set only when the recorded output depends on that.
$pb_excerpt_divergent = [
    'protected' => "PressBridge returns '' instead of WordPress's translated placeholder",
    'protected-manual-excerpt' => "PressBridge returns '' instead of WordPress's translated placeholder",
];
$pb_samples = [];
foreach ($pb_excerpt_samples as $pb_name => $pb_sample) {
    list($pb_slug, $pb_length) = $pb_sample;
    remove_all_filters('get_the_excerpt');
    add_filter('get_the_excerpt', 'wp_trim_excerpt', 10, 2);
    foreach (['the_content', 'excerpt_length', 'excerpt_more', 'wp_trim_words'] as $pb_hook) {
        remove_all_filters($pb_hook);
    }
    if ($pb_length !== null) {
        add_filter('excerpt_length', function () use ($pb_length) {
            return $pb_length;
        });
    }
    $pb_id = $pb_ids[$pb_slug];
    clean_post_cache($pb_id);
    $pb_post = get_post($pb_id);
    $pb_entry = [
        'name' => $pb_name,
        'post_content' => $pb_post->post_content,
        'post_excerpt' => $pb_post->post_excerpt,
        'length' => (int) apply_filters('excerpt_length', 55),
        'output' => get_the_excerpt($pb_post),
    ];
    if ($pb_post->post_password !== '') {
        $pb_entry['post_password'] = $pb_post->post_password;
    }
    if (isset($pb_excerpt_divergent[$pb_name])) {
        $pb_entry['divergent'] = $pb_excerpt_divergent[$pb_name];
    }
    $pb_samples[] = $pb_entry;
}
if (count($pb_samples) < 11) {
    WP_CLI::error('excerpts.json must have at least 11 samples, not '.count($pb_samples).'.');
}
// Every shortcode registered while recording, WordPress's own included
// (WordPress strips only registered ones), sorted.
$pb_registered = array_keys($GLOBALS['shortcode_tags']);
sort($pb_registered);
if (! in_array('pb_excerpt_box', $pb_registered, true) || in_array('pb_unregistered', $pb_registered, true)) {
    WP_CLI::error('Unexpected registered shortcodes: '.implode(', ', $pb_registered));
}
$pb_write_list('excerpts.json', $pb_samples, ['registered_shortcodes' => $pb_registered]);

// passwords.json: post_password_required() of each password post and of
// pb-classic (no password), with no wp-postpass_ cookie and nothing hooked
// on post_password_required.
unset($_COOKIE['wp-postpass_'.COOKIEHASH]);
remove_all_filters('post_password_required');
$pb_password_samples = [];
foreach (['none' => 'pb-classic', 'zero' => 'pb-password-zero', 'abc' => 'pb-password-abc'] as $pb_name => $pb_slug) {
    $pb_id = $pb_ids[$pb_slug];
    clean_post_cache($pb_id);
    $pb_password_samples[] = [
        'name' => $pb_name,
        'slug' => $pb_slug,
        'stored' => get_post_field('post_password', $pb_id, 'raw'),
        'required' => post_password_required($pb_id),
    ];
}
$pb_write_list('passwords.json', $pb_password_samples);

WP_CLI::success('Added the content manifest and wrote '.count($pb_blocks_inputs).' block, '.count($pb_autop_inputs).' autop, '.count($pb_render_inputs).' render, '.count($pb_content_inputs).' content, '.$pb_path_count.' path, '.count($pb_samples).' excerpt and '.count($pb_password_samples).' password samples.');
