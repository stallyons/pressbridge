<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use PB_Seeded_Recorder;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Harness test: the must-use plugin that records which rows the seed scripts
 * insert. Without WordPress loaded the file only defines its class.
 */
class SeededRecorderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require_once dirname(__DIR__, 4).'/tests/fixtures/build/mu-plugins/pressbridge-seeded.php';
        unset($GLOBALS['pb_seeded_paused']);
    }

    protected function tearDown(): void
    {
        unset($GLOBALS['pb_seeded_paused']);

        parent::tearDown();
    }

    public function test_records_rows_per_table(): void
    {
        $recorder = new PB_Seeded_Recorder;
        $recorder->record('wp_posts', 4);
        $recorder->record('wp_posts', '5');
        $recorder->record('wp_2_comments', 1);

        $this->assertSame(['wp_posts' => [4, 5], 'wp_2_comments' => [1]], $recorder->rows());
    }

    public function test_plugin_activation_is_not_recorded(): void
    {
        $recorder = new PB_Seeded_Recorder;
        $recorder->pluginActivating();
        $recorder->record('wp_posts', 7);
        $recorder->pluginActivated();
        $recorder->record('wp_posts', 8);

        $this->assertSame(['wp_posts' => [8]], $recorder->rows());
    }

    public function test_nested_pauses_resume_only_at_the_outermost_end(): void
    {
        $recorder = new PB_Seeded_Recorder;
        $recorder->pause();
        $recorder->pluginActivating();
        $recorder->pluginActivated();
        $recorder->record('wp_posts', 7);
        $recorder->resume();
        $recorder->record('wp_posts', 8);

        $this->assertSame(['wp_posts' => [8]], $recorder->rows());
    }

    public function test_resume_without_pause_does_not_go_negative(): void
    {
        $recorder = new PB_Seeded_Recorder;
        $recorder->pluginActivated();
        $recorder->pause();
        $recorder->record('wp_posts', 7);

        $this->assertSame([], $recorder->rows());
    }

    public function test_global_pause_flag_is_honoured(): void
    {
        $recorder = new PB_Seeded_Recorder;
        $GLOBALS['pb_seeded_paused'] = true;
        $recorder->record('wp_posts', 7);
        $GLOBALS['pb_seeded_paused'] = false;
        $recorder->record('wp_posts', 8);

        $this->assertSame(['wp_posts' => [8]], $recorder->rows());
    }

    public function test_merge_with_an_earlier_run_keeps_unique_ids(): void
    {
        $this->assertSame(
            ['wp_posts' => [1, 2, 3], 'wp_comments' => [9]],
            PB_Seeded_Recorder::merge(['wp_posts' => [1, 2]], ['wp_posts' => [2, 3], 'wp_comments' => [9]])
        );
    }
}
