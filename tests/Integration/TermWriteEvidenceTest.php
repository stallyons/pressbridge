<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;

/**
 * Term names and slugs as WordPress stored them. The seed creates
 * categories with wp_insert_term and no slug, and records their term_ids by
 * the name as typed in the option pb_term_evidence. Terms that attachTerms
 * creates must be stored the same way, and the typed names must find them.
 */
class TermWriteEvidenceTest extends IntegrationTestCase
{
    /**
     * The name passed to wp_insert_term => the name and slug WordPress
     * stored, the same in every fixture (4.4 to 7.1).
     *
     * @var array<string, array{name: string, slug: string}>
     */
    private const EVIDENCE = [
        'PB Arts & Crafts <b>bold</b>' => ['name' => 'PB Arts &amp; Crafts bold', 'slug' => 'pb-arts-crafts-bold'],
        'PB Email @ Work' => ['name' => 'PB Email @ Work', 'slug' => 'pb-email-work'],
        'PB خبر' => ['name' => 'PB خبر', 'slug' => 'pb-%d8%ae%d8%a8%d8%b1'],
        'PB Café Crème' => ['name' => 'PB Café Crème', 'slug' => 'pb-cafe-creme'],
        'PB "Quoted" Name' => ['name' => 'PB "Quoted" Name', 'slug' => 'pb-quoted-name'],
    ];

    private bool $connected = false;

    protected function tearDown(): void
    {
        if ($this->connected && $this->db()->transactionLevel() > 0) {
            $this->db()->rollBack();
        }

        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        $dirs = glob(dirname(__DIR__).'/fixtures/wp/*', GLOB_ONLYDIR);
        $cases = [];

        foreach ($dirs === false ? [] : $dirs as $dir) {
            $cases[basename($dir)] = [basename($dir)];
        }

        ksort($cases);

        return $cases;
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_seeded_names_are_stored_as_observed(string $label): void
    {
        $this->connect($label);

        foreach ($this->stored() as $input => $term) {
            $this->assertSame(self::EVIDENCE[$input], ['name' => $term['name'], 'slug' => $term['slug']], "{$label}: {$input}");

            $found = Taxonomy::query()->category()->slug($term['slug'])->first();
            $this->assertInstanceOf(Taxonomy::class, $found, "{$label}: {$input} is found by its slug {$term['slug']}");
            $this->assertSame($term['term_id'], (int) $found->getAttribute('term_id'), "{$label}: {$input}");
        }
    }

    public function test_created_terms_are_stored_as_wordpress_stores_them(): void
    {
        $this->connect('7.1');
        $this->db()->beginTransaction();
        $post = $this->freshPost();

        foreach ($this->stored() as $input => $term) {
            // The suffix keeps the typed name from matching the seeded term.
            $post->attachTerms('category', [$input.' X'], create: true);

            $created = $this->linked($post)[0] ?? null;
            $this->assertNotNull($created, "{$input}: a term was linked");
            $this->assertGreaterThan($term['term_id'], $created['term_id'], "{$input}: a new term, not the seeded one");
            $this->assertSame($term['name'].' X', $created['name'], "{$input}: stored name");
            $this->assertSame($term['slug'].'-x', $created['slug'], "{$input}: slug");
        }
    }

    public function test_typed_names_find_the_terms_wordpress_stored(): void
    {
        $this->connect('7.1');
        $this->db()->beginTransaction();
        $terms = $this->db()->table('terms')->count();

        foreach ($this->stored() as $input => $term) {
            $post = $this->freshPost();

            $post->attachTerms('category', [$input], create: true);

            $this->assertSame([$term['term_id']], array_column($this->linked($post), 'term_id'), $input);
        }

        $this->assertSame($terms, $this->db()->table('terms')->count(), 'no term was created');
    }

    private function connect(string $label): void
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    /**
     * The seeded categories as WordPress stored them, by the name as typed.
     *
     * @return array<string, array{term_id: int, name: string, slug: string}>
     */
    private function stored(): array
    {
        $value = $this->db()->table('options')->where('option_name', 'pb_term_evidence')->value('option_value');
        $this->assertIsString($value, 'the seed recorded the term ids');
        $ids = unserialize($value, ['allowed_classes' => false]);
        $this->assertIsArray($ids);
        $this->assertSame(array_keys(self::EVIDENCE), array_keys($ids));

        $stored = [];

        foreach ($ids as $input => $termId) {
            $row = $this->db()->table('terms')
                ->join('term_taxonomy', 'term_taxonomy.term_id', '=', 'terms.term_id')
                ->where('terms.term_id', $termId)
                ->where('term_taxonomy.taxonomy', 'category')
                ->first(['terms.name', 'terms.slug']);
            $this->assertNotNull($row, "{$input}: term {$termId} is a category");
            $row = (array) $row;
            $stored[(string) $input] = [
                'term_id' => (int) $termId,
                'name' => (string) $row['name'],
                'slug' => (string) $row['slug'],
            ];
        }

        return $stored;
    }

    /**
     * The post's categories, newest term first.
     *
     * @return list<array{term_id: int, name: string, slug: string}>
     */
    private function linked(Post $post): array
    {
        $rows = $this->db()->table('terms')
            ->join('term_taxonomy', 'term_taxonomy.term_id', '=', 'terms.term_id')
            ->join('term_relationships', 'term_relationships.term_taxonomy_id', '=', 'term_taxonomy.term_taxonomy_id')
            ->where('term_relationships.object_id', $post->ID)
            ->where('term_taxonomy.taxonomy', 'category')
            ->orderByDesc('terms.term_id')
            ->get(['terms.term_id', 'terms.name', 'terms.slug']);
        $linked = [];

        foreach ($rows as $row) {
            $row = (array) $row;
            $linked[] = ['term_id' => (int) $row['term_id'], 'name' => (string) $row['name'], 'slug' => (string) $row['slug']];
        }

        return $linked;
    }

    /**
     * A published post with no terms, inside the open transaction.
     */
    private function freshPost(): Post
    {
        $id = (int) $this->db()->table('posts')->insertGetId([
            'post_author' => 1,
            'post_date' => '2026-01-01 10:00:00',
            'post_date_gmt' => '2026-01-01 10:00:00',
            'post_content' => '',
            'post_title' => 'PB Evidence Post',
            'post_excerpt' => '',
            'post_status' => 'publish',
            'post_name' => 'pb-evidence-post',
            'to_ping' => '',
            'pinged' => '',
            'post_modified' => '2026-01-01 10:00:00',
            'post_modified_gmt' => '2026-01-01 10:00:00',
            'post_content_filtered' => '',
            'post_type' => 'post',
        ], 'ID');

        $post = Post::query()->find($id);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }
}
