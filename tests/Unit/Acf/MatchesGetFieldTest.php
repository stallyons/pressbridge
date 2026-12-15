<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Support\Collection;
use PHPUnit\Framework\AssertionFailedError;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Gallery;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\Value\Group;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Acf\MatchesGetField;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Test helper: assertMatchesGetField() against the key-sorted acf-pro
 * manifest.
 */
class MatchesGetFieldTest extends TestCase
{
    use MatchesGetField;

    public function test_map_keys_may_come_in_another_order(): void
    {
        // The manifest sorts keys; a row keeps the definition's order.
        $this->assertMatchesGetField(
            [['name' => 'PB Ann', 'photo' => false], ['name' => 'PB Cy', 'photo' => false]],
            new Collection([new Group(['photo' => null, 'name' => 'PB Ann']), new Group(['photo' => null, 'name' => 'PB Cy'])])
        );
        $this->assertMatchesGetField(
            ['meta' => ['note' => 'PB note A'], 'name' => 'PB Ann'],
            new Group(['name' => 'PB Ann', 'meta' => new Group(['note' => 'PB note A'])])
        );
    }

    public function test_lists_must_keep_their_order(): void
    {
        $first = new Post;
        $first->ID = 7;
        $second = new Post;
        $second->ID = 9;

        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField(
            [['class' => 'WP_Post', 'id' => 9], ['class' => 'WP_Post', 'id' => 7]],
            new Collection([$first, $second])
        );
    }

    public function test_row_order_counts(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField(
            [['t' => 'PB b1'], ['t' => 'PB b0']],
            new Collection([new Group(['t' => 'PB b0']), new Group(['t' => 'PB b1'])])
        );
    }

    public function test_missing_or_extra_keys_fail(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField(['name' => 'PB Ann', 'photo' => false], new Group(['name' => 'PB Ann']));
    }

    public function test_empty_value_equivalences(): void
    {
        $this->assertMatchesGetField(false, new Collection);
        $this->assertMatchesGetField(null, new Collection);
        $this->assertMatchesGetField('', null);
        $this->assertMatchesGetField(false, null);
        $this->assertMatchesGetField([['note' => '']], [new Group(['note' => null])]);
    }

    public function test_values_still_compare_strictly(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField(['n' => '2'], new Group(['n' => 3]));
    }

    /**
     * An empty container (repeater, flexible, gallery: a base Collection)
     * matches get_field()'s "", false or null, at any depth.
     */
    public function test_empty_collection_matches_empty_get_field_values(): void
    {
        $this->assertMatchesGetField('', new Collection);
        $this->assertMatchesGetField(false, new Collection);
        $this->assertMatchesGetField(null, new Collection);
        $this->assertMatchesGetField([['links' => '', 'skills' => false]], new Collection([new Group(['links' => new Collection, 'skills' => new Collection])]));
    }

    public function test_non_empty_collection_does_not_match_an_empty_string(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField('', new Collection([new Group(['t' => 'PB'])]));
    }

    public function test_empty_array_does_not_match_an_empty_string(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField('', []);
    }

    /**
     * A list of models (relationship, taxonomy, user: an Eloquent
     * Collection) is not a container: an empty one does not match "".
     */
    public function test_empty_model_collection_does_not_match_an_empty_string(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField('', (new Post)->newCollection());
    }

    /**
     * A gallery is a container: an empty one matches get_field()'s "",
     * false or null; a non-empty one compares by attachment IDs, in order.
     */
    public function test_gallery_counts_as_a_container(): void
    {
        $this->assertMatchesGetField(false, new Gallery);
        $this->assertMatchesGetField('', new Gallery);
        $this->assertMatchesGetField(null, new Gallery);

        $gallery = new Gallery([new File(self::attachment(7)), new Image(self::attachment(5))]);
        $this->assertMatchesGetField([7, 5], $gallery);

        $this->expectException(AssertionFailedError::class);
        $this->assertMatchesGetField([5, 7], $gallery);
    }

    public function test_non_empty_gallery_does_not_match_false(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField(false, new Gallery([new Image(self::attachment(5))]));
    }

    private static function attachment(int $id): Attachment
    {
        $attachment = new Attachment;
        $attachment->setRawAttributes(['ID' => $id, 'post_type' => 'attachment'], true);
        $attachment->setRelation('meta', new MetaCollection);

        return $attachment;
    }

    public function test_scalar_empty_string_does_not_match_null(): void
    {
        $this->expectException(AssertionFailedError::class);

        $this->assertMatchesGetField(null, '');
    }
}
