<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Model\Post;

/**
 * whereAcf() with a * for the row index of repeater and flexible content
 * sub-fields, on the acf-pro fixture (MySQL and MariaDB: REGEXP).
 *
 * @group TC-134
 */
#[Group('TC-134')]
class WhereAcfTest extends AcfProTestCase
{
    public function test_wildcard_equals(): void
    {
        $slugs = $this->slugs(Post::whereAcf('pbp_team_*_name', 'PB Ann'));

        $this->assertSame(['pbp-repeater'], $slugs);
        $this->assertSame(['pbp-budget-01'], $this->slugs(Post::whereAcf('pbp_team_*_name', 'PB r0')->where('post_name', 'pbp-budget-01')));
        $this->assertSame([], $this->slugs(Post::whereAcf('pbp_team_*_nam', 'PB Ann')));
    }

    /**
     * A * stands for one row index only: label sits under skills_*_label,
     * so team_*_label matches nothing.
     */
    public function test_wildcard_does_not_skip_levels(): void
    {
        $this->assertSame([], $this->slugs(Post::whereAcf('pbp_team_*_label', 'PB S3')));
        $this->assertSame([], $this->slugs(Post::whereAcf('pbp_team_*_label', 'EXISTS', null)));
    }

    public function test_nested_wildcard(): void
    {
        $this->assertSame(['pbp-repeater'], $this->slugs(Post::whereAcf('pbp_team_*_skills_*_label', 'PB S3')));
        $this->assertSame(['pbp-repeater'], $this->slugs(Post::whereAcf('pbp_team_*_skills_*_label', 'in', ['PB S1', 'PB S9'])));
    }

    public function test_wildcard_contains(): void
    {
        $target = $this->post('pb-acf-target');
        $expected = ['pbp-repeater'];

        for ($i = 1; $i <= 20; $i++) {
            $expected[] = sprintf('pbp-budget-%02d', $i);
        }

        sort($expected);

        $this->assertSame($expected, $this->slugs(Post::whereAcf('pbp_team_*_links', 'contains', $target)));
        $this->assertSame([], $this->slugs(Post::whereAcf('pbp_team_*_links', 'contains', 4242)));
    }

    /**
     * The hidden row (PB Hidden) still matches: the documented limit.
     */
    public function test_wildcard_in_flexible(): void
    {
        $this->assertSame(['pbp-flexible'], $this->slugs(Post::whereAcf('pbp_sections_*_heading', 'like', 'PB %')));
        $this->assertSame(['pbp-flexible'], $this->slugs(Post::whereAcf('pbp_sections_*_heading', 'PB Hidden')));
        $this->assertSame(['pbp-flexible'], $this->slugs(Post::whereAcf('pbp_sections_*_entries_*_text', 'PB e1')));
    }

    /**
     * @param  Builder<Post>  $query
     * @return list<string>
     */
    private function slugs(Builder $query): array
    {
        $slugs = array_values(array_map('strval', $query->pluck('post_name')->all()));
        sort($slugs);

        return $slugs;
    }
}
