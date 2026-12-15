<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Support\Prefetch;
use Stallyons\PressBridge\Acf\Types;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The per-read prefetch: what it knows, how its scope nests, that it only
 * serves owners on its own connection and table prefix, and that a
 * container read through it loads its row targets once per type.
 */
class PrefetchTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();
        Acf::resetTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        WordPressSchema::create($this->db()->getPdo(), 'wp_2_');
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::registerFieldGroup(['key' => 'group_pf', 'fields' => [
            ['key' => 'field_pf_team', 'name' => 'team', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_pf_photo', 'name' => 'photo', 'type' => 'image'],
                ['key' => 'field_pf_links', 'name' => 'links', 'type' => 'relationship'],
                ['key' => 'field_pf_tag', 'name' => 'tag', 'type' => 'taxonomy', 'field_type' => 'select'],
                ['key' => 'field_pf_who', 'name' => 'who', 'type' => 'user'],
            ]],
        ]]);
    }

    protected function tearDown(): void
    {
        Acf::resetTypes();
        Acf::forgetFieldGroups();
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    private function db(string $name = 'wordpress'): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection($name);

        return $connection;
    }

    private function insertPost(int $id, string $type = 'post', string $prefix = 'wp_'): void
    {
        $this->db()->getPdo()->exec("INSERT INTO {$prefix}posts (ID, post_type, guid) VALUES ({$id}, '{$type}', 'https://example.test/{$id}.jpg')");
    }

    /**
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_lookup_states(): void
    {
        $this->insertPost(1);
        $prefetch = new Prefetch('wordpress', 'wp_');
        $prefetch->add(Post::class, [1, 2]);

        $prefetch->load(new Post);

        $this->assertInstanceOf(Post::class, $prefetch->lookup(Post::class, 1));
        $this->assertFalse($prefetch->lookup(Post::class, 2));
        $this->assertNull($prefetch->lookup(Post::class, 3));
        $this->assertNull($prefetch->lookup(Term::class, 1));
    }

    /**
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_load_runs_one_query_per_class_and_attachments_bring_their_meta(): void
    {
        $this->insertPost(1);
        $this->insertPost(7, 'attachment');
        $prefetch = new Prefetch('wordpress', 'wp_');
        $prefetch->add(Post::class, [1]);
        $prefetch->add(Post::class, [1, 4]);
        $prefetch->add(Attachment::class, [7]);
        $prefetch->add(Term::class, []);
        $this->db()->enableQueryLog();

        $prefetch->load(new Post);

        // posts, attachments, attachment meta; nothing for an empty list.
        $this->assertCount(3, $this->db()->getQueryLog());
        $attachment = $prefetch->lookup(Attachment::class, 7);
        $this->assertInstanceOf(Attachment::class, $attachment);
        $this->assertTrue($attachment->relationLoaded('meta'));

        // Loaded IDs are not read again.
        $prefetch->add(Post::class, [1]);
        $prefetch->load(new Post);
        $this->assertCount(3, $this->db()->getQueryLog());
    }

    /**
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_within_restores_the_previous_scope_on_exception(): void
    {
        $outer = new Prefetch('wordpress', 'wp_');
        $inner = new Prefetch('wordpress', 'wp_2_');

        $this->assertNull(Prefetch::current());

        $result = Prefetch::within($outer, function () use ($outer, $inner): string {
            $this->assertSame($outer, Prefetch::current());

            try {
                Prefetch::within($inner, function () use ($inner): void {
                    $this->assertSame($inner, Prefetch::current());

                    throw new RuntimeException('boom');
                });
            } catch (RuntimeException $e) {
                $this->assertSame('boom', $e->getMessage());
            }

            $this->assertSame($outer, Prefetch::current());

            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertNull(Prefetch::current());
    }

    /**
     * Two owners on different table prefixes or connections in one process
     * don't share prefetched objects or definitions.
     *
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_prefetch_is_scoped_to_connection_and_prefix(): void
    {
        $this->insertPost(5);
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_'], 'other');
        $prefetch = new Prefetch('wordpress', (new Post)->getTablePrefix());
        $prefetch->add(Post::class, [5]);
        $prefetch->load(new Post);

        $otherPrefix = (new Post)->setTablePrefix('wp_2_');
        $otherConnection = (new Post)->setConnection('other');
        $samePlace = new Post;

        $prefixQueries = [];
        $connectionQueries = [];
        $sameQueries = [];

        Prefetch::within($prefetch, function () use ($otherPrefix, $otherConnection, $samePlace, &$prefixQueries, &$connectionQueries, &$sameQueries): void {
            $prefixQueries = $this->db()->pretend(fn () => $this->cast($otherPrefix, 'relationship', ['5']));
            $connectionQueries = $this->db('other')->pretend(fn () => $this->cast($otherConnection, 'relationship', ['5']));
            $sameQueries = $this->db()->pretend(fn () => $this->cast($samePlace, 'relationship', ['5']));
        });

        $this->assertCount(1, $prefixQueries);
        $this->assertStringContainsString('"wp_2_posts"', $prefixQueries[0]['query']);
        $this->assertCount(1, $connectionQueries);
        $this->assertSame([], $sameQueries, 'the owner the prefetch was made for reads from it');
        $this->assertNotSame(FieldDefinitions::forModel($samePlace), FieldDefinitions::forModel($otherPrefix));
        $this->assertNotSame(FieldDefinitions::forModel($samePlace), FieldDefinitions::forModel($otherConnection));
    }

    /**
     * A found target is served from the prefetch, a target known to be
     * missing is skipped, and only unknown IDs are queried.
     *
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_find_queries_only_unknown_ids(): void
    {
        $this->insertPost(1);
        $this->insertPost(3);
        $prefetch = new Prefetch('wordpress', 'wp_');
        $prefetch->add(Post::class, [1, 2]);
        $prefetch->load(new Post);
        $this->db()->enableQueryLog();

        $posts = Prefetch::within($prefetch, fn () => $this->cast(new Post, 'relationship', ['3', '1', '2', '1']));

        $this->assertInstanceOf(Collection::class, $posts);
        $this->assertSame([3, 1, 1], $posts->map(fn (Post $post): int => (int) $post->ID)->all());
        $log = $this->db()->getQueryLog();
        $this->assertCount(1, $log);
        $this->assertSame([3], $log[0]['bindings']);
    }

    /**
     * Reading a repeater runs one query per target type, whatever the
     * number of rows; the values hold no trace of the prefetch.
     *
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_repeater_targets_load_once_per_type(): void
    {
        $this->insertPost(7, 'attachment');
        $this->insertPost(8, 'attachment');
        $this->insertPost(20);
        $this->insertPost(21);
        $this->db()->getPdo()->exec("INSERT INTO wp_terms (term_id, name, slug) VALUES (30, 'News', 'news')");
        $this->db()->getPdo()->exec("INSERT INTO wp_users (ID, user_login) VALUES (40, 'ann')");

        $meta = ['team' => '6', '_team' => 'field_pf_team'];
        for ($i = 0; $i < 6; $i++) {
            $meta += [
                "team_{$i}_photo" => (string) (7 + $i % 2), "_team_{$i}_photo" => 'field_pf_photo',
                "team_{$i}_links" => serialize(['20', (string) (21 + $i)]), "_team_{$i}_links" => 'field_pf_links',
                "team_{$i}_tag" => '30', "_team_{$i}_tag" => 'field_pf_tag',
                "team_{$i}_who" => '40', "_team_{$i}_who" => 'field_pf_who',
            ];
        }
        $reader = self::reader($meta);
        $this->db()->enableQueryLog();

        $rows = $reader->team;

        // attachments, attachment meta, posts, terms, users.
        $this->assertCount(5, $this->db()->getQueryLog());
        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertCount(6, $rows);
        $this->assertInstanceOf(Row::class, $rows[5]);
        $this->assertInstanceOf(Image::class, $rows[5]->photo);
        $this->assertSame('https://example.test/8.jpg', $rows[5]->photo->url);
        $this->assertSame([20, 21], $rows[0]->links->map(fn (Post $post): int => (int) $post->ID)->all());
        $this->assertSame([20], $rows[5]->links->map(fn (Post $post): int => (int) $post->ID)->all());
        $this->assertSame(30, (int) $rows[2]->tag->term_id);
        $this->assertSame(40, (int) $rows[3]->who->ID);
        $this->assertNull(Prefetch::current());

        $copy = unserialize(serialize($rows));
        $this->assertInstanceOf(Collection::class, $copy);
        $this->assertSame('https://example.test/8.jpg', $copy[5]->photo->url);
        $this->assertStringNotContainsString('Prefetch', serialize($rows));
        $this->assertStringNotContainsString('Prefetch', print_r($rows[0], true));
    }

    /**
     * A seamless clone's fields in a row are prefetched with the row; a
     * container a clone copies is built only when read, so its targets are
     * not read until then.
     *
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_clone_fields_are_prefetched_but_deferred_containers_are_not(): void
    {
        Acf::registerFieldGroup(['key' => 'group_pf_src', 'fields' => [
            ['key' => 'field_pf_pic', 'name' => 'pic', 'type' => 'image'],
            ['key' => 'field_pf_gal', 'name' => 'gal', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_pf_gal_p', 'name' => 'p', 'type' => 'image'],
            ]],
        ]]);
        Acf::registerFieldGroup(['key' => 'group_pf_rows', 'fields' => [
            ['key' => 'field_pf_rows', 'name' => 'rows', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_pf_rc', 'name' => 'rc', 'type' => 'clone', 'clone' => ['group_pf_src'], 'display' => 'seamless', 'prefix_name' => 0],
            ]],
        ]]);
        foreach ([7, 8, 9] as $id) {
            $this->insertPost($id, 'attachment');
        }
        $reader = self::reader([
            'rows' => '2', '_rows' => 'field_pf_rows',
            'rows_0_pic' => '7', '_rows_0_pic' => 'field_pf_pic',
            'rows_1_pic' => '8', '_rows_1_pic' => 'field_pf_pic',
            'rows_0_gal' => '1', '_rows_0_gal' => 'field_pf_gal',
            'rows_0_gal_0_p' => '9', '_rows_0_gal_0_p' => 'field_pf_gal_p',
        ]);
        $this->db()->enableQueryLog();

        $rows = $reader->rows;

        // The attachments 7 and 8 and their meta; nothing for 9 yet.
        $log = $this->db()->getQueryLog();
        $this->assertCount(2, $log);
        $this->assertEqualsCanonicalizing([7, 8, 'attachment'], $log[0]['bindings']);
        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertSame('https://example.test/7.jpg', $rows[0]->pic->url);
        $this->assertSame('https://example.test/8.jpg', $rows[1]->pic->url);
        $this->assertCount(2, $this->db()->getQueryLog());

        $this->assertSame('https://example.test/9.jpg', $rows[0]->gal[0]->p->url);
        // The deferred repeater reads its image then: the attachment and its meta.
        $this->assertCount(4, $this->db()->getQueryLog());
    }

    /**
     * An ACF free group: its object sub-fields load once per type, sub-fields
     * pointing at the same row share one model, and an image reads the meta
     * loaded with its attachment instead of querying again.
     *
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_group_sub_fields_share_one_query_per_type(): void
    {
        Acf::registerFieldGroup(['key' => 'group_pf_hero', 'fields' => [
            ['key' => 'field_pf_hero', 'name' => 'hero', 'type' => 'group', 'sub_fields' => [
                ['key' => 'field_pf_hero_a', 'name' => 'a', 'type' => 'image'],
                ['key' => 'field_pf_hero_b', 'name' => 'b', 'type' => 'image'],
                ['key' => 'field_pf_hero_c', 'name' => 'c', 'type' => 'image'],
            ]],
        ]]);
        $this->insertPost(7, 'attachment');
        $this->insertPost(8, 'attachment');
        $this->db()->getPdo()->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES (7, '_wp_attachment_metadata', '".serialize(['width' => 640, 'height' => 480])."')");
        $reader = self::reader([
            'hero' => '', '_hero' => 'field_pf_hero',
            'hero_a' => '7', '_hero_a' => 'field_pf_hero_a',
            'hero_b' => '7', '_hero_b' => 'field_pf_hero_b',
            'hero_c' => '8', '_hero_c' => 'field_pf_hero_c',
        ]);
        $this->db()->enableQueryLog();

        $hero = $reader->hero;

        // The attachments 7 and 8, then their meta.
        $this->assertCount(2, $this->db()->getQueryLog());
        $this->assertInstanceOf(Image::class, $hero->a);
        $this->assertInstanceOf(Image::class, $hero->b);
        $this->assertSame($hero->a->attachment, $hero->b->attachment);
        $this->assertSame(640, $hero->a->width);
        $this->assertSame('https://example.test/8.jpg', $hero->c->url);
        $this->assertCount(2, $this->db()->getQueryLog());

        // Read on its own, an image still costs its attachment and its meta.
        $this->db()->flushQueryLog();
        $this->assertSame(640, $reader->image('hero_a')->width);
        $this->assertCount(2, $this->db()->getQueryLog());
    }

    /**
     * Rows hidden in the admin are left out of a flexible value, and so are
     * their targets: they are not loaded.
     *
     * @group TC-132
     */
    #[Group('TC-132')]
    public function test_hidden_flexible_rows_are_not_prefetched(): void
    {
        Acf::registerFieldGroup(['key' => 'group_pf_flex', 'fields' => [
            ['key' => 'field_pf_flex', 'name' => 'flex', 'type' => 'flexible_content', 'layouts' => [
                ['key' => 'layout_pf_pic', 'name' => 'pic', 'sub_fields' => [
                    ['key' => 'field_pf_flex_p', 'name' => 'p', 'type' => 'image'],
                ]],
            ]],
        ]]);
        $this->insertPost(7, 'attachment');
        $this->insertPost(9, 'attachment');
        $reader = self::reader([
            'flex' => serialize(['pic', 'pic']), '_flex' => 'field_pf_flex',
            '_flex_layout_meta' => serialize(['disabled' => [1], 'renamed' => []]),
            'flex_0_p' => '7', '_flex_0_p' => 'field_pf_flex_p',
            'flex_1_p' => '9', '_flex_1_p' => 'field_pf_flex_p',
        ]);
        $this->db()->enableQueryLog();

        $flex = $reader->flex;

        $log = $this->db()->getQueryLog();
        $this->assertCount(2, $log);
        $this->assertEqualsCanonicalizing([7, 'attachment'], $log[0]['bindings']);
        $this->assertInstanceOf(Collection::class, $flex);
        $this->assertSame([0], $flex->keys()->all());
        $this->assertSame('https://example.test/7.jpg', $flex[0]->p->url);
        $this->assertCount(2, $this->db()->getQueryLog());
    }

    private function cast(Post $owner, string $type, mixed $raw): mixed
    {
        return Types::cast($type, $raw, ['type' => $type], $owner, new AdvancedCustomFields($owner));
    }

    /**
     * @param  array<string, string>  $meta
     */
    private static function reader(array $meta): AdvancedCustomFields
    {
        $rows = [];

        foreach ($meta as $key => $value) {
            $row = new PostMeta;
            $row->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);
            $rows[] = $row;
        }

        $post = new Post;
        $post->setRelation('meta', new MetaCollection($rows));

        return new AdvancedCustomFields($post);
    }
}
