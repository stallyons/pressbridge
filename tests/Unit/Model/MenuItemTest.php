<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\CustomLink;
use Stallyons\PressBridge\Model\MenuItem;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Tests\Support\Models\Book;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class MenuItemTest extends TestCase
{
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
            ['ID' => 3, 'post_title' => 'Dune', 'post_type' => 'book', 'post_status' => 'publish'],
        ]);
        $db->table('terms')->insert([
            ['term_id' => 1, 'name' => 'News', 'slug' => 'news', 'term_group' => 0],
            ['term_id' => 2, 'name' => 'Fiction', 'slug' => 'fiction', 'term_group' => 0],
            ['term_id' => 3, 'name' => 'Clothing', 'slug' => 'clothing', 'term_group' => 0],
            ['term_id' => 10, 'name' => 'Main', 'slug' => 'main', 'term_group' => 0],
        ]);
        // term_taxonomy_id differs from term_id, so a lookup by the wrong key finds nothing.
        $db->table('term_taxonomy')->insert([
            ['term_taxonomy_id' => 31, 'term_id' => 1, 'taxonomy' => 'category', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 32, 'term_id' => 2, 'taxonomy' => 'genre', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 33, 'term_id' => 3, 'taxonomy' => 'product_cat', 'description' => '', 'parent' => 0, 'count' => 0],
            ['term_taxonomy_id' => 40, 'term_id' => 10, 'taxonomy' => 'nav_menu', 'description' => '', 'parent' => 0, 'count' => 0],
        ]);

        $this->item(101, '', 'post_type', 'page', 1);
        $this->item(102, '', 'post_type', 'post', 2, 101);
        $this->item(103, '', 'post_type', 'book', 3);
        $this->item(104, '', 'taxonomy', 'category', 1);
        $this->item(105, '', 'taxonomy', 'genre', 2);
        $this->item(106, '', 'taxonomy', 'product_cat', 3);
        $this->item(107, 'Shop', 'custom', 'custom', 107, 0, 'https://example.com/shop');
        $this->item(108, '', 'post_type_archive', 'post', 0);
        $this->item(109, '', 'post_type', 'post', 999);
        $this->item(110, '', 'taxonomy', 'category', 999);
        // A category item whose term exists, but only in another taxonomy.
        $this->item(111, '', 'taxonomy', 'category', 2);
        $this->item(112, 'Our team', 'post_type', 'page', 1, 101);
        $this->item(113, "  \t ", 'post_type', 'page', 1);
    }

    private function item(int $id, string $title, string $type, string $object, int $objectId, int $parent = 0, ?string $url = null): void
    {
        $db = $this->db();
        $db->table('posts')->insert([
            'ID' => $id, 'post_title' => $title, 'post_type' => 'nav_menu_item',
            'post_status' => 'publish', 'menu_order' => $id - 100,
        ]);
        $meta = [
            '_menu_item_type' => $type,
            '_menu_item_object' => $object,
            '_menu_item_object_id' => (string) $objectId,
            '_menu_item_menu_item_parent' => (string) $parent,
            '_menu_item_url' => $url ?? '',
        ];

        foreach ($meta as $key => $value) {
            $db->table('postmeta')->insert(['post_id' => $id, 'meta_key' => $key, 'meta_value' => $value]);
        }

        $db->table('term_relationships')->insert(['object_id' => $id, 'term_taxonomy_id' => 40, 'term_order' => 0]);
    }

    private function find(int $id): MenuItem
    {
        $item = MenuItem::find($id);
        $this->assertInstanceOf(MenuItem::class, $item);

        return $item;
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
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_instance_resolves_a_page_to_page(): void
    {
        $instance = $this->find(101)->instance();

        $this->assertInstanceOf(Page::class, $instance);
        $this->assertSame(1, (int) $instance->getKey());
        $this->assertSame('About us', $instance->post_title);
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_instance_resolves_a_post_to_post(): void
    {
        $instance = $this->find(102)->instance();

        $this->assertInstanceOf(Post::class, $instance);
        $this->assertSame(Post::class, get_class($instance));
        $this->assertSame('Hello world', $instance->post_title);
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_instance_resolves_a_registered_post_type_to_its_class(): void
    {
        Post::registerPostType('book', Book::class);

        $instance = $this->find(103)->instance();

        $this->assertInstanceOf(Book::class, $instance);
        $this->assertSame('Dune', $instance->post_title);

        // A registered page class wins over the built-in Page mapping.
        Post::registerPostType('page', Book::class);
        $this->assertInstanceOf(Book::class, $this->find(101)->instance());
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_instance_resolves_a_category_genre_and_product_cat_term(): void
    {
        $expected = [104 => ['category', 'News'], 105 => ['genre', 'Fiction'], 106 => ['product_cat', 'Clothing']];

        foreach ($expected as $id => [$taxonomy, $name]) {
            $instance = $this->find($id)->instance();

            $this->assertInstanceOf(Taxonomy::class, $instance, "item $id");
            $this->assertSame($taxonomy, $instance->getAttribute('taxonomy'));
            $this->assertTrue($instance->relationLoaded('term'));
            $term = $instance->getRelation('term');
            $this->assertInstanceOf(Term::class, $term);
            $this->assertSame($name, $term->name);
            $this->assertSame($name, $instance->name);
            $this->assertTrue($instance->exists);
            $this->assertTrue($term->exists);
            $this->assertArrayNotHasKey('name', $instance->getAttributes());
        }
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_instance_of_a_custom_item_is_a_custom_link_with_url(): void
    {
        $instance = $this->find(107)->instance();

        $this->assertInstanceOf(CustomLink::class, $instance);
        $this->assertSame(107, (int) $instance->getKey());
        $this->assertSame('https://example.com/shop', $instance->url);
        $this->assertSame('Shop', $instance->link_text);
        $this->assertSame('Shop', $instance->label());
        $this->assertTrue($instance->exists);
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_custom_link_url_wins_over_the_post_url_alias_in_to_array(): void
    {
        $instance = $this->find(107)->instance();
        $this->assertInstanceOf(CustomLink::class, $instance);

        $array = $instance->toArray();

        $this->assertSame('https://example.com/shop', $array['url']);
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_custom_link_query_reads_every_post_as_in_corcel(): void
    {
        Post::registerPostType('book', Book::class);

        $rows = CustomLink::query()->orderBy('ID')->get();

        // No post type constraint: every row of the posts table comes back.
        $this->assertSame((int) $this->db()->table('posts')->count(), $rows->count());
        $byId = $rows->keyBy('ID');
        // A registered post type still loads as its own class.
        $this->assertInstanceOf(Book::class, $byId[3]);
        $this->assertSame('page', $byId[1]->post_type);
        $this->assertSame('nav_menu_item', $byId[107]->post_type);
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_instance_of_an_unknown_type_is_null(): void
    {
        $this->assertNull($this->find(108)->instance());
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_instance_of_a_deleted_target_is_null(): void
    {
        $this->assertNull($this->find(109)->instance());
        $this->assertNull($this->find(110)->instance());
        $this->assertNull($this->find(111)->instance());
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_instance_is_cached_on_the_item(): void
    {
        $item = $this->find(101);
        $first = $item->instance();

        $this->startCounting();
        $this->assertSame($first, $item->instance());
        $this->assertSame(0, $this->queries());
    }

    /**
     * @group TC-090
     */
    #[Group('TC-090')]
    public function test_parent_of_a_child_is_the_parent_menu_item(): void
    {
        $child = $this->find(102);

        $this->assertInstanceOf(BelongsTo::class, $child->parent());
        $this->assertInstanceOf(MenuItem::class, $child->parent);
        $this->assertSame(101, (int) $child->parent->getKey());
        $this->assertSame(101, $child->menu_item_parent_id);

        $first = $child->parent()->first();
        $this->assertInstanceOf(MenuItem::class, $first);
        $this->assertSame(101, (int) $first->getKey());
    }

    /**
     * @group TC-090
     */
    #[Group('TC-090')]
    public function test_parent_of_a_top_level_item_is_null_without_a_query(): void
    {
        $item = $this->find(101);
        Model::preventLazyLoading();

        $this->startCounting();
        $this->assertNull($item->menu_item_parent_id);
        $this->assertNull($item->parent);
        $this->assertSame(0, $this->queries());
    }

    /**
     * @group TC-090
     */
    #[Group('TC-090')]
    public function test_parent_can_be_eager_loaded(): void
    {
        $this->startCounting();
        $items = MenuItem::with('parent')->whereIn('ID', [101, 102, 112])->orderBy('ID')->get();
        $loaded = $this->queries();

        Model::preventLazyLoading();
        $this->startCounting();
        $parents = $items->map(static fn (MenuItem $item): ?int => $item->parent === null ? null : (int) $item->parent->getKey())->all();

        $this->assertSame([null, 101, 101], $parents);
        $this->assertSame(0, $this->queries());
        // Items, their meta, the parents, and the parents' meta.
        $this->assertLessThanOrEqual(4, $loaded);
    }

    /**
     * @group TC-092
     */
    #[Group('TC-092')]
    public function test_label_is_the_custom_title(): void
    {
        $this->assertSame('Our team', $this->find(112)->label());
        $this->assertSame('Shop', $this->find(107)->label());
    }

    /**
     * @group TC-092
     */
    #[Group('TC-092')]
    public function test_label_falls_back_to_the_post_title(): void
    {
        $this->assertSame('About us', $this->find(101)->label());
        $this->assertSame('Hello world', $this->find(102)->label());
    }

    /**
     * @group TC-092
     */
    #[Group('TC-092')]
    public function test_label_falls_back_to_the_term_name(): void
    {
        $this->assertSame('News', $this->find(104)->label());
        $this->assertSame('Clothing', $this->find(106)->label());
    }

    /**
     * @group TC-092
     */
    #[Group('TC-092')]
    public function test_a_whitespace_title_falls_back(): void
    {
        $this->assertSame('About us', $this->find(113)->label());
    }

    /**
     * @group TC-092
     */
    #[Group('TC-092')]
    public function test_label_is_empty_when_nothing_resolves(): void
    {
        $this->assertSame('', $this->find(109)->label());
        $this->assertSame('', $this->find(110)->label());
        $this->assertSame('', $this->find(108)->label());
    }

    /**
     * @group TC-089
     */
    #[Group('TC-089')]
    public function test_refresh_forgets_the_cached_instance(): void
    {
        $item = $this->find(101);
        $this->assertInstanceOf(Page::class, $item->instance());

        $this->db()->table('postmeta')->where('post_id', 101)->where('meta_key', '_menu_item_object_id')->update(['meta_value' => '2']);
        $this->db()->table('postmeta')->where('post_id', 101)->where('meta_key', '_menu_item_object')->update(['meta_value' => 'post']);
        $item->refresh();

        $instance = $item->instance();
        $this->assertSame(Post::class, $instance === null ? null : get_class($instance));
        $this->assertSame('Hello world', $item->label());
    }

    /**
     * @group TC-090
     */
    #[Group('TC-090')]
    public function test_a_top_level_parent_read_sees_a_later_meta_change(): void
    {
        $item = $this->find(101);
        $this->assertNull($item->parent);
        $this->assertFalse($item->relationLoaded('parent'));

        $this->db()->table('postmeta')->where('post_id', 101)->where('meta_key', '_menu_item_menu_item_parent')->update(['meta_value' => '102']);
        $item->load('meta');

        $this->assertInstanceOf(MenuItem::class, $item->parent);
        $this->assertSame(102, (int) $item->parent->getKey());
    }

    public function test_menu_item_queries_only_menu_items_and_loads_meta(): void
    {
        $this->assertSame(13, MenuItem::count());

        $item = $this->find(101);
        $this->assertTrue($item->relationLoaded('meta'));
    }
}
