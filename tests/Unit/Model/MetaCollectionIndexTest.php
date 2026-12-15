<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Models\KeyCountingMeta;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Reading a key from a meta collection finds the first row with it in
 * constant time, and stays right when the rows change after loading.
 */
class MetaCollectionIndexTest extends TestCase
{
    protected function tearDown(): void
    {
        KeyCountingMeta::$keyReads = 0;
        parent::tearDown();
    }

    /**
     * @group TC-028
     */
    #[Group('TC-028')]
    public function test_first_row_wins_for_repeated_keys(): void
    {
        $meta = new MetaCollection([self::row('a', 'first'), self::row('b', 'x'), self::row('a', 'second')]);

        $this->assertSame('first', $meta->a);
        $this->assertSame('first', $meta->storedValue('a'));
        $this->assertTrue(isset($meta->b));
        $this->assertFalse(isset($meta->c));
        $this->assertNull($meta->c);
    }

    /**
     * Reads after the collection changes in place (push, prepend, forget,
     * offsetSet, pop, a new value or a renamed row) see the change.
     *
     * @group TC-028
     */
    #[Group('TC-028')]
    public function test_reads_follow_changes_to_the_rows(): void
    {
        $meta = new MetaCollection([self::row('a', '1'), self::row('b', '2')]);
        $this->assertSame('1', $meta->a);
        $this->assertNull($meta->c);

        $meta->push(self::row('c', '3'));
        $this->assertSame('3', $meta->c);

        $meta->prepend(self::row('a', 'front'));
        $this->assertSame('front', $meta->a);

        $meta->forget(0);
        $this->assertSame('1', $meta->a);

        $meta[1] = self::row('z', '26');
        $this->assertNull($meta->a);
        $this->assertSame('26', $meta->z);

        $meta->pop();
        $this->assertNull($meta->c);

        $row = $meta->first(static fn (PostMeta $row): bool => $row->meta_key === 'b');
        $this->assertInstanceOf(PostMeta::class, $row);
        $row->meta_value = 'changed';
        $this->assertSame('changed', $meta->b);

        $row->meta_key = 'renamed';
        $this->assertNull($meta->b);
        $this->assertSame('changed', $meta->renamed);

        $row->setRawAttributes(['meta_key' => 'raw', 'meta_value' => 'r']);
        $this->assertNull($meta->renamed);
        $this->assertSame('r', $meta->raw);

        unset($row['meta_key']);
        $this->assertNull($meta->raw);
    }

    /**
     * A row renamed to a key that an earlier lookup missed, or to a key a
     * later row holds, is found.
     *
     * @group TC-028
     */
    #[Group('TC-028')]
    public function test_a_row_renamed_to_a_key_is_found(): void
    {
        $first = self::row('x', 'first');
        $meta = new MetaCollection([$first, self::row('k', 'later')]);

        $this->assertNull($meta->missing);
        $this->assertSame('later', $meta->k);

        $first->meta_key = 'k';
        $this->assertSame('first', $meta->k);

        $first->fill(['meta_key' => 'missing']);
        $this->assertSame('first', $meta->missing);
        $this->assertSame('later', $meta->k);
    }

    /**
     * discardChanges() puts back a renamed row's meta_key, and a row that
     * had no meta_key can get one through setRawAttributes(): reads see both.
     *
     * @group TC-028
     */
    #[Group('TC-028')]
    public function test_discarded_renames_and_keys_set_later_are_seen(): void
    {
        $row = self::row('a', '1');
        $blank = new PostMeta;
        $meta = new MetaCollection([$row, $blank]);
        $this->assertSame('1', $meta->a);

        $row->meta_key = 'z';
        $this->assertSame('1', $meta->z);
        $this->assertNull($meta->a);

        $row->discardChanges();
        $this->assertSame('1', $meta->a);
        $this->assertNull($meta->z);

        $blank->setRawAttributes(['meta_key' => 'late', 'meta_value' => 'L']);
        $this->assertSame('L', $meta->late);
    }

    /**
     * A collection restored from a cache builds its index again: a stored
     * index never answers for rows changed after the restore, even when the
     * change counter of the new process reaches the value it was stored with.
     *
     * @group TC-028
     */
    #[Group('TC-028')]
    public function test_an_unserialized_collection_rebuilds_its_index(): void
    {
        $meta = new MetaCollection([self::row('a', '1'), self::row('b', '2')]);
        $this->assertSame('1', $meta->a);
        $stored = serialize($meta);
        $version = Meta::keyVersion();

        $copy = unserialize($stored);
        $this->assertInstanceOf(MetaCollection::class, $copy);
        $row = $copy->first();
        $this->assertInstanceOf(PostMeta::class, $row);

        // A new process whose counter sits at (or, after a counted rename,
        // reaches) the value the index was stored with.
        $counter = new ReflectionProperty(Meta::class, 'keyVersion');
        $counter->setAccessible(true);
        $counter->setValue(null, $version - 1);
        $row->meta_key = 'q';
        $counter->setValue(null, $version);

        $this->assertSame('1', $copy->q);
        $this->assertNull($copy->a);
        $this->assertSame('2', $copy->b);
    }

    /**
     * The model's meta read through getMeta() follows a replaced relation.
     *
     * @group TC-028
     */
    #[Group('TC-028')]
    public function test_get_meta_follows_a_replaced_relation(): void
    {
        $post = new Post;
        $post->setRelation('meta', new MetaCollection([self::row('a', 'old')]));
        $this->assertSame('old', $post->getMeta('a'));

        $post->setRelation('meta', new MetaCollection([self::row('a', 'new')]));
        $this->assertSame('new', $post->getMeta('a'));
    }

    /**
     * Each key read costs constant work: reading every key of a collection
     * reads each row's meta_key a bounded number of times, not once per
     * row per read.
     *
     * @group TC-028
     */
    #[Group('TC-028')]
    public function test_reading_every_key_reads_each_row_a_bounded_number_of_times(): void
    {
        foreach ([500, 1000] as $size) {
            $rows = [];

            for ($i = 0; $i < $size; $i++) {
                $rows[] = KeyCountingMeta::make("k{$i}", (string) $i);
            }

            $meta = new MetaCollection($rows);
            KeyCountingMeta::$keyReads = 0;

            for ($i = 0; $i < $size; $i++) {
                $this->assertSame((string) $i, $meta->{"k{$i}"});
                $this->assertNull($meta->{"absent{$i}"});
            }

            // One pass to build the index, one check per hit.
            $this->assertLessThanOrEqual(3 * $size, KeyCountingMeta::$keyReads, "{$size} rows");
        }
    }

    private static function row(string $key, string $value): PostMeta
    {
        $meta = new PostMeta;
        $meta->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);

        return $meta;
    }
}
