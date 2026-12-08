<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;

/**
 * Parent values as WordPress stored them. The seed creates a category pair
 * with wp_insert_term and records both term ids in the option
 * pb_tree_evidence; the child's stored parent must be the parent's term_id,
 * not its term_taxonomy_id, and the tree API must follow it.
 */
class TaxonomyHierarchyTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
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
     * @group TC-046
     *
     * @dataProvider labels
     */
    #[Group('TC-046')]
    #[DataProvider('labels')]
    public function test_the_tree_follows_the_parent_values_wordpress_stored(string $label): void
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));

        $evidence = $this->db()->table('options')->where('option_name', 'pb_tree_evidence')->value('option_value');
        $this->assertIsString($evidence, "{$label}: the seed recorded the tree");
        $ids = unserialize($evidence, ['allowed_classes' => false]);
        $this->assertIsArray($ids);

        $this->assertTreeEdge($label, 'pb-tree-parent', 'pb-tree-child', (int) $ids['parent'], (int) $ids['child'], true);
        $this->assertTreeEdge($label, 'pb-news', 'pb-local-news');
    }

    private function assertTreeEdge(string $label, string $parentSlug, string $childSlug, ?int $parentId = null, ?int $childId = null, bool $idsMustDiffer = false): void
    {
        $parentRow = $this->db()->table('terms')
            ->join('term_taxonomy', 'term_taxonomy.term_id', '=', 'terms.term_id')
            ->where('terms.slug', $parentSlug)
            ->first(['terms.term_id', 'term_taxonomy.term_taxonomy_id']);
        $childRow = $this->db()->table('terms')
            ->join('term_taxonomy', 'term_taxonomy.term_id', '=', 'terms.term_id')
            ->where('terms.slug', $childSlug)
            ->first(['terms.term_id', 'term_taxonomy.term_taxonomy_id', 'term_taxonomy.parent']);
        $this->assertNotNull($parentRow, "{$label}: {$parentSlug} exists");
        $this->assertNotNull($childRow, "{$label}: {$childSlug} exists");

        if ($parentId !== null) {
            $this->assertSame($parentId, (int) $parentRow->term_id, "{$label}: recorded parent id");
            $this->assertSame($childId, (int) $childRow->term_id, "{$label}: recorded child id");
        }

        $this->assertSame((int) $parentRow->term_id, (int) $childRow->parent, "{$label}: stored parent is the parent's term_id");

        if ($idsMustDiffer) {
            $this->assertNotSame((int) $parentRow->term_id, (int) $parentRow->term_taxonomy_id, "{$label}: the seed left a gap between term_id and term_taxonomy_id (parent)");
            $this->assertNotSame((int) $childRow->term_id, (int) $childRow->term_taxonomy_id, "{$label}: the seed left a gap between term_id and term_taxonomy_id (child)");
        }

        if ((int) $parentRow->term_id !== (int) $parentRow->term_taxonomy_id) {
            $this->assertNotSame((int) $parentRow->term_taxonomy_id, (int) $childRow->parent, "{$label}: not the term_taxonomy_id");
        }

        $parent = Taxonomy::query()->slug($parentSlug)->first();
        $child = Taxonomy::query()->slug($childSlug)->first();
        $this->assertInstanceOf(Taxonomy::class, $parent);
        $this->assertInstanceOf(Taxonomy::class, $child);

        $this->assertSame($parentSlug, $child->parent()->first()?->slug, "{$label}: parent() of {$childSlug}");
        $this->assertContains($childSlug, $parent->children->map(fn (Taxonomy $t) => $t->slug)->all(), "{$label}: children of {$parentSlug}");
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }
}
