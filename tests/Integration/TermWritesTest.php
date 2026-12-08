<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Support\TermCounter;

/**
 * Term writes against the 7.1 fixture. Each test runs in a transaction that
 * is rolled back, so the fixture keeps its state.
 */
class TermWritesTest extends IntegrationTestCase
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

    private function featured(): Post
    {
        $id = (int) $this->db()->table('posts')->where('post_name', 'pb-post-featured')->value('ID');
        $post = Post::query()->find($id);
        $this->assertInstanceOf(Post::class, $post);
        $this->assertSame('publish', $post->post_status);

        return $post;
    }

    private function termTaxonomyId(string $taxonomy, string $slug): int
    {
        return (int) $this->db()->table('term_taxonomy')
            ->join('terms', 'terms.term_id', '=', 'term_taxonomy.term_id')
            ->where('term_taxonomy.taxonomy', $taxonomy)
            ->where('terms.slug', $slug)
            ->value('term_taxonomy.term_taxonomy_id');
    }

    /**
     * The stored count, read with a raw query.
     */
    private function storedCount(int $termTaxonomyId): int
    {
        $table = $this->db()->getTablePrefix().'term_taxonomy';
        $stmt = $this->db()->getPdo()->prepare("SELECT `count` FROM `{$table}` WHERE term_taxonomy_id = ?");
        $stmt->execute([$termTaxonomyId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * @return list<int>
     */
    private function links(int $objectId, string $taxonomy): array
    {
        $ids = array_map('intval', $this->db()->table('term_relationships')
            ->join('term_taxonomy', 'term_taxonomy.term_taxonomy_id', '=', 'term_relationships.term_taxonomy_id')
            ->where('term_relationships.object_id', $objectId)
            ->where('term_taxonomy.taxonomy', $taxonomy)
            ->pluck('term_relationships.term_taxonomy_id')
            ->all());
        sort($ids);

        return $ids;
    }

    /**
     * @group TC-044
     */
    #[Group('TC-044')]
    public function test_attach_creates_term_and_counts(): void
    {
        $post = $this->featured();
        $news = $this->termTaxonomyId('category', 'pb-news');
        $newsCount = $this->storedCount($news);

        $post->attachTerms('category', ['PB Brand New', 'pb-news'], create: true);

        $created = $this->termTaxonomyId('category', 'pb-brand-new');
        $this->assertGreaterThan(0, $created, 'the new term exists in category');
        $this->assertSame('PB Brand New', (string) $this->db()->table('terms')->where('slug', 'pb-brand-new')->value('name'));
        $this->assertSame(1, $this->db()->table('term_relationships')
            ->where('object_id', $post->ID)
            ->where('term_taxonomy_id', $created)
            ->count());
        $this->assertSame(1, $this->storedCount($created));
        $this->assertSame($newsCount, $this->storedCount($news), 'an existing link changes nothing');

        foreach ([$created, $news] as $id) {
            $this->assertSame(TermCounter::count($post, $id), $this->storedCount($id), "count of {$id}");
        }

        $this->assertTrue($post->hasTerm('category', 'pb-brand-new'));
    }

    /**
     * @group TC-045
     */
    #[Group('TC-045')]
    public function test_sync_moves_tags_and_counts(): void
    {
        $post = $this->featured();
        $one = $this->termTaxonomyId('post_tag', 'pb-tag-one');
        $two = $this->termTaxonomyId('post_tag', 'pb-tag-two');
        $three = $this->termTaxonomyId('post_tag', 'pb-tag-three');
        $this->assertSame([$one, $two], $this->links((int) $post->ID, 'post_tag'));
        $categories = $this->links((int) $post->ID, 'category');
        $before = [$one => $this->storedCount($one), $two => $this->storedCount($two), $three => $this->storedCount($three)];

        $post->syncTerms('post_tag', ['pb-tag-two', 'pb-tag-three']);

        $expected = [$two, $three];
        sort($expected);
        $this->assertSame($expected, $this->links((int) $post->ID, 'post_tag'));
        $this->assertSame($categories, $this->links((int) $post->ID, 'category'));
        $this->assertSame($before[$one] - 1, $this->storedCount($one));
        $this->assertSame($before[$two], $this->storedCount($two));
        $this->assertSame($before[$three] + 1, $this->storedCount($three));

        foreach ([$one, $two, $three] as $id) {
            $this->assertSame(TermCounter::count($post, $id), $this->storedCount($id), "count of {$id}");
        }
    }

    /**
     * Two writers on one term must not lose a count update: the changed
     * term_taxonomy rows are locked before the links are written, and the
     * counts are read with locking reads, so they see committed rows.
     */
    public function test_writes_lock_the_term_rows_and_count_with_locking_reads(): void
    {
        $post = $this->featured();
        $three = $this->termTaxonomyId('post_tag', 'pb-tag-three');
        $this->db()->enableQueryLog();

        $post->attachTerms('post_tag', 'pb-tag-three');

        $selects = array_values(array_filter(
            array_map(static fn (array $entry): string => strtolower((string) $entry['query']), $this->db()->getQueryLog()),
            static fn (string $sql): bool => str_starts_with(ltrim($sql), 'select')
        ));
        $locks = array_values(array_filter(
            $selects,
            static fn (string $sql): bool => str_contains($sql, 'term_taxonomy`') && str_ends_with(rtrim($sql), 'for update')
        ));
        $this->assertCount(1, $locks, 'one locking select of the term rows: '.implode(' | ', $selects));
        $this->assertStringContainsString('order by `term_taxonomy_id` asc', $locks[0]);

        // The recount reads (stored counts and link counts).
        $counts = array_values(array_filter(
            $selects,
            static fn (string $sql): bool => str_contains($sql, 'count(*)') || str_contains($sql, '`count` from')
        ));
        $this->assertCount(2, $counts, 'the stored count and the link count are read');

        foreach ($counts as $sql) {
            $this->assertMatchesRegularExpression('/(lock in share mode|for share|for update)\s*$/', $sql, 'the count read is a locking read');
        }

        $this->assertSame(TermCounter::count($post, $three), $this->storedCount($three));
    }
}
