<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\Value\Group as GroupValue;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Model\Post;

/**
 * Repeaters on the acf-pro fixture read the same rows get_field() returned.
 */
class RepeaterTest extends AcfProTestCase
{
    /**
     * @group TC-095
     */
    #[Group('TC-095')]
    public function test_team_matches_get_field(): void
    {
        $post = $this->post('pbp-repeater');
        $team = $post->acf->pbp_team;
        $expected = $this->expected('posts', 'pbp-repeater', 'pbp_team');
        $this->assertIsArray($expected);
        $this->assertIsArray($expected[1] ?? null);

        // Row 1's relationship was saved empty: get_field() gives "", and a
        // relationship reads as an empty Collection (the 2.0 rule).
        $this->assertSame('', $expected[1]['links']);
        $this->assertInstanceOf(Collection::class, $team[1]->links);
        $this->assertTrue($team[1]->links->isEmpty());
        $expected[1]['links'] = [];

        $this->assertMatchesGetField($expected, $team);
        $this->assertInstanceOf(Collection::class, $team);
        $this->assertCount(3, $team);
        $this->assertInstanceOf(Row::class, $team[0]);
        $this->assertSame(2, $team[2]->index());

        $photo = $team[0]->photo;
        $attachments = $this->manifest()['attachments'] ?? null;
        $this->assertIsArray($attachments);
        $this->assertInstanceOf(Image::class, $photo);
        $this->assertSame($attachments['image1'], (int) $photo->attachment->ID);

        $this->assertInstanceOf(Collection::class, $team[0]->links);
        $this->assertContainsOnlyInstancesOf(Post::class, $team[0]->links);
        $this->assertCount(1, $team[0]->links);
        $this->assertInstanceOf(GroupValue::class, $team[0]->meta);
        $this->assertSame('PB note A', $team[0]->meta->note);
    }

    /**
     * A repeater saved empty reads as an empty Collection (get_field()
     * gives false). A never-saved one has no reference row, so `$acf->name`
     * reads null as for any field without one; the typed helper gives an
     * empty Collection.
     *
     * @group TC-123
     */
    #[Group('TC-123')]
    public function test_saved_empty_and_never_saved_are_empty_collections(): void
    {
        $acf = $this->post('pbp-repeater')->acf;

        $empty = $acf->pbp_rep_empty;
        $this->assertMatchesGetField($this->expected('posts', 'pbp-repeater', 'pbp_rep_empty'), $empty);
        $this->assertInstanceOf(Collection::class, $empty);
        $this->assertTrue($empty->isEmpty());

        $never = $acf->repeater('pbp_rep_never');
        $this->assertMatchesGetField($this->expected('posts', 'pbp-repeater', 'pbp_rep_never'), $never);
        $this->assertInstanceOf(Collection::class, $never);
        $this->assertTrue($never->isEmpty());
        $this->assertNull($acf->pbp_rep_never);
    }

    /**
     * @group TC-123
     */
    #[Group('TC-123')]
    public function test_shrunk_repeater_has_one_row(): void
    {
        $rows = $this->post('pbp-repeater')->acf->pbp_rep_shrink;

        $this->assertMatchesGetField($this->expected('posts', 'pbp-repeater', 'pbp_rep_shrink'), $rows);
        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertCount(1, $rows);
    }

    /**
     * @group TC-123
     */
    #[Group('TC-123')]
    public function test_paginated_repeater_has_all_rows(): void
    {
        $rows = $this->post('pbp-repeater')->acf->pbp_rep_paged;

        $this->assertMatchesGetField($this->expected('posts', 'pbp-repeater', 'pbp_rep_paged'), $rows);
        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertCount(3, $rows);
    }

    /**
     * @group TC-123
     */
    #[Group('TC-123')]
    public function test_repeater_in_group(): void
    {
        $box = $this->post('pbp-repeater')->acf->pbp_box;

        $this->assertMatchesGetField($this->expected('posts', 'pbp-repeater', 'pbp_box'), $box);
        $this->assertInstanceOf(GroupValue::class, $box);
        $this->assertInstanceOf(Collection::class, $box->items);
        $this->assertSame(['PB b0', 'PB b1'], $box->items->pluck('t')->all());
    }
}
