<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use RuntimeException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Exceptions\TermNotFound;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostComposerTest extends TestCase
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

        $db = $this->db();
        $db->table('options')->insert([
            ['option_name' => 'home', 'option_value' => 'http://example.test/', 'autoload' => 'yes'],
            ['option_name' => 'default_comment_status', 'option_value' => 'open', 'autoload' => 'yes'],
            ['option_name' => 'default_ping_status', 'option_value' => 'closed', 'autoload' => 'yes'],
        ]);
        $db->table('posts')->insert([
            ['ID' => 1, 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_name' => 'pixel', 'guid' => 'http://example.test/pixel.png'],
            ['ID' => 2, 'post_type' => 'post', 'post_status' => 'publish', 'post_name' => 'hello', 'guid' => 'http://example.test/?p=2'],
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'PHP', 'slug' => 'php', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 11, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 12, 'term_id' => 2, 'taxonomy' => 'post_tag', 'description' => '', 'parent' => 0, 'count' => 0],
        ]);
    }

    protected function tearDown(): void
    {
        Post::flushEventListeners();
        PostMeta::flushEventListeners();
        PostMeta::unsetEventDispatcher();
        Carbon::setTestNow();
        if ($this->timezone !== null) {
            date_default_timezone_set($this->timezone);
        }
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int $id): array
    {
        return (array) $this->db()->table('posts')->where('ID', $id)->first();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private static function ints(array $row): array
    {
        foreach (['post_author', 'post_parent', 'menu_order', 'comment_count'] as $column) {
            $row[$column] = (int) $row[$column];
        }

        return $row;
    }

    private function termCount(int $id): int
    {
        return (int) $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $id)->value('count');
    }

    /**
     * @return list<int>
     */
    private function links(int $objectId): array
    {
        $ids = array_map('intval', $this->db()->table('term_relationships')
            ->where('object_id', $objectId)->pluck('term_taxonomy_id')->all());
        sort($ids);

        return $ids;
    }

    private function load(int $id): Post
    {
        /** @var Post $post */
        $post = Post::query()->findOrFail($id);

        return $post;
    }

    public function test_new_post_gets_every_column(): void
    {
        $post = Post::compose()->title('Hello World')->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame([
            'post_author' => 0,
            'post_date' => '2026-03-01 12:00:00',
            'post_date_gmt' => Post::ZERO_DATE,
            'post_content' => '',
            'post_title' => 'Hello World',
            'post_excerpt' => '',
            'post_status' => 'draft',
            'comment_status' => 'open',
            'ping_status' => 'closed',
            'post_password' => '',
            'post_name' => 'hello-world',
            'to_ping' => '',
            'pinged' => '',
            'post_modified' => '2026-03-01 12:00:00',
            'post_modified_gmt' => '2026-03-01 07:00:00',
            'post_content_filtered' => '',
            'post_parent' => 0,
            'guid' => 'http://example.test/?p='.$post->ID,
            'menu_order' => 0,
            'post_type' => 'post',
            'post_mime_type' => '',
            'comment_count' => 0,
        ], self::ints(array_diff_key($row, ['ID' => true])));
        $this->assertTrue($post->exists);
        $this->assertTrue($post->wasRecentlyCreated);
        $this->assertFalse($post->isDirty());
    }

    public function test_options_missing_fall_back_to_open(): void
    {
        $this->db()->table('options')->whereIn('option_name', ['default_comment_status', 'default_ping_status'])->delete();

        $row = $this->row((int) Post::compose()->title('x')->save()->ID);

        $this->assertSame('open', $row['comment_status']);
        $this->assertSame('open', $row['ping_status']);
    }

    public function test_page_compose_writes_page(): void
    {
        $page = Page::compose()->title('About')->status('publish')->save();

        $this->assertInstanceOf(Page::class, $page);
        $row = $this->row((int) $page->ID);
        $this->assertSame('page', $row['post_type']);
        $this->assertSame('closed', $row['comment_status']);
        $this->assertSame('closed', $row['ping_status']);
        $this->assertSame('http://example.test/?page_id='.$page->ID, $row['guid']);
        $this->assertSame('about', $row['post_name']);
    }

    public function test_custom_type_guid_and_closed_discussion(): void
    {
        $post = Post::compose()->title('Dune')->with(['post_type' => 'book'])->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame('http://example.test/?post_type=book&p='.$post->ID, $row['guid']);
        $this->assertSame('closed', $row['comment_status']);
    }

    public function test_fixed_type_rejects_other_type(): void
    {
        try {
            Page::compose()->title('x')->with(['post_type' => 'post'])->save();
            $this->fail('expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('page', $e->getMessage());
        }

        $this->assertSame(2, $this->db()->table('posts')->count());
    }

    public function test_new_post_defaults_to_draft(): void
    {
        $post = Post::compose()->title('Draft')->save();

        $this->assertSame('draft', $this->row((int) $post->ID)['post_status']);
    }

    public function test_future_date_makes_future(): void
    {
        $post = Post::compose()->title('Later')->publishAt('2026-03-02 09:00:00')->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame('future', $row['post_status']);
        $this->assertSame('2026-03-02 09:00:00', $row['post_date']);

        $post = Post::compose()->title('Later 2')->status('publish')->publishAt(Carbon::now()->addMinute())->save();
        $this->assertSame('future', $this->row((int) $post->ID)['post_status']);
    }

    public function test_future_post_gets_gmt_date(): void
    {
        $post = Post::compose()->title('Later')->publishAt('2026-03-02 09:00:00')->save();

        $this->assertSame('2026-03-02 04:00:00', $this->row((int) $post->ID)['post_date_gmt']);
        $this->assertNotSame(Post::ZERO_DATE, $this->row((int) $post->ID)['post_date_gmt']);
    }

    public function test_future_status_with_past_date_publishes(): void
    {
        $past = Post::compose()->title('Past')->status('future')->publishAt('2026-02-01 08:00:00')->save();
        $now = Post::compose()->title('Now')->status('future')->publishAt(Carbon::now())->save();
        $undated = Post::compose()->title('Undated')->status('future')->save();

        $this->assertSame('publish', $this->row((int) $past->ID)['post_status']);
        $this->assertSame('publish', $this->row((int) $now->ID)['post_status'], 'exactly now is not in the future');
        $this->assertSame('publish', $this->row((int) $undated->ID)['post_status']);
        $this->assertSame('2026-02-01 03:00:00', $this->row((int) $past->ID)['post_date_gmt']);
    }

    public function test_draft_with_future_date_stays_draft(): void
    {
        $post = Post::compose()->title('Planned')->status('draft')->publishAt('2026-04-01 10:00:00')->save();

        $this->assertSame('draft', $this->row((int) $post->ID)['post_status']);
    }

    public function test_publishing_a_draft_without_date_takes_now(): void
    {
        $draft = Post::compose()->title('Old draft')->publishAt('2026-01-01 10:00:00')->status('draft')->save();
        $this->assertSame(Post::ZERO_DATE, $this->row((int) $draft->ID)['post_date_gmt']);

        Carbon::setTestNow('2026-03-05 12:00:00');
        Post::compose($this->load((int) $draft->ID))->status('publish')->save();

        $row = $this->row((int) $draft->ID);
        $this->assertSame('publish', $row['post_status']);
        $this->assertSame('2026-03-05 12:00:00', $row['post_date']);
        $this->assertSame('2026-03-05 07:00:00', $row['post_date_gmt']);
    }

    public function test_publishing_a_draft_with_a_fixed_date_keeps_it(): void
    {
        $this->db()->table('posts')->insert([
            'ID' => 5, 'post_type' => 'post', 'post_status' => 'draft', 'post_name' => 'fixed',
            'post_date' => '2026-01-01 10:00:00', 'post_date_gmt' => '2026-01-01 05:00:00',
        ]);

        Post::compose($this->load(5))->status('publish')->save();

        $this->assertSame('2026-01-01 10:00:00', $this->row(5)['post_date']);
    }

    public function test_publish_at_is_written_when_the_status_comes_from_with(): void
    {
        $post = Post::compose()->title('Dated')->with(['post_status' => 'publish'])->publishAt('2026-02-01 08:00:00')->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame('publish', $row['post_status']);
        $this->assertSame('2026-02-01 08:00:00', $row['post_date']);
        $this->assertSame('2026-02-01 03:00:00', $row['post_date_gmt']);
    }

    public function test_status_setter_wins_over_with_status(): void
    {
        $byColumn = Post::compose()->title('A')->with(['post_status' => 'draft'])->status('publish')->save();
        $byAlias = Post::compose()->title('B')->status('publish')->with(['status' => 'draft'])->save();
        $scheduled = Post::compose()->title('C')->with(['post_status' => 'draft'])->status('publish')
            ->publishAt('2026-03-02 09:00:00')->save();

        $this->assertSame('publish', $this->row((int) $byColumn->ID)['post_status']);
        $this->assertSame('publish', $this->row((int) $byAlias->ID)['post_status']);
        $this->assertSame('future', $this->row((int) $scheduled->ID)['post_status'], 'the setter status goes through the rules');
    }

    public function test_scheduling_a_dated_draft_keeps_its_date(): void
    {
        $draft = Post::compose()->title('Planned')->status('draft')->publishAt('2026-03-08 09:00:00')->save();
        $this->assertSame(Post::ZERO_DATE, $this->row((int) $draft->ID)['post_date_gmt']);

        Post::compose($this->load((int) $draft->ID))->status('future')->save();

        $row = $this->row((int) $draft->ID);
        $this->assertSame('future', $row['post_status']);
        $this->assertSame('2026-03-08 09:00:00', $row['post_date']);
        $this->assertSame('2026-03-08 04:00:00', $row['post_date_gmt']);
    }

    public function test_scheduling_an_undated_draft_takes_now(): void
    {
        $draft = Post::compose()->title('Undated')->save();
        $this->assertSame('2026-03-01 12:00:00', $this->row((int) $draft->ID)['post_date']);
        $this->assertSame(Post::ZERO_DATE, $this->row((int) $draft->ID)['post_date_gmt']);

        Carbon::setTestNow('2026-03-05 12:00:00');
        Post::compose($this->load((int) $draft->ID))->status('future')->save();

        $row = $this->row((int) $draft->ID);
        $this->assertSame('2026-03-05 12:00:00', $row['post_date']);
        $this->assertSame('publish', $row['post_status'], 'a date that is not in the future publishes');
        $this->assertSame('2026-03-05 07:00:00', $row['post_date_gmt']);
    }

    public function test_publishing_a_draft_keeps_a_post_date_given_in_with(): void
    {
        $draft = Post::compose()->title('Old draft')->save();

        Post::compose($this->load((int) $draft->ID))->with(['post_date' => '2026-02-10 10:00:00'])->status('publish')->save();

        $row = $this->row((int) $draft->ID);
        $this->assertSame('publish', $row['post_status']);
        $this->assertSame('2026-02-10 10:00:00', $row['post_date']);
        $this->assertSame('2026-02-10 05:00:00', $row['post_date_gmt']);
    }

    public function test_edit_keeps_future_status_when_untouched(): void
    {
        $post = Post::compose()->title('Later')->publishAt('2026-03-02 09:00:00')->save();

        Carbon::setTestNow('2026-03-10 12:00:00');
        Post::compose($this->load((int) $post->ID))->content('<p>Edited</p>')->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame('future', $row['post_status']);
        $this->assertSame('<p>Edited</p>', $row['post_content']);
    }

    public function test_published_post_given_future_date_becomes_future(): void
    {
        Post::compose($this->load(2))->publishAt('2026-04-01 10:00:00')->save();

        $this->assertSame('future', $this->row(2)['post_status']);
    }

    public function test_title_change_keeps_slug(): void
    {
        $post = Post::compose()->title('First title')->status('publish')->save();

        Post::compose($this->load((int) $post->ID))->title('Second title')->save();

        $this->assertSame('first-title', $this->row((int) $post->ID)['post_name']);
    }

    public function test_draft_without_slug_gets_one_when_published(): void
    {
        $draft = Post::compose()->status('draft')->save();
        $this->assertSame('', $this->row((int) $draft->ID)['post_name']);

        Post::compose($this->load((int) $draft->ID))->title('Hello')->status('publish')->save();

        $this->assertSame('hello-2', $this->row((int) $draft->ID)['post_name']);
    }

    public function test_untitled_published_post_is_named_by_id(): void
    {
        $post = Post::compose()->status('publish')->save();

        $this->assertSame((string) $post->ID, $this->row((int) $post->ID)['post_name']);
    }

    public function test_duplicate_titles_get_unique_slugs(): void
    {
        $first = Post::compose()->title('Hello')->status('publish')->save();
        $second = Post::compose()->title('Hello')->status('publish')->save();
        $page = Page::compose()->title('Hello')->save();
        $arabic = Post::compose()->title('خبر')->save();

        $this->assertSame('hello-2', $this->row((int) $first->ID)['post_name']);
        $this->assertSame('hello-3', $this->row((int) $second->ID)['post_name']);
        $this->assertSame('hello', $this->row((int) $page->ID)['post_name'], 'slugs are unique per post type');
        $this->assertSame('%d8%ae%d8%a8%d8%b1', $this->row((int) $arabic->ID)['post_name']);
    }

    public function test_guid_written_after_insert_and_kept_on_update(): void
    {
        $post = Post::compose()->title('Hello there')->save();
        $guid = 'http://example.test/?p='.$post->ID;
        $this->assertSame($guid, $post->guid);
        $this->assertSame($guid, $this->row((int) $post->ID)['guid']);

        $this->db()->table('options')->where('option_name', 'home')->update(['option_value' => 'https://moved.test']);
        Post::compose($this->load((int) $post->ID))->status('publish')->save();

        $this->assertSame($guid, $this->row((int) $post->ID)['guid']);
    }

    public function test_with_then_setters_precedence(): void
    {
        $post = Post::compose()
            ->title('From setter')
            ->with(['title' => 'From with', 'post_excerpt' => 'Excerpt', 'menu_order' => 3])
            ->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame('From setter', $row['post_title']);
        $this->assertSame('Excerpt', $row['post_excerpt']);
        $this->assertSame(3, (int) $row['menu_order']);
        $this->assertSame('from-setter', $row['post_name']);
    }

    public function test_explicit_columns_are_not_overwritten(): void
    {
        $post = Post::compose()
            ->title('Hello')
            ->slug('hello')
            ->commentStatus('closed')
            ->pingStatus('open')
            ->with([
                'post_status' => 'publish',
                'guid' => 'urn:custom',
                'post_date' => '2026-05-01 10:00:00',
                'post_date_gmt' => '2026-05-01 10:00:00',
                'to_ping' => 'http://a.test',
            ])
            ->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame('hello', $row['post_name'], 'an explicit slug is not made unique');
        $this->assertSame('publish', $row['post_status'], 'a with() status is not resolved');
        $this->assertSame('urn:custom', $row['guid']);
        $this->assertSame('2026-05-01 10:00:00', $row['post_date_gmt']);
        $this->assertSame('closed', $row['comment_status']);
        $this->assertSame('open', $row['ping_status']);
        $this->assertSame('http://a.test', $row['to_ping']);
    }

    public function test_setters_write_their_columns(): void
    {
        $parent = $this->load(2);
        $post = Post::compose()
            ->title('T')->content('C')->excerpt('E')->status('pending')
            ->parent($parent)->menuOrder(4)->password('secret')->author(9)
            ->save();

        $row = $this->row((int) $post->ID);
        $this->assertSame(['C', 'E', 'pending', 2, 4, 'secret', 9], [
            $row['post_content'], $row['post_excerpt'], $row['post_status'],
            (int) $row['post_parent'], (int) $row['menu_order'], $row['post_password'], (int) $row['post_author'],
        ]);

        Post::compose($this->load((int) $post->ID))->parent(0)->save();
        $this->assertSame(0, (int) $this->row((int) $post->ID)['post_parent']);
    }

    public function test_terms_featured_image_meta_applied(): void
    {
        $post = Post::compose()
            ->title('Full')
            ->status('publish')
            ->terms('category', ['News'])
            ->terms('tag', ['php', 'Laravel'], create: true)
            ->featuredImage(1)
            ->meta(['subtitle' => 'Hi', 'rating' => 5])
            ->save();

        $id = (int) $post->ID;
        $laravel = (int) $this->db()->table('term_taxonomy')->join('terms', 'terms.term_id', '=', 'term_taxonomy.term_id')
            ->where('terms.slug', 'laravel')->value('term_taxonomy_id');
        $this->assertSame([11, 12, $laravel], $this->links($id));
        $this->assertSame(1, $this->termCount(11));
        $this->assertSame(1, $this->termCount(12));
        $this->assertSame(1, $this->termCount($laravel));
        $this->assertSame('1', (string) $this->db()->table('postmeta')->where('post_id', $id)->where('meta_key', '_thumbnail_id')->value('meta_value'));
        $this->assertSame('Hi', $post->getMeta('subtitle'));
        $this->assertSame('5', (string) $post->getMeta('rating'));
        $this->assertTrue($post->hasTerm('tag', 'laravel'));

        $attachment = Attachment::query()->findOrFail(1);
        Post::compose($this->load($id))->featuredImage($attachment)->save();
        $this->assertSame(1, $this->db()->table('postmeta')->where('post_id', $id)->where('meta_key', '_thumbnail_id')->count());

        Post::compose($this->load($id))->featuredImage(null)->save();
        $this->assertSame(0, $this->db()->table('postmeta')->where('post_id', $id)->where('meta_key', '_thumbnail_id')->count());
    }

    public function test_draft_terms_are_linked_but_not_counted(): void
    {
        $post = Post::compose()->title('Draft')->terms('category', ['News'])->save();

        $this->assertSame([11], $this->links((int) $post->ID));
        $this->assertSame(0, $this->termCount(11));

        Post::compose($this->load((int) $post->ID))->status('publish')->save();
        $this->assertSame(1, $this->termCount(11));
    }

    public function test_terms_called_twice_replaces(): void
    {
        $post = Post::compose()
            ->title('Twice')
            ->status('publish')
            ->terms('post_tag', ['php'])
            ->terms('tag', [])
            ->terms('category', ['News'])
            ->save();

        $this->assertSame([11], $this->links((int) $post->ID));
        $this->assertSame(0, $this->termCount(12));
    }

    public function test_a_cancelled_meta_insert_rolls_the_post_back(): void
    {
        PostMeta::setEventDispatcher(new Dispatcher);
        PostMeta::creating(static fn (): bool => false);
        $posts = $this->db()->table('posts')->count();

        $composer = Post::compose()->title('With meta')->meta(['subtitle' => 'Hi']);
        $thrown = null;

        try {
            $composer->save();
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'expected the save to throw');
        $this->assertSame($posts, $this->db()->table('posts')->count());
        $this->assertSame(0, $this->db()->table('postmeta')->count());
        $this->assertFalse($composer->model()->exists);
        $this->assertNull($composer->model()->getKey());
    }

    public function test_a_cancelled_featured_image_rolls_the_post_back(): void
    {
        PostMeta::setEventDispatcher(new Dispatcher);
        PostMeta::creating(static fn (): bool => false);
        $posts = $this->db()->table('posts')->count();
        $thrown = null;

        try {
            Post::compose()->title('With image')->featuredImage(1)->save();
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'expected the save to throw');
        $this->assertSame($posts, $this->db()->table('posts')->count());
        $this->assertSame(0, $this->db()->table('postmeta')->count());
    }

    public function test_failure_rolls_back_and_restores_the_model(): void
    {
        $composer = Post::compose()
            ->title('Broken')
            ->status('publish')
            ->meta(['subtitle' => 'Hi'])
            ->featuredImage(1)
            ->terms('category', ['Missing']);

        try {
            $composer->save();
            $this->fail('expected TermNotFound');
        } catch (TermNotFound) {
        }

        $this->assertSame(2, $this->db()->table('posts')->count());
        $this->assertSame(0, $this->db()->table('postmeta')->count());
        $this->assertSame(0, $this->db()->table('term_relationships')->count());

        $this->db()->table('terms')->insert(['term_id' => 3, 'name' => 'Missing', 'slug' => 'missing', 'term_group' => 0]);
        $this->db()->table('term_taxonomy')->insert(['term_taxonomy_id' => 13, 'term_id' => 3, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0]);

        $post = $composer->save();
        $this->assertTrue($post->exists);
        $this->assertSame([13], $this->links((int) $post->ID));
        $this->assertSame(1, $this->termCount(13));
        $this->assertSame(3, $this->db()->table('posts')->count());
        $this->assertSame('broken', $this->row((int) $post->ID)['post_name']);
    }

    public function test_failure_restores_a_new_model_exactly(): void
    {
        $failing = Post::compose()->title('Broken')->terms('category', ['Missing']);
        $model = $failing->model();
        $before = [$model->exists, $model->getKey(), $model->getAttributes(), $model->getRawOriginal(), $model->wasRecentlyCreated];

        try {
            $failing->save();
            $this->fail('expected TermNotFound');
        } catch (TermNotFound) {
        }

        $this->assertSame($before, [$model->exists, $model->getKey(), $model->getAttributes(), $model->getRawOriginal(), $model->wasRecentlyCreated]);
        $this->assertFalse($model->exists);
        $this->assertNull($model->getKey());
    }

    public function test_failure_restores_an_existing_model(): void
    {
        $post = $this->load(2);
        $before = [$post->getAttributes(), $post->getRawOriginal()];

        try {
            Post::compose($post)->title('Renamed')->status('draft')->terms('category', ['Missing'])->save();
            $this->fail('expected TermNotFound');
        } catch (TermNotFound) {
        }

        $this->assertSame($before, [$post->getAttributes(), $post->getRawOriginal()]);
        $this->assertTrue($post->exists);
        $this->assertSame('publish', $this->row(2)['post_status']);
        $this->assertSame('', $this->row(2)['post_title']);
    }

    public function test_failure_restores_a_new_model_with_a_date_object(): void
    {
        $failing = Post::compose()->title('Broken')->publishAt(Carbon::now()->addDay())->terms('category', ['Missing']);
        $model = $failing->model();
        $before = $model->getAttributes();

        try {
            $failing->save();
            $this->fail('expected TermNotFound');
        } catch (TermNotFound) {
        }

        $this->assertSame($before, $model->getAttributes());
        $this->assertNull($model->getAttribute('post_date'));
    }

    public function test_failure_restores_loaded_relations(): void
    {
        $post = $this->load(2);
        $post->load('meta');
        $this->assertNull($post->getMeta('subtitle'));

        try {
            Post::compose($post)->meta(['subtitle' => 'Hi'])->terms('category', ['Missing'])->save();
            $this->fail('expected TermNotFound');
        } catch (TermNotFound) {
        }

        $this->assertNull($post->getMeta('subtitle'));
        $this->assertSame(0, $this->db()->table('postmeta')->count());
    }

    public function test_compose_rejects_unsaved_post_or_other_class(): void
    {
        foreach ([
            fn () => Post::compose(new Post),
            fn () => Page::compose($this->load(2)),
        ] as $call) {
            try {
                $call();
                $this->fail('expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame($this->load(2)->ID, Post::compose($this->load(2))->save()->ID);
    }

    public function test_save_returns_the_given_model(): void
    {
        $post = $this->load(2);

        $this->assertSame($post, Post::compose($post)->content('x')->save());
    }

    public function test_author_accepts_model_or_int(): void
    {
        $author = $this->load(2);

        $byModel = Post::compose()->title('a')->author($author)->save();
        $byInt = Post::compose()->title('b')->author(7)->save();

        $this->assertSame(2, (int) $this->row((int) $byModel->ID)['post_author']);
        $this->assertSame(7, (int) $this->row((int) $byInt->ID)['post_author']);

        $this->expectException(InvalidArgumentException::class);
        Post::compose()->title('c')->author(new Post);
    }

    public function test_invalid_featured_image_throws_before_any_write(): void
    {
        foreach ([0, new Attachment] as $image) {
            try {
                Post::compose()->title('x')->featuredImage($image)->save();
                $this->fail('expected InvalidArgumentException');
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->assertSame(2, $this->db()->table('posts')->count());
    }

    public function test_invalid_status_values_throw(): void
    {
        $this->expectException(InvalidArgumentException::class);
        Post::compose()->commentStatus('maybe');
    }

    public function test_edit_changing_status_and_terms_counts_both(): void
    {
        $post = Post::compose()->title('Draft')->terms('category', ['News'])->save();

        Post::compose($this->load((int) $post->ID))->status('publish')
            ->terms('category', [])->terms('post_tag', ['php'])->save();

        $this->assertSame([12], $this->links((int) $post->ID));
        $this->assertSame(0, $this->termCount(11));
        $this->assertSame(1, $this->termCount(12));
    }

    public function test_edit_changing_status_locks_terms_before_the_row(): void
    {
        $post = Post::compose()->title('Draft')->terms('category', ['News'])->save();
        $this->db()->enableQueryLog();

        Post::compose($this->load((int) $post->ID))->status('publish')->save();

        $queries = array_map(static fn (array $entry): string => strtolower((string) $entry['query']), $this->db()->getQueryLog());
        $lock = array_key_first(array_filter($queries, static fn (string $q): bool => str_starts_with($q, 'select "term_taxonomy_id" from "wp_term_taxonomy"')));
        $row = array_key_first(array_filter($queries, static fn (string $q): bool => str_starts_with($q, 'update "wp_posts"')));
        $this->assertNotNull($lock);
        $this->assertNotNull($row);
        $this->assertLessThan($row, $lock);
    }

    public function test_link_added_during_the_save_is_recounted(): void
    {
        $post = Post::compose()->title('Draft')->terms('category', ['News'])->save();
        $id = (int) $post->ID;
        $db = $this->db();
        Post::updating(static function (Post $post) use ($db, $id): void {
            // Another writer links a tag between compose's first read and its row update.
            if ((int) $post->getKey() === $id && $db->table('term_relationships')->where('object_id', $id)->where('term_taxonomy_id', 12)->doesntExist()) {
                $db->table('term_relationships')->insert(['object_id' => $id, 'term_taxonomy_id' => 12, 'term_order' => 0]);
            }
        });

        Post::compose($this->load($id))->status('publish')->save();

        $this->assertSame([11, 12], $this->links($id));
        $this->assertSame(1, $this->termCount(11));
        $this->assertSame(1, $this->termCount(12));
    }

    public function test_edit_locks_term_targets_with_the_linked_terms_before_the_row(): void
    {
        $this->db()->table('terms')->insert(['term_id' => 3, 'name' => 'Early', 'slug' => 'early', 'term_group' => 0]);
        $this->db()->table('term_taxonomy')->insert(['term_taxonomy_id' => 5, 'term_id' => 3, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0]);
        $post = Post::compose()->title('Draft')->terms('category', ['News'])->save();
        $this->db()->enableQueryLog();

        Post::compose($this->load((int) $post->ID))->status('publish')->terms('category', [3, 'news'])->save();

        $log = $this->db()->getQueryLog();
        $row = array_key_first(array_filter($log, static fn (array $e): bool => str_starts_with(strtolower((string) $e['query']), 'update "wp_posts"')));
        $locks = array_filter($log, static fn (array $e): bool => str_starts_with(strtolower((string) $e['query']), 'select "term_taxonomy_id" from "wp_term_taxonomy" where "term_taxonomy_id" in'));
        $first = array_key_first($locks);
        $this->assertNotNull($row);
        $this->assertNotNull($first);
        $this->assertLessThan($row, $first);
        $this->assertSame([5, 11], array_map('intval', $locks[$first]['bindings']), 'one sorted pass over linked terms and integer targets');
        $this->assertSame([5, 11], $this->links((int) $post->ID));
        $this->assertSame(1, $this->termCount(5));
        $this->assertSame(1, $this->termCount(11));
    }

    public function test_composer_edit_restores_the_recount_on_plain_saves(): void
    {
        $post = Post::compose()->title('Draft')->terms('category', ['News'])->save();
        $post = $this->load((int) $post->ID);
        Post::compose($post)->status('publish')->save();
        $this->assertSame(1, $this->termCount(11));

        $post->post_status = 'draft';
        $post->save();

        $this->assertSame(0, $this->termCount(11));
    }

    public function test_update_with_status_change_recounts_once_per_term(): void
    {
        $post = Post::compose()->title('Draft')->terms('category', ['News'])->save();
        $this->db()->enableQueryLog();

        Post::compose($this->load((int) $post->ID))->status('publish')->save();

        $updates = array_filter(
            $this->db()->getQueryLog(),
            static fn (array $entry): bool => str_starts_with(strtolower((string) $entry['query']), 'update "wp_term_taxonomy"')
        );
        $this->assertCount(1, $updates);
        $this->assertSame(1, $this->termCount(11));
    }
}
