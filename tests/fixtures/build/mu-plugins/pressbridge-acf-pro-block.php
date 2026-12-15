<?php

/*
 * Must-use plugin installed only for the acf-pro fixture profile. It
 * registers the ACF block type "acf/pbp-team" through ACF's public
 * acf_register_block_type(). Its render callback stores, per rendered
 * block, the values get_field() returns for the block's fields in
 * $GLOBALS['pb_acf_pro_block_values'], which profiles/acf-pro-manifest.php
 * reads after do_blocks(). It prints nothing.
 *
 * PHP 7.0 syntax: it runs on every builder image.
 */

add_action('acf/init', function () {
    if (! function_exists('acf_register_block_type')) {
        return;
    }

    acf_register_block_type([
        'name' => 'pbp-team',
        'title' => 'PB Team',
        'category' => 'text',
        'mode' => 'preview',
        'render_callback' => function ($block) {
            $values = [];

            foreach (['heading', 'members', 'gal', 'parts'] as $name) {
                $values[$name] = get_field($name);
            }

            if (! isset($GLOBALS['pb_acf_pro_block_values'])) {
                $GLOBALS['pb_acf_pro_block_values'] = [];
            }
            $GLOBALS['pb_acf_pro_block_values'][] = $values;
        },
    ]);
});
