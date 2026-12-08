<?php

/*
 * Must-use plugin present only while the seed scripts run. It records the
 * posts, comments and terms they insert, as table name => ids, in
 * /tmp/pb-seeded.json, for the build's long-text check (rows not listed
 * there may not hold long text). It writes nothing to the database.
 *
 * Only rows our own seed code writes may be recorded. Recording pauses
 * automatically while a plugin is activated (activate_plugin ...
 * activated_plugin), which covers installers run from an activation hook.
 * A profile seed that makes WordPress or a plugin create content any other
 * way (creating a site, running a plugin's installer, setup or queue
 * routines directly) must wrap that call in the pause flag:
 *
 *   $GLOBALS['pb_seeded_paused'] = true;
 *   ... call that creates WordPress or plugin content ...
 *   $GLOBALS['pb_seeded_paused'] = false;
 *
 * Without WordPress loaded (unit tests) this file only defines the class.
 * PHP 7.0 syntax: it runs on every builder image.
 */

class PB_Seeded_Recorder
{
    /** @var array<string, list<int>> */
    private $rows = [];

    /** @var int */
    private $pauses = 0;

    public function record($table, $id)
    {
        if ($this->pauses > 0 || ! empty($GLOBALS['pb_seeded_paused'])) {
            return;
        }

        $this->rows[$table][] = (int) $id;
    }

    public function pause()
    {
        $this->pauses++;
    }

    public function resume()
    {
        $this->pauses = max(0, $this->pauses - 1);
    }

    public function pluginActivating()
    {
        $this->pause();
    }

    public function pluginActivated()
    {
        $this->resume();
    }

    public function rows()
    {
        return $this->rows;
    }

    public static function merge(array $earlier, array $rows)
    {
        foreach ($rows as $table => $ids) {
            $earlier[$table] = array_values(array_unique(array_merge(isset($earlier[$table]) ? $earlier[$table] : [], $ids)));
        }

        return $earlier;
    }
}

if (function_exists('add_action')) {
    $GLOBALS['pb_seeded_recorder'] = new PB_Seeded_Recorder();

    add_action('activate_plugin', function () {
        $GLOBALS['pb_seeded_recorder']->pluginActivating();
    }, 0);

    add_action('activated_plugin', function () {
        $GLOBALS['pb_seeded_recorder']->pluginActivated();
    }, PHP_INT_MAX);

    add_action('wp_insert_post', function ($id, $post, $update) {
        global $wpdb;

        if (! $update) {
            $GLOBALS['pb_seeded_recorder']->record($wpdb->posts, $id);
        }
    }, 10, 3);

    add_action('wp_insert_comment', function ($id) {
        global $wpdb;

        $GLOBALS['pb_seeded_recorder']->record($wpdb->comments, $id);
    });

    add_action('created_term', function ($term_id, $term_taxonomy_id) {
        global $wpdb;

        $GLOBALS['pb_seeded_recorder']->record($wpdb->term_taxonomy, $term_taxonomy_id);
    }, 10, 2);

    register_shutdown_function(function () {
        $rows = $GLOBALS['pb_seeded_recorder']->rows();

        if ($rows === []) {
            return;
        }

        $file = '/tmp/pb-seeded.json';
        $earlier = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];

        file_put_contents($file, json_encode(PB_Seeded_Recorder::merge(is_array($earlier) ? $earlier : [], $rows)));
    });
}
