<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\CustomLink;
use Stallyons\PressBridge\Model\Menu;
use Stallyons\PressBridge\Model\MenuItem;
use Stallyons\PressBridge\Model\MenuNode;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;

/**
 * Menus read from every fixture, checked against what WordPress itself
 * listed for the menu "Main" (manifest menus.Main).
 */
class MenuTest extends IntegrationTestCase
{
    private bool $connected = false;

    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        return AllFixturesTest::labels();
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

    /**
     * @group TC-087
     *
     * @dataProvider labels
     */
    #[Group('TC-087')]
    #[DataProvider('labels')]
    public function test_slug_and_location_find_the_same_menu(string $label): void
    {
        $main = $this->connectTo($label);
        $locations = $this->fixture($label)->manifest()['menu_locations'];
        $this->assertIsArray($locations);
        $this->assertSame($main['term_id'], $locations['header']);

        $bySlug = Menu::slug('main')->first();
        $byLocation = Menu::location('header')->first();

        $this->assertInstanceOf(Menu::class, $bySlug);
        $this->assertInstanceOf(Menu::class, $byLocation);
        $this->assertSame($main['term_id'], (int) $bySlug->term_id);
        $this->assertSame((int) $bySlug->getKey(), (int) $byLocation->getKey());
        $this->assertNull(Menu::location('no-such-location')->first());

        // items: every status, in menu_order, as the tables hold them.
        $this->assertSame(
            array_map(static fn (array $item): int => $item['id'], $main['all_items']),
            $bySlug->items->map(static fn (MenuItem $item): int => (int) $item->getKey())->all()
        );
    }

    /**
     * @group TC-088
     *
     * @dataProvider labels
     */
    #[Group('TC-088')]
    #[DataProvider('labels')]
    public function test_tree_matches_the_manifest(string $label): void
    {
        $main = $this->connectTo($label);
        $fixture = $this->fixture($label);
        $tree = $this->shape($this->mainMenu()->tree());

        // The visibility rule, applied to every row of the menu.
        $this->assertSame($this->nest($this->visibleByRule($fixture, $main['all_items'])), $tree);

        $listed = $this->nest($main['items']);
        $version = $fixture->manifest()['wordpress'];
        $this->assertIsString($version);

        if (version_compare($version, '4.9', '>=')) {
            $this->assertSame($listed, $tree);

            return;
        }

        // WordPress 4.4 still lists an item whose target page is in the
        // trash; 4.9 and later hide it, as tree() does on every version. So
        // here the listed items are the tree plus those trashed-target items.
        $extra = array_values(array_diff(
            array_map(static fn (array $item): int => $item['id'], $main['items']),
            $this->ids($tree)
        ));
        $this->assertNotSame([], $extra);

        foreach ($extra as $id) {
            $row = $this->allItem($main, $id);
            $this->assertSame('post_type', $row['type']);
            $this->assertSame('trash', $this->postStatus($fixture, $row['object_id']));
        }
    }

    /**
     * @group TC-089
     *
     * @dataProvider labels
     */
    #[Group('TC-089')]
    #[DataProvider('labels')]
    public function test_instance_resolves_each_item_type(string $label): void
    {
        $main = $this->connectTo($label);
        $items = $this->itemsById($this->mainMenu());
        $seen = [];

        foreach ($main['items'] as $row) {
            $instance = $items[$row['id']]->instance();
            $seen[$row['object']] = true;

            if ($row['type'] === 'custom') {
                $this->assertInstanceOf(CustomLink::class, $instance);
                $this->assertSame($row['url'], $instance->url);
                $this->assertSame($row['id'], (int) $instance->getKey());
            } elseif ($row['type'] === 'taxonomy') {
                $this->assertInstanceOf(Taxonomy::class, $instance);
                $this->assertSame($row['object'], $instance->taxonomy);
                $this->assertSame($row['object_id'], (int) $instance->term_id);
                // The term name is the label only when the item has no title of its own.
                if ($this->allItem($main, $row['id'])['title'] === '') {
                    $this->assertSame($row['title'], $instance->name);
                }
            } else {
                $this->assertInstanceOf(Post::class, $instance);
                $this->assertSame($row['object_id'], (int) $instance->getKey());
                $this->assertSame($row['object'], $instance->post_type);
                $this->assertSame($row['object'] === 'page' ? Page::class : Post::class, get_class($instance));
            }
        }

        $expected = ['page', 'post', 'category', 'genre', 'custom'];

        if (str_starts_with($label, 'woo-')) {
            // Corcel issue #621: product categories in menus.
            $expected[] = 'product_cat';
        }

        foreach ($expected as $object) {
            $this->assertArrayHasKey($object, $seen, "$label lists a $object item");
        }
    }

