<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\Value\Layout;

/**
 * Flexible content on the acf-pro fixture reads the same layouts
 * get_field() returned.
 */
class FlexibleContentTest extends AcfProTestCase
{
    /**
     * The repeated layout, a nested repeater and a nested flexible field,
     * an empty image, the "legacy" row whose layout was deleted (kept with
     * its name and no values), and row 5 hidden in the admin (left out,
     * keys 0-4 kept).
     *
     * @group TC-125
     * @group TC-126
     */
    #[Group('TC-125')]
    #[Group('TC-126')]
    public function test_sections_match_get_field(): void
    {
        $sections = $this->post('pbp-flexible')->acf->pbp_sections;

        $this->assertMatchesGetField($this->expected('posts', 'pbp-flexible', 'pbp_sections'), $sections);
        $this->assertInstanceOf(Collection::class, $sections);
        $this->assertSame([0, 1, 2, 3, 4], $sections->keys()->all());
        $this->assertContainsOnlyInstancesOf(Layout::class, $sections);
        $this->assertSame(
            ['hero', 'list', 'nested', 'legacy', 'hero'],
            $sections->map(static fn (Layout $layout): string => $layout->layout())->all()
        );

        $attachments = $this->manifest()['attachments'] ?? null;
        $this->assertIsArray($attachments);
        $this->assertInstanceOf(Image::class, $sections[0]->bg);
        $this->assertSame($attachments['image1'], (int) $sections[0]->bg->attachment->ID);
        $this->assertNull($sections[4]->bg);

        $this->assertInstanceOf(Collection::class, $sections[1]->entries);
        $this->assertSame(['PB e0', 'PB e1'], $sections[1]->entries->pluck('text')->all());
        $this->assertInstanceOf(Layout::class, $sections[2]->inner[0]);
        $this->assertSame('quote', $sections[2]->inner[0]->layout());
        $this->assertSame(['acf_fc_layout' => 'legacy'], $sections[3]->toArray());
    }

    /**
     * A flexible field saved empty reads as an empty Collection
     * (get_field() gives false).
     *
     * @group TC-125
     */
    #[Group('TC-125')]
    public function test_saved_empty_flexible_is_empty(): void
    {
        $acf = $this->post('pbp-flexible')->acf;
        $empty = $acf->pbp_flex_empty;

        $this->assertMatchesGetField($this->expected('posts', 'pbp-flexible', 'pbp_flex_empty'), $empty);
        $this->assertInstanceOf(Collection::class, $empty);
        $this->assertTrue($empty->isEmpty());
        $this->assertTrue($acf->flexible('pbp_flex_never')->isEmpty());
    }
}
