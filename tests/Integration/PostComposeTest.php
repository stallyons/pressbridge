<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Casts\WordPressDate;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Support\TermCounter;

/**
 * Post compose against the 7.1 fixture, checked against rows WordPress wrote.
 * Each test runs in a transaction that is rolled back, so the fixture keeps
 * its state.
 */
class PostComposeTest extends IntegrationTestCase
{
    private bool $connected = false;

    protected function setUp(): void
    {
        parent::setUp();

        $fixture = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
        $this->db()->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->connected && $this->db()->transactionLevel() > 0) {
            $this->db()->rollBack();
        }

        Carbon::setTestNow();
        Post::flushEventListeners();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    /**
     * @return array<string, mixed>
     */
    private function row(int|string $id): array
    {
        return (array) $this->db()->table('posts')->where('ID', $id)->first();
    }

    /**
     * @return array<string, mixed>
     */
    private function rowNamed(string $name): array
    {
        return (array) $this->db()->table('posts')->where('post_name', $name)->first();
    }

    private function termTaxonomyId(string $taxonomy, string $slug): int
    {
        return (int) $this->db()->table('term_taxonomy')
            ->join('terms', 'terms.term_id', '=', 'term_taxonomy.term_id')
            ->where('term_taxonomy.taxonomy', $taxonomy)
            ->where('terms.slug', $slug)
            ->value('term_taxonomy.term_taxonomy_id');
    }

    private function storedCount(int $termTaxonomyId): int
    {
        return (int) $this->db()->table('term_taxonomy')->where('term_taxonomy_id', $termTaxonomyId)->value('count');
    }

    private function option(string $name): string
    {
        return (string) $this->db()->table('options')->where('option_name', $name)->value('option_value');
    }

    private function home(): string
    {
        return rtrim($this->option('home'), '/');
    }

    /**
     * @group TC-021
     */
    #[Group('TC-021')]
    public function test_compose_writes_a_complete_scheduled_post(): void
    {
        $news = $this->termTaxonomyId('category', 'pb-news');
        $newsCount = $this->storedCount($news);
        $attachment = (int) $this->rowNamed('pb-pixel')['ID'];
        $this->assertGreaterThan(0, $attachment);

        $post = Post::compose()
            ->title('PB Composed Post')
            ->content('<p>Composed.</p>')
            ->publishAt(Carbon::now()->addDay())
            ->terms('category', ['PB News'])
            ->terms('post_tag', ['pb-new-tag'], create: true)
            ->featuredImage($attachment)
            ->meta(['pb_subtitle' => 'Subtitle'])
            ->save();

        $row = $this->row($post->ID);
        $written = $this->rowNamed('pb-future-post');

        foreach ($row as $column => $value) {
            $this->assertNotNull($value, "{$column} is set");
        }
        $this->assertSame(array_keys($written), array_keys($row));
        $this->assertSame('future', $row['post_status']);
        $this->assertSame($written['post_status'], $row['post_status']);
        $this->assertSame($written['post_type'], $row['post_type']);
        // The seed gives its posts explicit discussion values, so a post's
        // defaults are checked against the Discussion options instead.
        $this->assertSame($this->option('default_comment_status'), $row['comment_status']);
        $this->assertSame($this->option('default_ping_status'), $row['ping_status']);
        $this->assertSame($this->home().'/?p='.$written['ID'], $written['guid'], 'WordPress writes this GUID form');
        $this->assertSame($this->home().'/?p='.$row['ID'], $row['guid']);
        $this->assertNotSame(WordPressDate::ZERO_DATE, $row['post_date_gmt']);
        $this->assertSame(WordPressDate::toGmt((string) $row['post_date']), $row['post_date_gmt']);
        $this->assertSame('pb-composed-post', $row['post_name']);

        $this->assertSame((string) $attachment, (string) $this->db()->table('postmeta')
            ->where('post_id', $post->ID)->where('meta_key', '_thumbnail_id')->value('meta_value'));
        $this->assertSame('Subtitle', (string) $this->db()->table('postmeta')
            ->where('post_id', $post->ID)->where('meta_key', 'pb_subtitle')->value('meta_value'));

        $tag = $this->termTaxonomyId('post_tag', 'pb-new-tag');
        $this->assertGreaterThan(0, $tag, 'the tag was created');
        $this->assertSame(2, $this->db()->table('term_relationships')
            ->where('object_id', $post->ID)->whereIn('term_taxonomy_id', [$news, $tag])->count());
        $this->assertSame($newsCount, $this->storedCount($news), 'a scheduled post is not counted');
        foreach ([$news, $tag] as $id) {
            $this->assertSame(TermCounter::count($post, $id), $this->storedCount($id), "count of {$id}");
        }

        // A scheduled post is published by giving it a date that has come.
        Post::compose($post)->status('publish')->publishAt(Carbon::now()->subMinute())->save();

        $this->assertSame('publish', $this->row($post->ID)['post_status']);
        $this->assertSame($newsCount + 1, $this->storedCount($news));
        $this->assertSame(1, $this->storedCount($tag));
        foreach ([$news, $tag] as $id) {
            $this->assertSame(TermCounter::count($post, $id), $this->storedCount($id), "count of {$id}");
        }
    }