    /**
     * @group TC-090
     *
     * @dataProvider labels
     */
    #[Group('TC-090')]
    #[DataProvider('labels')]
    public function test_parent_is_a_menu_item(string $label): void
    {
        $main = $this->connectTo($label);
        $ids = array_map(static fn (array $item): int => $item['id'], $main['all_items']);
        $children = 0;

        // Fresh items, with the relation eager-loaded and lazily.
        $eager = MenuItem::with('parent')->whereIn('ID', $ids)->get()->keyBy('ID');
        $this->assertCount(count($ids), $eager);

        foreach ($main['all_items'] as $row) {
            $lazy = MenuItem::find($row['id']);
            $this->assertInstanceOf(MenuItem::class, $lazy);

            foreach ([$eager[$row['id']], $lazy] as $item) {
                $this->assertInstanceOf(MenuItem::class, $item);

                if ($row['parent'] === 0) {
                    $this->assertNull($item->parent);

                    continue;
                }

                $this->assertInstanceOf(MenuItem::class, $item->parent);
                $this->assertSame($row['parent'], (int) $item->parent->getKey());
                $this->assertSame(1, $item->parent()->count());
            }

            $children += $row['parent'] === 0 ? 0 : 1;
        }

        $this->assertGreaterThanOrEqual(2, $children);

        // After tree(), the parents come from the loaded items.
        foreach ($this->itemsById($this->mainMenu(), true) as $id => $item) {
            $row = $this->allItem($main, $id);
            $this->assertSame($row['parent'] === 0 ? null : $row['parent'], $item->parent?->getKey() === null ? null : (int) $item->parent->getKey());
        }
    }

    /**
     * @group TC-091
     *
     * @dataProvider labels
     */
    #[Group('TC-091')]
    #[DataProvider('labels')]
    public function test_tree_query_budget(string $label): void
    {
        $main = $this->connectTo($label);
        $menu = $this->mainMenu();
        $shown = $this->ids($this->shape($menu->tree()));
        $templates = array_values(array_filter($main['all_items'], static fn (array $row): bool => in_array($row['id'], $shown, true)));
        $added = $this->addItems((int) $menu->getKey(), $templates, 50);

        // Items not loaded yet: items, meta, linked posts, linked terms.
        $cold = Menu::without('items')->whereKey($menu->getKey())->first();
        $this->assertInstanceOf(Menu::class, $cold);
        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
        $tree = $cold->tree();
        $queries = count($this->db()->getQueryLog());
        $this->db()->disableQueryLog();

        $this->assertLessThanOrEqual(4, $queries);
        $this->assertCount(count($shown) + 50, $this->ids($this->shape($tree)));

        // Items and meta loaded with the menu: linked posts and terms only.
        $warm = Menu::whereKey($menu->getKey())->first();
        $this->assertInstanceOf(Menu::class, $warm);
        $this->assertCount(count($main['all_items']) + 50, $warm->items);
        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
        $tree = $warm->tree();
        $queries = count($this->db()->getQueryLog());

        $this->assertLessThanOrEqual(2, $queries);

        // Nothing more for instance(), label() and parent on any node.
        $this->db()->flushQueryLog();

        foreach ($this->flatten($tree) as $node) {
            $node->item->instance();
            $node->item->label();
            $this->assertSame($node->item->menu_item_parent_id, $node->item->parent?->getKey() === null ? null : (int) $node->item->parent->getKey());
            $node->toArray();
        }

        $this->assertSame([], $this->db()->getQueryLog());
        $this->db()->disableQueryLog();

        $this->db()->rollBack();
        $this->assertSame(0, $this->db()->table('posts')->whereIn('ID', $added)->count());
    }

