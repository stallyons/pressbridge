<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\CustomLink;
use Stallyons\PressBridge\Model\Menu;
use Stallyons\PressBridge\Model\MenuItem;
use Stallyons\PressBridge\Model\MenuNode;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Tests\Support\WakeupProbe;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class MenuTest extends TestCase
{
    /** The term_taxonomy_id of each menu (their term_ids are 10 lower). */
    private const MAIN = 40;

    private const FOOTER = 41;

    private const LOOP = 43;

    private const BIG = 44;

    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        $this->seed();
    }

    protected function tearDown(): void
    {
        Model::preventLazyLoading(false);
        Model::handleLazyLoadingViolationUsing(null);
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

    private function seed(): void
    {
        $db = $this->db();
        $db->table('posts')->insert([
            ['ID' => 1, 'post_title' => 'About us', 'post_type' => 'page', 'post_status' => 'publish'],
            ['ID' => 2, 'post_title' => 'Hello world', 'post_type' => 'post', 'post_status' => 'publish'],
            ['ID' => 4, 'post_title' => 'Draft post', 'post_type' => 'post', 'post_status' => 'draft'],
            ['ID' => 5, 'post_title' => 'Trashed page', 'post_type' => 'page', 'post_status' => 'trash'],
            ['ID' => 6, 'post_title' => 'Private page', 'post_type' => 'page', 'post_status' => 'private'],
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'Fiction', 'slug' => 'fiction', 'term_group' => 0],
            ['term_id' => 12, 'name' => 'Main category', 'slug' => 'main', 'term_group' => 0],
            ['term_id' => 30, 'name' => 'Main', 'slug' => 'main', 'term_group' => 0],
            ['term_id' => 31, 'name' => 'Footer', 'slug' => 'footer', 'term_group' => 0],
            ['term_id' => 33, 'name' => 'Loop', 'slug' => 'loop', 'term_group' => 0],
            ['term_id' => 34, 'name' => 'Big', 'slug' => 'big', 'term_group' => 0],
        ]);
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 21, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 22, 'term_id' => 2, 'taxonomy' => 'genre', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 23, 'term_id' => 12, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => self::MAIN, 'term_id' => 30, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => self::FOOTER, 'term_id' => 31, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => self::LOOP, 'term_id' => 33, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => self::BIG, 'term_id' => 34, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => 0],
        ]);
        $db->table('options')->insert([
            ['option_name' => 'stylesheet', 'option_value' => 'pbtheme', 'autoload' => 'yes'],
            ['option_name' => 'theme_mods_pbtheme', 'option_value' => serialize(['nav_menu_locations' => ['header' => 30, 'footer' => 31]]), 'autoload' => 'yes'],
        ]);

        // "Main": the flat menu_order does not follow the tree (204 has order 7 under 203's 3).
        $this->item(201, self::MAIN, ['type' => 'post_type', 'object' => 'page', 'object_id' => 1, 'order' => 1]);
        $this->item(202, self::MAIN, ['type' => 'post_type', 'object' => 'post', 'object_id' => 2, 'order' => 2]);
        $this->item(203, self::MAIN, ['title' => 'Docs', 'type' => 'custom', 'url' => 'https://example.com/docs', 'parent' => 202, 'order' => 3, 'target' => '_blank', 'classes' => serialize(['nav-docs', ''])]);
        $this->item(204, self::MAIN, ['title' => 'Deep', 'type' => 'custom', 'url' => 'https://example.com/deep', 'parent' => 203, 'order' => 7]);
        $this->item(205, self::MAIN, ['type' => 'taxonomy', 'object' => 'category', 'object_id' => 1, 'order' => 4]);
        $this->item(206, self::MAIN, ['type' => 'taxonomy', 'object' => 'genre', 'object_id' => 2, 'parent' => 201, 'order' => 5]);
        $this->item(207, self::MAIN, ['title' => 'Draft item', 'type' => 'custom', 'url' => 'https://example.com/draft', 'order' => 6, 'status' => 'draft']);
        $this->item(208, self::MAIN, ['title' => 'Orphan', 'type' => 'custom', 'url' => 'https://example.com/orphan', 'parent' => 207, 'order' => 8]);
        $this->item(209, self::MAIN, ['type' => 'post_type', 'object' => 'post', 'object_id' => 4, 'order' => 9]);
        $this->item(210, self::MAIN, ['type' => 'post_type', 'object' => 'page', 'object_id' => 5, 'order' => 10]);
        $this->item(211, self::MAIN, ['type' => 'post_type', 'object' => 'post', 'object_id' => 999, 'order' => 11]);
        $this->item(212, self::MAIN, ['type' => 'taxonomy', 'object' => 'category', 'object_id' => 2, 'order' => 12]);
        $this->item(213, self::MAIN, ['title' => 'Blog', 'type' => 'post_type_archive', 'object' => 'post', 'order' => 13]);
        $this->item(214, self::MAIN, ['type' => 'post_type', 'object' => 'page', 'object_id' => 6, 'parent' => 201, 'order' => 14]);
        $this->item(215, self::MAIN, ['title' => 'Lost', 'type' => 'custom', 'url' => 'https://example.com/lost', 'parent' => 9999, 'order' => 15]);
        $this->item(216, self::MAIN, ['title' => 'First child', 'type' => 'custom', 'url' => 'https://example.com/first', 'parent' => 201, 'order' => 0]);

        // "Loop": 301 and 302 are each other's parent, 304 is its own parent.
        $this->item(301, self::LOOP, ['title' => 'A', 'type' => 'custom', 'parent' => 302, 'order' => 1]);
        $this->item(302, self::LOOP, ['title' => 'B', 'type' => 'custom', 'parent' => 301, 'order' => 2]);
        $this->item(303, self::LOOP, ['title' => 'C', 'type' => 'custom', 'parent' => 301, 'order' => 3]);
        $this->item(304, self::LOOP, ['title' => 'D', 'type' => 'custom', 'parent' => 304, 'order' => 4]);
    }

    /**
     * @param  array{title?: string, type?: string, object?: string, object_id?: int, parent?: int, order?: int, status?: string, url?: string, target?: string, classes?: string}  $item
     */
    private function item(int $id, int $menu, array $item): void
    {
        $db = $this->db();
        $type = $item['type'] ?? 'custom';
        $db->table('posts')->insert([
            'ID' => $id, 'post_title' => $item['title'] ?? '', 'post_type' => 'nav_menu_item',
            'post_status' => $item['status'] ?? 'publish', 'menu_order' => $item['order'] ?? 0,
        ]);
        $meta = [
            '_menu_item_type' => $type,
            '_menu_item_menu_item_parent' => (string) ($item['parent'] ?? 0),
            '_menu_item_object_id' => (string) ($item['object_id'] ?? $id),
            '_menu_item_object' => $item['object'] ?? $type,
            '_menu_item_target' => $item['target'] ?? '',
            '_menu_item_classes' => $item['classes'] ?? serialize(['']),
            '_menu_item_xfn' => '',
            '_menu_item_url' => $item['url'] ?? '',
        ];

        foreach ($meta as $key => $value) {
            $db->table('postmeta')->insert(['post_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
        }

        $db->table('term_relationships')->insert(['object_id' => $id, 'term_taxonomy_id' => $menu, 'term_order' => 0]);
    }

    private function menu(int $termTaxonomyId): Menu
    {
        $menu = Menu::find($termTaxonomyId);
        $this->assertInstanceOf(Menu::class, $menu);

        return $menu;
    }

    private function startCounting(): void
    {
        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
    }

    private function queries(): int
    {
        return count($this->db()->getQueryLog());
    }

    /**
     * The tree as nested [ID => children] arrays, in order.
     *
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
     * @param  Collection<int, MenuNode>  $nodes
     * @return list<MenuNode>
     */
    private function flatten(Collection $nodes): array
    {
        $all = [];

        foreach ($nodes as $node) {
            $all[] = $node;
            $all = array_merge($all, $this->flatten($node->children));
        }

        return $all;
    }

    /**
     * @group TC-087
     */
    #[Group('TC-087')]
    public function test_items_include_every_status_in_menu_order(): void
    {
        $menu = $this->menu(self::MAIN);

        $this->assertInstanceOf(BelongsToMany::class, $menu->items());
        $this->assertSame('Main', $menu->name);
        $ids = $menu->items->map(static fn (MenuItem $item): int => (int) $item->getKey())->all();

        $this->assertSame([216, 201, 202, 203, 205, 206, 207, 204, 208, 209, 210, 211, 212, 213, 214, 215], $ids);
        $this->assertContainsOnlyInstancesOf(MenuItem::class, $menu->items);
        $this->assertTrue($menu->items->first()?->relationLoaded('meta'));
    }

    /**
     * @group TC-087
     */
    #[Group('TC-087')]
    public function test_location_finds_the_menu(): void
    {
        $header = Menu::location('header')->first();
        $footer = Menu::location('footer')->first();

        $this->assertInstanceOf(Menu::class, $header);
        $this->assertSame(self::MAIN, (int) $header->getKey());
        $this->assertInstanceOf(Menu::class, $footer);
        $this->assertSame(self::FOOTER, (int) $footer->getKey());
    }

    /**
     * @group TC-087
     */
    #[Group('TC-087')]
    public function test_location_with_no_theme_mods_matches_nothing(): void
    {
        $this->db()->table('options')->where('option_name', 'theme_mods_pbtheme')->delete();
        $this->assertNull(Menu::location('header')->first());

        $this->db()->table('options')->where('option_name', 'stylesheet')->delete();
        $this->assertNull(Menu::location('header')->first());
    }

    /**
     * @group TC-087
     */
    #[Group('TC-087')]
    public function test_location_with_an_unknown_key_matches_nothing(): void
    {
        $this->assertNull(Menu::location('sidebar')->first());

        $this->db()->table('options')->where('option_name', 'theme_mods_pbtheme')
            ->update(['option_value' => serialize(['custom_logo' => 5])]);
        $this->assertNull(Menu::location('header')->first());

        $this->db()->table('options')->where('option_name', 'theme_mods_pbtheme')
            ->update(['option_value' => serialize(['nav_menu_locations' => ['header' => 0]])]);
        $this->assertNull(Menu::location('header')->first());
    }

    /**
     * @group TC-087
     */
    #[Group('TC-087')]
    public function test_location_ignores_a_serialized_object_payload(): void
    {
        $this->db()->table('options')->where('option_name', 'theme_mods_pbtheme')
            ->update(['option_value' => 'O:8:"stdClass":1:{s:18:"nav_menu_locations";a:1:{s:6:"header";i:30;}}']);
        $this->assertNull(Menu::location('header')->first());

        $probe = new WakeupProbe;
        $payload = serialize($probe);
        WakeupProbe::$touched = false;
        $this->db()->table('options')->where('option_name', 'theme_mods_pbtheme')->update(['option_value' => $payload]);

        $this->assertNull(Menu::location('header')->first());
        $this->assertFalse(WakeupProbe::$touched);
    }

    /**
     * @group TC-087
     */
    #[Group('TC-087')]
    public function test_slug_does_not_match_a_category_with_the_same_slug(): void
    {
        $menus = Menu::slug('main')->get();

        $this->assertCount(1, $menus);
        $this->assertSame(self::MAIN, (int) $menus->first()?->getKey());
        $this->assertSame(2, Taxonomy::slug('main')->count());
    }

    /**
     * @group TC-088
     */
    #[Group('TC-088')]
    public function test_tree_nests_three_levels_in_menu_order(): void
    {
        $tree = $this->menu(self::MAIN)->tree();

        $this->assertContainsOnlyInstancesOf(MenuNode::class, $tree);
        $shape = $this->shape($tree);
        $this->assertSame([201, 202, 205, 209, 213, 208, 215], array_keys($shape));
        $this->assertSame([216 => [], 206 => [], 214 => []], $shape[201]);
        $this->assertSame([203 => [204 => []]], $shape[202]);
    }

    /**
     * @group TC-088
     */
    #[Group('TC-088')]
    public function test_tree_excludes_items_wordpress_hides(): void
    {
        $nodes = $this->flatten($this->menu(self::MAIN)->tree());
        $ids = array_map(static fn (MenuNode $node): int => (int) $node->item->getKey(), $nodes);

        // Hidden: a draft item (207), a trashed target (210), a missing post
        // (211) and a term that is not in the item's taxonomy (212).
        foreach ([207, 210, 211, 212] as $hidden) {
            $this->assertNotContains($hidden, $ids);
        }

        // Kept: a draft target (209), a private target (214), and a type
        // with no resolvable object (213).
        foreach ([209, 214, 213] as $kept) {
            $this->assertContains($kept, $ids);
        }

        $this->assertCount(12, $ids);
        $this->assertCount(count($ids), array_unique($ids));
    }

    /**
     * @group TC-088
     */
    #[Group('TC-088')]
    public function test_tree_promotes_orphans_to_the_top_level(): void
    {
        $tree = $this->menu(self::MAIN)->tree();
        $top = $tree->map(static fn (MenuNode $node): int => (int) $node->item->getKey())->all();

        // 208's parent is a draft, 215's parent does not exist: they come
        // after the real top-level items, in menu_order.
        $this->assertSame([208, 215], array_slice($top, -2));
    }

    /**
     * @group TC-088
     */
    #[Group('TC-088')]
    public function test_tree_survives_a_parent_cycle(): void
    {
        $shape = $this->shape($this->menu(self::LOOP)->tree());

        $this->assertSame([301 => [303 => []], 302 => [], 304 => []], $shape);
    }

    /**
     * @group TC-088
     */
    #[Group('TC-088')]
    public function test_tree_of_an_empty_menu_is_empty(): void
    {
        $menu = $this->menu(self::FOOTER);

        $this->startCounting();
        $tree = $menu->tree();

        $this->assertCount(0, $tree);
        $this->assertSame(0, $this->queries());
    }

    /**
     * @group TC-091
     */
    #[Group('TC-091')]
    public function test_tree_of_an_all_draft_menu_is_empty_without_resolving_targets(): void
    {
        $this->db()->table('terms')->insert(['term_id' => 35, 'name' => 'Drafts', 'slug' => 'drafts', 'term_group' => 0]);
        $this->db()->table('term_taxonomy')->insert(['term_taxonomy_id' => 45, 'term_id' => 35, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => 0]);
        $this->item(401, 45, ['type' => 'post_type', 'object' => 'page', 'object_id' => 1, 'order' => 1, 'status' => 'draft']);
        $this->item(402, 45, ['type' => 'taxonomy', 'object' => 'category', 'object_id' => 1, 'order' => 2, 'status' => 'draft']);
        $menu = $this->menu(45);
        $this->assertCount(2, $menu->items);

        $this->startCounting();
        $tree = $menu->tree();

        $this->assertCount(0, $tree);
        $this->assertSame(0, $this->queries());
    }

    /**
     * @group TC-088
     */
    #[Group('TC-088')]
    public function test_tree_json_parent_id_is_the_parent_in_the_tree(): void
    {
        $parents = [];

        foreach ([self::MAIN, self::LOOP] as $id) {
            foreach ($this->flatten($this->menu($id)->tree()) as $node) {
                $parents[(int) $node->item->getKey()] = $node->toArray()['parent_id'];
            }
        }

        // Real children.
        $this->assertSame(201, $parents[216]);
        $this->assertSame(203, $parents[204]);
        $this->assertSame(301, $parents[303]);
        // Top level, including promoted orphans (208: draft parent, 215:
        // missing parent) and cycle members (301, 302, 304).
        foreach ([201, 208, 215, 301, 302, 304] as $top) {
            $this->assertNull($parents[$top], "item $top");
        }
    }

    /**
     * @group TC-088
     */
    #[Group('TC-088')]
    public function test_tree_json_has_only_the_documented_keys(): void
    {
        $tree = $this->menu(self::MAIN)->tree();
        $keys = ['ID', 'title', 'url', 'type', 'object', 'object_id', 'parent_id', 'menu_order', 'target', 'classes', 'children'];

        foreach ($this->flatten($tree) as $node) {
            $this->assertSame($keys, array_keys($node->toArray()));
            $this->assertSame($node->toArray(), $node->jsonSerialize());
        }

        $second = $tree->get(1);
        $this->assertInstanceOf(MenuNode::class, $second);
        $this->assertSame([
            'ID' => 202,
            'title' => 'Hello world',
            'url' => null,
            'type' => 'post_type',
            'object' => 'post',
            'object_id' => 2,
            'parent_id' => null,
            'menu_order' => 2,
            'target' => '',
            'classes' => [],
            'children' => [[
                'ID' => 203,
                'title' => 'Docs',
                'url' => 'https://example.com/docs',
                'type' => 'custom',
                'object' => 'custom',
                'object_id' => 203,
                'parent_id' => 202,
                'menu_order' => 3,
                'target' => '_blank',
                'classes' => ['nav-docs'],
                'children' => [[
                    'ID' => 204,
                    'title' => 'Deep',
                    'url' => 'https://example.com/deep',
                    'type' => 'custom',
                    'object' => 'custom',
                    'object_id' => 204,
                    'parent_id' => 203,
                    'menu_order' => 7,
                    'target' => '',
                    'classes' => [],
                    'children' => [],
                ]],
            ]],
        ], $second->toArray());

        $json = json_encode($tree);
        $this->assertIsString($json);
        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
        $this->assertSame('About us', $decoded[0]['title']);
        $this->assertSame('First child', $decoded[0]['children'][0]['title']);
    }

    /**
     * @group TC-091
     */
    #[Group('TC-091')]
    public function test_tree_runs_at_most_four_queries_for_fifty_items(): void
    {
        $this->seedBigMenu();
        $menu = Menu::without('items')->where('term_taxonomy_id', self::BIG)->first();
        $this->assertInstanceOf(Menu::class, $menu);
        $this->assertFalse($menu->relationLoaded('items'));

        $this->startCounting();
        $tree = $menu->tree();

        $this->assertLessThanOrEqual(4, $this->queries());
        $this->assertCount(50, $this->flatten($tree));
    }

    /**
     * @group TC-091
     */
    #[Group('TC-091')]
    public function test_tree_of_a_loaded_menu_runs_at_most_two_queries(): void
    {
        $this->seedBigMenu();
        $menu = $this->menu(self::BIG);

        $this->startCounting();
        $tree = $menu->tree();

        $this->assertLessThanOrEqual(2, $this->queries());
        $this->assertCount(50, $this->flatten($tree));
    }

    /**
     * @group TC-091
     */
    #[Group('TC-091')]
    public function test_nodes_need_no_further_queries(): void
    {
        $this->seedBigMenu();

        foreach ([self::MAIN, self::BIG, self::LOOP] as $id) {
            $tree = $this->menu($id)->tree();
            Model::preventLazyLoading();
            $this->startCounting();

            foreach ($this->flatten($tree) as $node) {
                $instance = $node->item->instance();
                $node->item->label();
                $parent = $node->item->parent;
                $node->toArray();

                if ($instance instanceof Taxonomy) {
                    $this->assertIsString($instance->name);
                }

                if ($parent !== null) {
                    $this->assertInstanceOf(MenuItem::class, $parent);
                }
            }

            $this->assertSame(0, $this->queries(), "menu $id");
            Model::preventLazyLoading(false);
        }
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_tree_resolves_instances_as_instance_does(): void
    {
        $nodes = [];

        foreach ($this->flatten($this->menu(self::MAIN)->tree()) as $node) {
            $nodes[(int) $node->item->getKey()] = $node->item;
        }

        $this->assertInstanceOf(Page::class, $nodes[201]->instance());
        $this->assertSame(Post::class, get_class($nodes[202]->instance() ?? new Page));
        $this->assertInstanceOf(CustomLink::class, $nodes[203]->instance());
        $this->assertInstanceOf(Taxonomy::class, $nodes[205]->instance());
        $this->assertSame('genre', $nodes[206]->instance()?->getAttribute('taxonomy'));
        $this->assertNull($nodes[213]->instance());
        $this->assertSame('Fiction', $nodes[206]->label());
        $this->assertSame('Private page', $nodes[214]->label());
        $this->assertSame(201, (int) $nodes[216]->parent?->getKey());
        $this->assertNull($nodes[201]->parent);
        // The stored parent is a draft item: the relation still gives it.
        $this->assertSame(207, (int) $nodes[208]->parent?->getKey());
    }

    /**
     * @group TC-087
     */
    #[Group('TC-087')]
    public function test_location_and_tree_read_the_menus_site_tables(): void
    {
        $pdo = $this->db()->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $mods = serialize(['nav_menu_locations' => ['header' => 7]]);
        $pdo->exec("INSERT INTO wp_2_options (option_name, option_value) VALUES ('stylesheet', 'sitetwo'), ('theme_mods_sitetwo', '$mods')");
        $pdo->exec("INSERT INTO wp_2_terms (term_id, name, slug) VALUES (7, 'Site two menu', 'site-two'), (8, 'Site two news', 'news')");
        $pdo->exec("INSERT INTO wp_2_term_taxonomy (term_taxonomy_id, term_id, taxonomy) VALUES (70, 7, 'nav_menu'), (80, 8, 'category')");
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_title, post_type, post_status, menu_order) VALUES (1, 'Site two page', 'page', 'publish', 0), (500, '', 'nav_menu_item', 'publish', 1), (501, '', 'nav_menu_item', 'publish', 2)");
        $pdo->exec('INSERT INTO wp_2_term_relationships (object_id, term_taxonomy_id) VALUES (500, 70), (501, 70)');
        $pdo->exec("INSERT INTO wp_2_postmeta (post_id, meta_key, meta_value) VALUES
            (500, '_menu_item_type', 'post_type'), (500, '_menu_item_object', 'page'), (500, '_menu_item_object_id', '1'), (500, '_menu_item_menu_item_parent', '0'),
            (501, '_menu_item_type', 'taxonomy'), (501, '_menu_item_object', 'category'), (501, '_menu_item_object_id', '8'), (501, '_menu_item_menu_item_parent', '500')");

        $menu = (new Menu)->setTablePrefix('wp_2_')->newQuery()->location('header')->first();

        $this->assertInstanceOf(Menu::class, $menu);
        $this->assertSame(70, (int) $menu->getKey());
        $tree = $menu->tree();
        $this->assertSame([500 => [501 => []]], $this->shape($tree));
        $top = $tree->first();
        $this->assertInstanceOf(MenuNode::class, $top);
        $this->assertSame('Site two page', $top->item->label());
        $this->assertSame('Site two news', $top->children->first()?->item->label());
    }

    /**
     * @group TC-090
     */
    #[Group('TC-090')]
    public function test_menu_json_after_tree_finishes_on_a_parent_cycle(): void
    {
        $menu = $this->menu(self::LOOP);
        $menu->tree();

        $json = json_encode($menu);
        $this->assertIsString($json);
        $decoded = json_decode($json, true);
        $this->assertIsArray($decoded);
        $this->assertCount(4, $decoded['items']);

        // 304 is its own parent.
        $self = $menu->items->first(static fn (MenuItem $item): bool => (int) $item->getKey() === 304);
        $this->assertInstanceOf(MenuItem::class, $self);
        $this->assertSame(304, (int) $self->parent?->getKey());
        $this->assertNotSame($self, $self->parent);
        $itemJson = json_encode($self);
        $this->assertIsString($itemJson);
        $this->assertIsArray(json_decode($itemJson, true));
    }

    /**
     * @group TC-090
     */
    #[Group('TC-090')]
    public function test_item_json_after_tree_does_not_nest_its_grandparent(): void
    {
        $menu = $this->menu(self::MAIN);
        $menu->tree();

        $deep = $menu->items->first(static fn (MenuItem $item): bool => (int) $item->getKey() === 204);
        $this->assertInstanceOf(MenuItem::class, $deep);
        $array = $deep->toArray();

        $this->assertIsArray($array['parent']);
        $this->assertSame(203, $array['parent']['ID']);
        $this->assertArrayNotHasKey('parent', $array['parent']);
        // The parent still answers from its loaded meta, without a query.
        $this->startCounting();
        $this->assertSame('Docs', $deep->parent?->label());
        $this->assertSame(0, $this->queries());
    }

    private function seedBigMenu(): void
    {
        for ($i = 1; $i <= 50; $i++) {
            $id = 1000 + $i;
            $parent = $i > 10 ? 1000 + intdiv($i, 5) : 0;

            $item = match ($i % 5) {
                0 => ['type' => 'post_type', 'object' => 'post', 'object_id' => 2],
                1 => ['type' => 'post_type', 'object' => 'page', 'object_id' => 1],
                2 => ['type' => 'taxonomy', 'object' => 'category', 'object_id' => 1],
                3 => ['type' => 'taxonomy', 'object' => 'genre', 'object_id' => 2],
                default => ['title' => "Link $i", 'type' => 'custom', 'url' => "https://example.com/$i"],
            };

            $this->item($id, self::BIG, $item + ['parent' => $parent, 'order' => $i]);
        }
    }
}