    /**
     * @group TC-021
     */
    #[Group('TC-021')]
    public function test_plain_save_publishing_a_composed_post_recounts(): void
    {
        $news = $this->termTaxonomyId('category', 'pb-news');
        $newsCount = $this->storedCount($news);

        $post = Post::compose()
            ->title('PB Plain Publish')
            ->publishAt(Carbon::now()->addDay())
            ->terms('category', ['PB News'])
            ->save();
        $this->assertSame('future', $this->row($post->ID)['post_status']);
        $this->assertSame($newsCount, $this->storedCount($news));

        $post->post_status = 'publish';
        $post->post_date = Carbon::now()->subMinute();
        $this->assertTrue($post->save());

        $this->assertSame('publish', $this->row($post->ID)['post_status']);
        $this->assertSame($newsCount + 1, $this->storedCount($news));
        $this->assertSame(TermCounter::count($post, $news), $this->storedCount($news));
    }

    /**
     * @group TC-021
     */
    #[Group('TC-021')]
    public function test_edit_locks_linked_terms_before_the_post_row(): void
    {
        $news = $this->termTaxonomyId('category', 'pb-news');
        $newsCount = $this->storedCount($news);
        $draft = Post::compose()->title('PB Lock Order')->terms('category', ['PB News'])->save();
        $this->assertSame('draft', $this->row($draft->ID)['post_status']);

        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
        Post::compose($draft)->status('publish')->save();
        $queries = array_map(
            static fn (array $entry): string => strtolower((string) $entry['query']),
            $this->db()->getQueryLog()
        );
        $this->db()->disableQueryLog();

        $termTaxonomy = '`'.$this->db()->getTablePrefix().'term_taxonomy`';
        $posts = '`'.$this->db()->getTablePrefix().'posts`';
        $lock = $this->firstIndex($queries, static fn (string $q): bool => str_contains($q, 'from '.$termTaxonomy)
            && str_ends_with(rtrim($q), 'for update'));
        $rowUpdate = $this->firstIndex($queries, static fn (string $q): bool => str_starts_with($q, 'update '.$posts));
        $countUpdates = array_filter($queries, static fn (string $q): bool => str_starts_with($q, 'update '.$termTaxonomy));

        $this->assertNotNull($lock, 'the linked terms are locked');
        $this->assertNotNull($rowUpdate, 'the post row is updated');
        $this->assertLessThan($rowUpdate, $lock, 'term_taxonomy rows are locked before the post row');
        $this->assertCount(1, $countUpdates, 'one count update per linked term');
        $this->assertSame($newsCount + 1, $this->storedCount($news));
        $this->assertSame(TermCounter::count($draft, $news), $this->storedCount($news));
    }