    /**
     * @group TC-092
     *
     * @dataProvider labels
     */
    #[Group('TC-092')]
    #[DataProvider('labels')]
    public function test_label_matches_what_wordpress_lists(string $label): void
    {
        $main = $this->connectTo($label);
        $items = $this->itemsById($this->mainMenu());

        foreach ($main['items'] as $row) {
            $this->assertSame($row['title'], $items[$row['id']]->label(), "item {$row['id']}");
        }

        // Corcel issue #493: the custom label wins over the page title.
        $this->assertContains('PB Custom Label', array_map(static fn (array $row): string => $row['title'], $main['items']));
    }

    /**
     * Connects to the fixture in a transaction and returns its manifest
     * menus.Main.
     *
     * @return array{term_id: int, items: list<array{id: int, object: string, object_id: int, order: int, parent: int, status: string, title: string, type: string, url: string}>, all_items: list<array{id: int, object: string, object_id: int, order: int, parent: int, status: string, title: string, type: string}>}
     */
    private function connectTo(string $label): array
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
        $this->db()->beginTransaction();

        $menus = $fixture->manifest()['menus'];
        $this->assertIsArray($menus);
        $this->assertIsArray($menus['Main']);

        /** @var array{term_id: int, items: list<array{id: int, object: string, object_id: int, order: int, parent: int, status: string, title: string, type: string, url: string}>, all_items: list<array{id: int, object: string, object_id: int, order: int, parent: int, status: string, title: string, type: string}>} $main */
        $main = $menus['Main'];

        return $main;
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    private function mainMenu(): Menu
    {
        $menu = Menu::slug('main')->first();
        $this->assertInstanceOf(Menu::class, $menu);

        return $menu;
    }

    /**
     * The menu's items by ID, after tree() has run (so instances are
     * resolved as a visitor's request would see them).
     *
     * @return array<int, MenuItem>
     */
    private function itemsById(Menu $menu, bool $treeOnly = false): array
    {
        $items = [];

        if ($treeOnly) {
            foreach ($this->flatten($menu->tree()) as $node) {
                $items[(int) $node->item->getKey()] = $node->item;
            }

            return $items;
        }

        $menu->tree();

        foreach ($menu->items as $item) {
            $items[(int) $item->getKey()] = $item;
        }

        return $items;
    }

    /**
     * @param  array{all_items: list<array{id: int, object: string, object_id: int, order: int, parent: int, status: string, title: string, type: string}>}  $main
     * @return array{id: int, object: string, object_id: int, order: int, parent: int, status: string, title: string, type: string}
     */
    private function allItem(array $main, int $id): array
    {
        foreach ($main['all_items'] as $row) {
            if ($row['id'] === $id) {
                return $row;
            }
        }

        self::fail("item $id is not in all_items");
    }

    /**
     * The rows visitors see under the documented rule: the item is
     * published and is a custom link, links to a post that exists and is
     * not in the trash, or links to a term of its taxonomy that exists.
     *
     * @param  list<array{id: int, object: string, object_id: int, order: int, parent: int, status: string, title: string, type: string}>  $rows
     * @return list<array{id: int, parent: int}>
     */
    private function visibleByRule(Fixture $fixture, array $rows): array
    {
        $visible = [];

        foreach ($rows as $row) {
            if ($row['status'] !== 'publish') {
                continue;
            }

            $shown = match ($row['type']) {
                'custom' => true,
                'post_type' => ! in_array($this->postStatus($fixture, $row['object_id']), [null, 'trash'], true),
                'taxonomy' => $this->termExists($fixture, $row['object_id'], $row['object']),
                default => true,
            };

            if ($shown) {
                $visible[] = $row;
            }
        }

        return $visible;
    }

    private function postStatus(Fixture $fixture, int $id): ?string
    {
        $stmt = $fixture->pdo()->prepare('SELECT post_status FROM `'.$fixture->prefix().'posts` WHERE ID = ?');
        $stmt->execute([$id]);
        $status = $stmt->fetchColumn();

        return $status === false ? null : (string) $status;
    }

    private function termExists(Fixture $fixture, int $termId, string $taxonomy): bool
    {
        $stmt = $fixture->pdo()->prepare(
            'SELECT COUNT(*) FROM `'.$fixture->prefix().'term_taxonomy` tt JOIN `'.$fixture->prefix().'terms` t ON t.term_id = tt.term_id WHERE tt.term_id = ? AND tt.taxonomy = ?'
        );
        $stmt->execute([$termId, $taxonomy]);

        return (int) $stmt->fetchColumn() > 0;
    }

