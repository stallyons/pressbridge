<?php

/*
 * Must-use plugin installed only while a test fixture is built.
 * It registers the custom post type "book" and the hierarchical taxonomy
 * "genre", and nothing else. PHP 7.0 syntax: it runs on every builder image.
 */

add_action('init', function () {
    register_post_type('book', [
        'label' => 'Books',
        'public' => true,
        'has_archive' => true,
        'supports' => ['title', 'editor', 'excerpt', 'thumbnail', 'custom-fields', 'revisions'],
    ]);

    register_taxonomy('genre', ['book', 'post'], [
        'label' => 'Genres',
        'public' => true,
        'hierarchical' => true,
    ]);
});