    /**
     * @group TC-021
     */
    #[Group('TC-021')]
    public function test_edit_recollects_links_after_the_row_update(): void
    {
        $news = $this->termTaxonomyId('category', 'pb-news');
        $tag = $this->termTaxonomyId('post_tag', 'pb-tag-three');
        $newsCount = $this->storedCount($news);
        $tagCount = $this->storedCount($tag);
        $draft = Post::compose()->title('PB Late Link')->terms('category', ['PB News'])->save();
        $id = (int) $draft->ID;
        $db = $this->db();
        Post::updating(static function (Post $post) use ($db, $id, $tag): void {
            // Stands in for another writer linking a tag after compose's first read.
            if ((int) $post->getKey() === $id) {
                $db->table('term_relationships')->insertOrIgnore(['object_id' => $id, 'term_taxonomy_id' => $tag, 'term_order' => 0]);
            }
        });

        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
        Post::compose($draft)->status('publish')->save();
        $queries = array_map(
            static fn (array $entry): string => strtolower((string) $entry['query']),
            $this->db()->getQueryLog()
        );
        $this->db()->disableQueryLog();

        $posts = '`'.$this->db()->getTablePrefix().'posts`';
        $relationships = '`'.$this->db()->getTablePrefix().'term_relationships`';
        $rowUpdate = $this->firstIndex($queries, static fn (string $q): bool => str_starts_with($q, 'update '.$posts));
        $recollect = $this->firstIndex($queries, static fn (string $q): bool => str_contains($q, 'from '.$relationships)
            && str_contains($q, '`object_id` = ?')
            && str_ends_with(rtrim($q), 'lock in share mode'));

        $this->assertNotNull($rowUpdate);
        $this->assertNotNull($recollect, 'the links are read again with a locking read');
        $this->assertGreaterThan($rowUpdate, $recollect, 'after the row update');
        $this->assertSame($newsCount + 1, $this->storedCount($news));
        $this->assertSame($tagCount + 1, $this->storedCount($tag), 'the late link is counted');
        foreach ([$news, $tag] as $ttId) {
            $this->assertSame(TermCounter::count($draft, $ttId), $this->storedCount($ttId), "count of {$ttId}");
        }
    }

    /**
     * The locking reads of a post's links must use the object_id index
     * (object_id = ? or object_id IN (...)), not an OR with a subquery,
     * which MySQL runs as a full index scan that share-locks every link.
     *
     * @group TC-021
     */
    #[Group('TC-021')]
    public function test_locking_link_reads_use_the_object_id_index(): void
    {
        $attachment = (int) $this->rowNamed('pb-pixel')['ID'];
        $draft = Post::compose()->title('PB Sargable')->terms('category', ['PB News'])->save();
        $this->db()->table('posts')->where('ID', $attachment)->update(['post_parent' => $draft->ID]);

        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
        Post::compose($draft)->status('publish')->save();
        $queries = array_map(
            static fn (array $entry): string => strtolower((string) $entry['query']),
            $this->db()->getQueryLog()
        );
        $this->db()->disableQueryLog();

        $relationships = '`'.$this->db()->getTablePrefix().'term_relationships`';
        $linkReads = array_values(array_filter($queries, static fn (string $q): bool => str_contains($q, 'from '.$relationships)
            && preg_match('/where (`[a-z0-9_]+`\.)?`object_id`/', $q) === 1
            && str_ends_with(rtrim($q), 'lock in share mode')));

        $this->assertCount(2, $linkReads, 'one read for the post, one for its attachment');
        foreach ($linkReads as $query) {
            $this->assertStringNotContainsString(' or ', $query);
            $this->assertStringNotContainsString('(select', $query);
            $this->assertMatchesRegularExpression('/where `object_id` (= \?|in \()/', $query);
        }
    }

    /**
     * @param  list<string>  $queries
     * @param  callable(string): bool  $match
     */
    private function firstIndex(array $queries, callable $match): ?int
    {
        foreach ($queries as $index => $query) {
            if ($match($query)) {
                return $index;
            }
        }

        return null;
    }

    /**
     * @group TC-022
     */
    #[Group('TC-022')]
    public function test_duplicate_titles_get_unique_slugs(): void
    {
        $this->assertNotSame([], $this->rowNamed('pb-post-sticky'));

        $sticky = Post::compose()->title('PB Sticky Post')->status('publish')->save();
        $first = Post::compose()->title('Hello')->status('publish')->save();
        $second = Post::compose()->title('Hello')->status('publish')->save();

        $this->assertSame('pb-sticky-post', $this->row($sticky->ID)['post_name']);
        $this->assertSame('hello', $this->row($first->ID)['post_name']);
        $this->assertSame('hello-2', $this->row($second->ID)['post_name']);
    }
}
