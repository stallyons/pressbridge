<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Blocks\Block;
use Stallyons\PressBridge\Blocks\Blocks;
use Stallyons\PressBridge\Blocks\RenderContext;

/**
 * A block renderer reads the fixture's ACF block through
 * `$context->acf($block)`: the values get_field() returned inside the
 * block's render callback, typed.
 *
 * @group TC-133
 */
#[Group('TC-133')]
class BlockTest extends AcfProTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Blocks::forgetRenderers();
    }

    protected function tearDown(): void
    {
        Blocks::forgetRenderers();
        parent::tearDown();
    }

    public function test_block_fields_match_get_field(): void
    {
        $post = $this->post('pbp-block');
        $read = [];
        $raw = [];
        $rawHeading = [];
        Blocks::registerRenderer('acf/*', function (Block $block, RenderContext $context) use (&$read, &$raw, &$rawHeading): string {
            $fields = $context->acf($block);
            $read[] = $fields->all();
            $raw[] = $fields->raw('members');
            $rawHeading[] = $fields->raw('heading');

            return '';
        });

        Blocks::render((string) $post->post_content, $post);

        $blocks = $this->manifest()['blocks']['pbp-block'] ?? null;
        $this->assertIsArray($blocks);
        $this->assertCount(2, $read);
        $this->assertIsArray($blocks[0]['fields'] ?? null);
        $this->assertIsArray($blocks[1]['data'] ?? null);

        foreach (['members', 'gal', 'parts'] as $field) {
            $this->assertArrayHasKey($field, $read[0]);
            $this->assertMatchesGetField($blocks[0]['fields'][$field], $read[0][$field], $field);
        }

        $this->assertSame('PB Team', $read[0]['heading']);
        $members = $read[0]['members'];
        $this->assertInstanceOf(Collection::class, $members);
        $this->assertInstanceOf(Image::class, $members[0]->photo);
        $attachments = $this->manifest()['attachments'] ?? null;
        $this->assertIsArray($attachments);
        $this->assertSame($attachments['image1'], (int) $members[0]->photo->attachment->ID);

        // Block 1 holds named data without references: no ACF fields, raw kept.
        $this->assertNull($read[1]['members'] ?? null);
        $this->assertSame([], $read[1]);
        $this->assertSame($blocks[1]['data']['members'], $raw[1]);

        // The documented difference: get_field() returns block 1's
        // unreferenced values as they are; PressBridge types only fields
        // with references, so it reads null and keeps the raw value.
        $this->assertIsArray($blocks[1]['fields'] ?? null);
        $this->assertSame('PB Raw', $blocks[1]['fields']['heading'] ?? null);
        $this->assertNull($read[1]['heading'] ?? null);
        $this->assertSame('PB Raw', $rawHeading[1]);
    }
}
