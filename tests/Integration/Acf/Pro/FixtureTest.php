<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group as TestGroup;
use Stallyons\PressBridge\Acf\Value\Group;
use Stallyons\PressBridge\Model\Option;

/**
 * The acf-pro fixture: built with ACF Pro 6.8.13 and its manifest readable.
 * (The licence check on its files is a unit test: AcfProFixtureLicenceTest.)
 *
 * @group TC-137
 */
#[TestGroup('TC-137')]
class FixtureTest extends AcfProTestCase
{
    public function test_fixture_is_acf_pro_6_8_13(): void
    {
        $posts = $this->manifest()['posts'] ?? null;
        $this->assertIsArray($posts);
        $this->assertIsArray($posts['pbp-repeater'] ?? null);
        $this->assertIsInt($posts['pbp-repeater']['id'] ?? null);
        $this->assertContains(Option::get('acf_first_activated_version'), [null, '6.8.13']);
    }

    public function test_options_and_option_share_rows(): void
    {
        $this->assertSame('PB option text', Option::get('options_pbp_opt_text'));
    }

    public function test_helpers_read_the_manifest(): void
    {
        $posts = $this->manifest()['posts'] ?? null;
        $this->assertIsArray($posts);
        $this->assertIsArray($posts['pbp-repeater'] ?? null);
        $this->assertSame($posts['pbp-repeater']['id'] ?? null, $this->post('pbp-repeater')->ID);
        $this->assertSame([['t' => 'PB only']], $this->expected('posts', 'pbp-repeater', 'pbp_rep_shrink'));
        $this->assertSame('PB option text', $this->expected('options', 'option', 'pbp_opt_text'));

        $this->assertMatchesGetField(
            $this->expected('posts', 'pbp-repeater', 'pbp_rep_shrink'),
            new Collection([new Group(['t' => 'PB only'])])
        );
        $this->assertMatchesGetField(false, new Collection);
        $this->assertMatchesGetField([['note' => '']], [new Group(['note' => null])]);
    }
}
