<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use ReflectionProperty;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Models\CastedPost;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostDatesTest extends TestCase
{
    private Capsule $capsule;

    private ?string $timezone = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('Asia/Karachi');
        Carbon::setTestNow('2026-03-01 12:00:00');

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        if ($this->timezone !== null) {
            date_default_timezone_set($this->timezone);
        }
        Database::reset();
        parent::tearDown();
    }

    public function test_zero_dates_read_as_null(): void
    {
        $this->db()->table('posts')->insert([
            'ID' => 1,
            'post_title' => 'Draft',
            'post_status' => 'draft',
            'post_date' => '2026-02-01 10:00:00',
            'post_date_gmt' => Post::ZERO_DATE,
            'post_modified' => '2026-02-01 10:00:00',
            'post_modified_gmt' => '2026-02-01 05:00:00',
        ]);

        $post = Post::query()->findOrFail(1);

        $this->assertNull($post->post_date_gmt);
        $this->assertInstanceOf(Carbon::class, $post->created_at);
        $this->assertSame('2026-02-01 10:00:00', $post->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('Asia/Karachi', $post->created_at->getTimezone()->getName());
        $this->assertInstanceOf(Carbon::class, $post->post_modified_gmt);
        $this->assertNull($post->toArray()['post_date_gmt']);
        $this->assertFalse($post->isDirty());
    }

    /**
     * @group TC-020
     */
    #[Group('TC-020')]
    public function test_insert_fills_gmt_from_local_time(): void
    {
        $post = new Post;
        $post->post_title = 'Published';
        $post->post_status = 'publish';
        $post->post_date = '2026-03-01 09:30:00';
        $post->save();

        $row = $this->row((int) $post->ID);

        $this->assertSame('2026-03-01 09:30:00', $row['post_date']);
        $this->assertSame('2026-03-01 04:30:00', $row['post_date_gmt']);
        $this->assertSame('2026-03-01 12:00:00', $row['post_modified']);
        $this->assertSame('2026-03-01 07:00:00', $row['post_modified_gmt']);
    }

    public function test_draft_keeps_floating_gmt_date(): void
    {
        $post = new Post;
        $post->post_title = 'Draft';
        $post->post_status = 'draft';
        $post->post_date = '2026-03-01 09:30:00';
        $post->save();

        $row = $this->row((int) $post->ID);

        $this->assertSame(Post::ZERO_DATE, $row['post_date_gmt']);
        $this->assertSame('2026-03-01 07:00:00', $row['post_modified_gmt']);
    }

    public function test_explicit_gmt_is_kept(): void
    {
        $post = new Post;
        $post->post_title = 'Explicit';
        $post->post_status = 'publish';
        $post->post_date = '2026-03-01 09:30:00';
        $post->post_date_gmt = '2026-01-01 00:00:00';
        $post->save();

        $this->assertSame('2026-01-01 00:00:00', $this->row((int) $post->ID)['post_date_gmt']);
    }

    public function test_unchanged_dates_do_not_rewrite_gmt(): void
    {
        $this->db()->table('posts')->insert([
            'ID' => 5,
            'post_title' => 'Old',
            'post_status' => 'publish',
            'post_date' => '2026-02-01 10:00:00',
            'post_date_gmt' => '2000-01-01 00:00:00',
            'post_modified' => '2026-02-01 10:00:00',
            'post_modified_gmt' => '2026-02-01 05:00:00',
        ]);

        $post = Post::query()->findOrFail(5);
        $post->post_title = 'New title';
        $post->save();

        $row = $this->row(5);
        $this->assertSame('2000-01-01 00:00:00', $row['post_date_gmt']);
        $this->assertSame('2026-03-01 12:00:00', $row['post_modified']);
        $this->assertSame('2026-03-01 07:00:00', $row['post_modified_gmt']);
    }

    public function test_publishing_a_draft_fills_its_gmt_date(): void
    {
        $this->db()->table('posts')->insert([
            'ID' => 6,
            'post_title' => 'Draft',
            'post_status' => 'draft',
            'post_date' => '2026-02-01 10:00:00',
            'post_date_gmt' => Post::ZERO_DATE,
            'post_modified' => '2026-02-01 10:00:00',
            'post_modified_gmt' => '2026-02-01 05:00:00',
        ]);

        $post = Post::query()->findOrFail(6);
        $post->post_status = 'publish';
        $post->save();

        $this->assertSame('2026-02-01 05:00:00', $this->row(6)['post_date_gmt']);
    }

    public function test_dates_written_in_any_form_are_stored_as_local_strings(): void
    {
        $post = new Post;
        $post->post_date = '2026-03-01 09:30';
        $this->assertSame('2026-03-01 09:30:00', $post->getAttributes()['post_date']);

        $post->post_date = Carbon::parse('2026-03-01 04:30:00', 'UTC');
        $this->assertSame('2026-03-01 09:30:00', $post->getAttributes()['post_date']);

        $post->post_date = '2026-03-01T09:30:00Z';
        $this->assertSame('2026-03-01 14:30:00', $post->getAttributes()['post_date']);

        $post->post_date = '2026-03-01T09:30:00+02:00';
        $this->assertSame('2026-03-01 12:30:00', $post->getAttributes()['post_date']);

        $post->post_date_gmt = '2026-03-01T09:30:00+02:00';
        $this->assertSame('2026-03-01 12:30:00', $post->getAttributes()['post_date_gmt']);

        $post->post_modified_gmt = null;
        $this->assertSame(Post::ZERO_DATE, $post->getAttributes()['post_modified_gmt']);
    }

    public function test_gmt_dates_read_before_saving_are_still_synced(): void
    {
        $this->insertPublished(7);

        $post = Post::query()->findOrFail(7);
        $this->assertNotNull($post->post_date_gmt);
        $this->assertNotNull($post->post_modified_gmt);

        $post->post_date = '2026-02-10 10:00:00';
        $post->save();

        $row = $this->row(7);
        $this->assertSame('2026-02-10 10:00:00', $row['post_date']);
        $this->assertSame('2026-02-10 05:00:00', $row['post_date_gmt']);
        $this->assertSame('2026-03-01 12:00:00', $row['post_modified']);
        $this->assertSame('2026-03-01 07:00:00', $row['post_modified_gmt']);
        $this->assertSame('2026-02-10 05:00:00', $post->post_date_gmt?->format('Y-m-d H:i:s'));
    }

    public function test_zero_dates_serialize_as_null(): void
    {
        $this->db()->table('posts')->insert(['ID' => 8, 'post_title' => 'No dates', 'post_status' => 'auto-draft']);

        $array = Post::query()->findOrFail(8)->toArray();

        foreach (['post_date', 'post_date_gmt', 'post_modified', 'post_modified_gmt', 'created_at', 'updated_at'] as $key) {
            $this->assertNull($array[$key], $key);
        }
    }

    public function test_serializing_keeps_dates_in_the_app_timezone(): void
    {
        $this->insertPublished(9);
        $post = Post::query()->findOrFail(9);

        $array = $post->toArray();

        $this->assertSame('Asia/Karachi', $post->post_date?->getTimezone()->getName());
        $this->assertSame('2026-02-01 10:00:00', $post->post_date?->format('Y-m-d H:i:s'));
        $this->assertIsString($array['post_date']);
        $this->assertSame(
            Carbon::parse('2026-02-01 05:00:00', 'UTC')->getTimestamp(),
            Carbon::parse($array['post_date'])->getTimestamp()
        );
        $json = json_decode($post->toJson(), true);
        $this->assertIsArray($json);
        $this->assertSame($array['post_date'], $json['created_at']);
        $this->assertFalse($post->isDirty());
    }

    public function test_in_place_date_changes_are_synced_on_insert(): void
    {
        $post = new Post;
        $post->post_title = 'Moved';
        $post->post_status = 'publish';
        $post->post_date = '2026-03-01 09:30:00';
        $post->post_date?->addDay();
        $post->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame('2026-03-02 09:30:00', $row['post_date']);
        $this->assertSame('2026-03-02 04:30:00', $row['post_date_gmt']);
    }

    public function test_in_place_date_changes_are_synced_on_update(): void
    {
        $this->insertPublished(10);

        $post = Post::query()->findOrFail(10);
        $post->post_date?->addDay();
        $post->save();

        $row = $this->row(10);
        $this->assertSame('2026-02-02 10:00:00', $row['post_date']);
        $this->assertSame('2026-02-02 05:00:00', $row['post_date_gmt']);
    }

    public function test_subclass_casts_keep_the_date_casts(): void
    {
        $this->db()->table('posts')->insert(['ID' => 11, 'post_title' => 'Typed', 'post_status' => 'auto-draft', 'menu_order' => 3]);

        $post = CastedPost::query()->findOrFail(11);

        $this->assertNull($post->post_modified);
        $this->assertNull($post->toArray()['post_modified']);
        $this->assertSame(3, $post->getAttribute('menu_order'));
    }

    public function test_no_dates_property(): void
    {
        $this->assertTrue(
            ! property_exists(Post::class, 'dates')
            || (new ReflectionProperty(Post::class, 'dates'))->getDeclaringClass()->getName() !== Post::class
        );
    }

    public function test_connection_is_not_strict_by_default_and_can_be_made_strict(): void
    {
        $this->assertFalse($this->db()->getConfig('strict'));

        Database::connect(['driver' => 'sqlite', 'database' => ':memory:', 'strict' => true], 'strict');

        $this->assertTrue($this->capsule->getConnection('strict')->getConfig('strict'));
    }

    private function insertPublished(int $id): void
    {
        $this->db()->table('posts')->insert([
            'ID' => $id,
            'post_title' => 'Published',
            'post_status' => 'publish',
            'post_date' => '2026-02-01 10:00:00',
            'post_date_gmt' => '2026-02-01 05:00:00',
            'post_modified' => '2026-02-01 10:00:00',
            'post_modified_gmt' => '2026-02-01 05:00:00',
        ]);
    }

    private function db(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        return (array) $this->db()->table('posts')->where('ID', $id)->first();
    }
}