    /**
     * Nests rows by their parent. Siblings keep the rows' order: WordPress
     * renumbers order 1..n, so only the sequence counts. A row whose parent
     * is not among the rows goes to the top level after the real top-level
     * rows, as tree() promotes orphans.
     *
     * @param  list<array{id: int, parent: int}>  $rows
     * @return array<int, mixed>
     */
    private function nest(array $rows): array
    {
        $ids = array_map(static fn (array $row): int => $row['id'], $rows);
        $children = [];
        $top = [];
        $orphans = [];

        foreach ($rows as $row) {
            if ($row['parent'] !== 0 && in_array($row['parent'], $ids, true)) {
                $children[$row['parent']][] = $row['id'];
            } elseif ($row['parent'] === 0) {
                $top[] = $row['id'];
            } else {
                $orphans[] = $row['id'];
            }
        }

        $build = static function (array $level) use (&$build, $children): array {
            $shape = [];

            foreach ($level as $id) {
                $shape[$id] = $build($children[$id] ?? []);
            }

            return $shape;
        };

        return $build(array_merge($top, $orphans));
    }

    /**
     * @param  Collection<int, MenuNode>  $nodes
     * @return array<int, mixed>
     */
    private function shape(Collection $nodes): array
    {
        $shape = [];

        foreach ($nodes as $node) {
            $shape[(int) $node->item->getKey()] = $this->shape($node->children);
        }

        return $shape;
    }

    /**
     * Every ID in a nested shape.
     *
     * @param  array<int, mixed>  $shape
     * @return list<int>
     */
    private function ids(array $shape): array
    {
        $ids = [];

        foreach ($shape as $id => $children) {
            $ids[] = $id;
            /** @var array<int, mixed> $children */
            array_push($ids, ...$this->ids($children));
        }

        return $ids;
    }

    /**
     * @param  Collection<int, MenuNode>  $nodes
     * @return list<MenuNode>
     */
    private function flatten(Collection $nodes): array
    {
        $flat = [];

        foreach ($nodes as $node) {
            $flat[] = $node;
            array_push($flat, ...$this->flatten($node->children));
        }

        return $flat;
    }

    /**
     * Adds published top-level items to the menu, copying the targets of
     * the given (shown) rows in turn: posts, pages, terms, custom links.
     *
     * @param  list<array{id: int, object: string, object_id: int, order: int, parent: int, status: string, title: string, type: string}>  $templates
     * @return list<int> the new item IDs
     */
    private function addItems(int $menuTaxonomyId, array $templates, int $count): array
    {
        $added = [];

        for ($i = 0; $i < $count; $i++) {
            $template = $templates[$i % count($templates)];
            $id = (int) $this->db()->table('posts')->insertGetId([
                'post_author' => 1,
                'post_date' => '2026-01-01 00:00:00',
                'post_date_gmt' => '2026-01-01 00:00:00',
                'post_content' => '',
                'post_title' => $template['type'] === 'custom' ? 'PB Budget Link '.$i : '',
                'post_excerpt' => '',
                'post_status' => 'publish',
                'post_name' => 'pb-budget-'.$i,
                'to_ping' => '',
                'pinged' => '',
                'post_modified' => '2026-01-01 00:00:00',
                'post_modified_gmt' => '2026-01-01 00:00:00',
                'post_content_filtered' => '',
                'guid' => '',
                'menu_order' => 100 + $i,
                'post_type' => 'nav_menu_item',
            ], 'ID');

            $this->db()->table('term_relationships')->insert(['object_id' => $id, 'term_taxonomy_id' => $menuTaxonomyId]);
            $objectId = $template['type'] === 'custom' ? $id : $template['object_id'];
            $meta = [
                '_menu_item_type' => $template['type'],
                '_menu_item_object' => $template['object'],
                '_menu_item_object_id' => (string) $objectId,
                '_menu_item_menu_item_parent' => '0',
                '_menu_item_url' => $template['type'] === 'custom' ? 'https://example.com/pb-budget-'.$i : '',
            ];

            foreach ($meta as $key => $value) {
                $this->db()->table('postmeta')->insert(['post_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
            }

            $added[] = $id;
        }

        return $added;
    }
}
