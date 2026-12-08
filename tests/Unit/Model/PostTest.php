<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Builder\PostBuilder;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());

        $posts = $this->capsule->getConnection('wordpress')->table('posts');
        $posts->insert([
            ['ID' => 1, 'post_title' => 'Hello', 'post_content' => '<p>Body</p>', 'post_excerpt' => 'Short', 'post_name' => 'hello', 'post_status' => 'publish', 'post_type' => 'post', 'post_author' => 7, 'post_parent' => 0, 'guid' => 'https://example.test/?p=1', 'post_mime_type' => '', 'post_date' => '2026-01-02 10:00:00', 'post_modified' => '2026-01-03 11:00:00'],
            ['ID' => 2, 'post_title' => 'Draft', 'post_content' => 'Draft body', 'post_excerpt' => '', 'post_name' => 'draft', 'post_status' => 'draft', 'post_type' => 'post', 'post_author' => 7, 'post_parent' => 0, 'guid' => '', 'post_mime_type' => '', 'post_date' => '2026-01-04 10:00:00', 'post_modified' => '2026-01-04 10:00:00'],
            ['ID' => 3, 'post_title' => 'About', 'post_content' => 'About us', 'post_excerpt' => '', 'post_name' => 'about', 'post_status' => 'publish', 'post_type' => 'page', 'post_author' => 1, 'post_parent' => 0, 'guid' => '', 'post_mime_type' => '', 'post_date' => '2026-01-01 10:00:00', 'post_modified' => '2026-01-01 10:00:00'],
            ['ID' => 4, 'post_title' => 'Team', 'post_content' => 'Our team', 'post_excerpt' => '', 'post_name' => 'team', 'post_status' => 'publish', 'post_type' => 'page', 'post_author' => 1, 'post_parent' => 3, 'guid' => '', 'post_mime_type' => '', 'post_date' => '2026-01-05 10:00:00', 'post_modified' => '2026-01-05 10:00:00'],
            ['ID' => 5, 'post_title' => 'Overdue', 'post_content' => 'Late', 'post_excerpt' => '', 'post_name' => 'overdue', 'post_status' => 'future', 'post_type' => 'post', 'post_author' => 7, 'post_parent' => 0, 'guid' => '', 'post_mime_type' => '', 'post_date' => '2020-01-01 10:00:00', 'post_modified' => '2020-01-01 10:00:00'],
            ['ID' => 6, 'post_title' => 'Scheduled', 'post_content' => 'Soon', 'post_excerpt' => '', 'post_name' => 'scheduled', 'post_status' => 'future', 'post_type' => 'post', 'post_author' => 7, 'post_parent' => 0, 'guid' => '', 'post_mime_type' => '', 'post_date' => '2999-01-01 10:00:00', 'post_modified' => '2999-01-01 10:00:00'],
        ]);

        $db = $this->capsule->getConnection('wordpress');
        $db->table('terms')->insert([['term_id' => 1, 'name' => 'News', 'slug' => 'news'], ['term_id' => 2, 'name' => 'PHP', 'slug' => 'php']]);
        $db->table('term_taxonomy')->insert([['term_taxonomy_id' => 11, 'term_id' => 1, 'taxonomy' => 'category'], ['term_taxonomy_id' => 12, 'term_id' => 2, 'taxonomy' => 'post_tag']]);
        $db->table('term_relationships')->insert([['object_id' => 1, 'term_taxonomy_id' => 11], ['object_id' => 2, 'term_taxonomy_id' => 12]]);
    }

    protected function tearDown(): void
    {
        Database::reset();
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * @group TC-013
     */
    #[Group('TC-013')]
    public function test_aliases_read_the_wordpress_columns(): void
    {
        $post = Post::query()->findOrFail(1);

        $this->assertSame('Hello', $post->title);
        $this->assertSame('<p>Body</p>', $post->content);
        $this->assertSame('Short', $post->excerpt);
        $this->assertSame('hello', $post->slug);
        $this->assertSame('publish', $post->status);
        $this->assertSame('post', $post->type);
        $this->assertSame('https://example.test/?p=1', $post->url);
        $this->assertSame('', $post->mime_type);
        $this->assertEquals(7, $post->author_id);
        $this->assertEquals(0, $post->parent_id);
        $this->assertEquals('2026-01-02 10:00:00', (string) $post->created_at);
        $this->assertEquals('2026-01-03 11:00:00', (string) $post->updated_at);
    }

    /**
     * @group TC-013
     */
    #[Group('TC-013')]
    public function test_aliases_appear_in_arrays(): void
    {
        $array = Post::query()->findOrFail(1)->toArray();

        $this->assertSame('Hello', $array['title']);
        $this->assertSame('hello', $array['slug']);
        $this->assertSame('post_title', Post::getAliases()['title']);
    }

    public function test_writing_an_alias_writes_the_column(): void
    {
        $post = Post::query()->findOrFail(1);
        $post->title = 'Renamed';
        $post->save();

        $this->assertSame('Renamed', $this->capsule->getConnection('wordpress')->table('posts')->where('ID', 1)->value('post_title'));
        $this->assertArrayNotHasKey('title', $post->getAttributes());
    }

    public function test_custom_alias_on_a_subclass(): void
    {
        AliasedPost::addAlias('headline', 'post_title');

        $this->assertSame('Hello', AliasedPost::query()->findOrFail(1)->headline);
        $this->assertSame('post_name', AliasedPost::getAliases()['slug']);
        $this->assertArrayNotHasKey('headline', Post::getAliases());
    }

    public function test_query_returns_post_builder(): void
    {
        $this->assertInstanceOf(PostBuilder::class, Post::query());
    }

    public function test_status_type_slug_and_parent_scopes(): void
    {
        $this->assertSame([2], Post::query()->status('draft')->pluck('ID')->all());
        $this->assertSame([3, 4], Post::query()->type('page')->orderBy('ID')->pluck('ID')->all());
        $this->assertSame([1, 2, 3, 4, 5, 6], Post::query()->typeIn(['post', 'page'])->orderBy('ID')->pluck('ID')->all());
        $this->assertSame([3], Post::query()->slug('about')->pluck('ID')->all());
        $this->assertSame([4], Post::query()->parent(3)->pluck('ID')->all());
    }

    public function test_published_is_a_plain_status_match(): void
    {
        $query = Post::query()->published();

        $this->assertSame([1, 3, 4], $query->orderBy('ID')->pluck('ID')->all());
        $this->assertStringNotContainsString('future', Post::query()->published()->toSql());
        $this->assertSame(['publish'], Post::query()->published()->getBindings());
    }

    public function test_published_including_overdue_adds_past_scheduled_posts(): void
    {
        Carbon::setTestNow('2026-06-01 00:00:00');
        $this->capsule->getConnection('wordpress')->table('posts')->where('ID', 5)->update(['post_date_gmt' => '2020-01-01 05:00:00']);
        $this->capsule->getConnection('wordpress')->table('posts')->where('ID', 6)->update(['post_date_gmt' => '2999-01-01 05:00:00']);

        $this->assertSame([1, 3, 4, 5], Post::query()->publishedIncludingOverdue()->orderBy('ID')->pluck('ID')->all());
        $this->assertSame([1, 5], Post::query()->publishedIncludingOverdue()->type('post')->orderBy('ID')->pluck('ID')->all());
    }

    public function test_overdue_is_judged_by_the_gmt_date(): void
    {
        // Local post_date is in the past for a UTC app, but in GMT the post is still 1 hour away.
        Carbon::setTestNow(Carbon::parse('2026-06-01 10:00:00', 'UTC'));
        $this->capsule->getConnection('wordpress')->table('posts')->where('ID', 6)
            ->update(['post_date' => '2026-06-01 09:00:00', 'post_date_gmt' => '2026-06-01 11:00:00']);

        $this->assertNotContains(6, Post::query()->publishedIncludingOverdue()->pluck('ID')->all());
    }

    public function test_newest_and_oldest_order_by_post_date(): void
    {
        $this->assertSame([6, 4, 2, 1, 3, 5], Post::query()->newest()->pluck('ID')->all());
        $this->assertSame([5, 3, 1, 2, 4, 6], Post::query()->oldest()->pluck('ID')->all());
    }

    public function test_taxonomy_scope_matches_term_slugs(): void
    {
        $this->assertSame([1], Post::query()->taxonomy('category', 'news')->pluck('ID')->all());
        $this->assertSame([1, 2], Post::query()->taxonomy('category', ['news', 'php'])->orWhere(fn ($q) => $q->taxonomy('post_tag', 'php'))->orderBy('ID')->pluck('ID')->all());
        $this->assertSame([], Post::query()->taxonomy('post_tag', 'news')->pluck('ID')->all());
    }

    public function test_search_matches_each_word_in_title_excerpt_or_content(): void
    {
        $this->assertSame([3, 4], Post::query()->search('us team')->orderBy('ID')->pluck('ID')->all());
        $this->assertSame([1], Post::query()->search('Short')->pluck('ID')->all());
    }

    public function test_search_without_words_changes_nothing(): void
    {
        $all = Post::query()->count();

        $this->assertSame($all, Post::query()->search()->count());
        $this->assertSame($all, Post::query()->search(false)->count());
        $this->assertSame($all, Post::query()->search('  %% ')->count());
    }

    public function test_parent_accepts_numeric_strings(): void
    {
        $this->assertSame([4], Post::query()->parent('3')->pluck('ID')->all());
    }

    public function test_an_alias_never_hides_a_real_column(): void
    {
        $post = Post::query()->findOrFail(1);
        $post->setRawAttributes(['ID' => 1, 'post_title' => 'Hello', 'title' => null]);

        $this->assertNull($post->title);
    }

    public function test_a_set_mutator_wins_over_the_alias(): void
    {
        $post = new MutatedPost;
        $post->title = 'Shout';

        $this->assertSame('SHOUT', $post->getAttributes()['title_upper']);
        $this->assertArrayNotHasKey('post_title', $post->getAttributes());
    }

    public function test_added_alias_on_a_subclass_without_its_own_list_is_visible_to_it(): void
    {
        SharedAliasPost::addAlias('heading', 'post_title');

        $this->assertSame('Hello', SharedAliasPost::query()->findOrFail(1)->heading);
    }

    public function test_alias_lookups_are_cached(): void
    {
        $first = Post::getAliases();
        AliasedPost::addAlias('kicker', 'post_excerpt');

        $this->assertSame($first, Post::getAliases());
        $this->assertSame('post_excerpt', AliasedPost::getAliases()['kicker']);
    }

    public function test_pagination(): void
    {
        $page = Post::query()->published()->newest()->paginate(2);

        $this->assertSame(3, $page->total());
        $this->assertSame([4, 1], $page->getCollection()->pluck('ID')->all());
    }
}

class MutatedPost extends Post
{
    public function setTitleAttribute(string $value): void
    {
        $this->attributes['title_upper'] = strtoupper($value);
    }
}

class SharedAliasPost extends Post {}

class AliasedPost extends Post
{
    /** @var array<string, string> */
    protected static $aliases = [];
}
