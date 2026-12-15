<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Gallery;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Types;
use Stallyons\PressBridge\Compat\CorcelAliases;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The gallery caster: a Field\Gallery of images and files in stored order,
 * missing attachments skipped, loaded in two queries.
 */
class GalleryTest extends TestCase
{
    private Connection $db;

    protected function setUp(): void
    {
        parent::setUp();
        Acf::resetTypes();
        Database::reset();
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        /** @var Connection $db */
        $db = $capsule->getConnection('wordpress');
        $this->db = $db;
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());

        $pdo = $db->getPdo();
        WordPressSchema::create($pdo);
        self::attachment($pdo, 4, 'image/jpeg', 'b.jpg');
        self::attachment($pdo, 5, 'image/png', 'a.png');
        self::attachment($pdo, 6, 'text/plain', 'notes.txt');
        self::attachment($pdo, 7, 'application/pdf', 'doc.pdf');
    }

    protected function tearDown(): void
    {
        Acf::resetTypes();
        Acf::forgetFieldGroups();
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    private static function attachment(PDO $pdo, int $id, string $mime, string $file): void
    {
        $pdo->exec("INSERT INTO wp_posts (ID, post_type, post_status, post_mime_type, guid, post_title) VALUES ({$id}, 'attachment', 'inherit', '{$mime}', 'https://example.com/wp-content/uploads/{$file}', 'File {$id}')");
        $pdo->exec("INSERT INTO wp_postmeta (post_id, meta_key, meta_value) VALUES ({$id}, '_wp_attached_file', '2026/01/{$file}')");
    }

    private static function cast(mixed $raw): mixed
    {
        $owner = new Post;

        return Types::cast('gallery', $raw, ['type' => 'gallery', 'name' => 'g'], $owner, new AdvancedCustomFields($owner));
    }

    private static function gallery(mixed $raw): Gallery
    {
        $gallery = self::cast($raw);
        self::assertInstanceOf(Gallery::class, $gallery);

        return $gallery;
    }

    /**
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_order_and_types(): void
    {
        $gallery = self::gallery(['5', '6', '4', '7']);

        $this->assertInstanceOf(Collection::class, $gallery);
        $this->assertSame([Image::class, File::class, Image::class, File::class], $gallery->map(fn (object $item): string => get_class($item))->all());
        $this->assertSame([5, 6, 4, 7], $gallery->map(fn (Image|File $item): int => (int) $item->attachment->ID)->all());
        $this->assertSame([0, 1, 2, 3], $gallery->keys()->all());
        $this->assertSame('a.png', $gallery[0]->filename);
        $this->assertSame('application/pdf', $gallery[3]->mime_type);
    }

    /**
     * The reader types a gallery field by its definition, and the typed
     * helper gallery() needs none.
     *
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_read_by_definition_and_by_helper(): void
    {
        Acf::registerFieldGroup(['key' => 'group_gal', 'fields' => [
            ['key' => 'field_g', 'name' => 'g', 'type' => 'gallery'],
        ]]);

        $post = new Post;
        $post->setRelation('meta', new MetaCollection([
            self::meta('g', serialize(['7', '5'])),
            self::meta('_g', 'field_g'),
            self::meta('h', serialize(['4'])),
        ]));

        $gallery = $post->acf->g;
        $this->assertInstanceOf(Gallery::class, $gallery);
        $this->assertSame([7, 5], $gallery->map(fn (Image|File $item): int => (int) $item->attachment->ID)->all());

        $helper = $post->acf->gallery('h');
        $this->assertInstanceOf(Gallery::class, $helper);
        $this->assertCount(1, $helper);
        $this->assertInstanceOf(Image::class, $helper[0]);
    }

    /**
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_missing_ids_are_skipped(): void
    {
        $gallery = self::gallery(['4', '999999']);

        $this->assertCount(1, $gallery);
        $this->assertSame(4, (int) $gallery[0]->attachment->ID);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function emptyValues(): array
    {
        return [
            'empty list' => [[]],
            'empty string' => [''],
            'not an id' => ['abc'],
            'null' => [null],
            'list of junk' => [['', 'x', 0, -3, null]],
            'serialized object' => ['O:8:"stdClass":0:{}'],
            'serialized list holding an object' => [serialize([new \stdClass, '5x'])],
            'list holding an object' => [[new \stdClass]],
        ];
    }

    /**
     * @group TC-096
     *
     * @dataProvider emptyValues
     */
    #[Group('TC-096')]
    #[DataProvider('emptyValues')]
    public function test_empty_and_corrupt(mixed $raw): void
    {
        $this->db->enableQueryLog();

        $gallery = self::gallery($raw);

        $this->assertTrue($gallery->isEmpty());
        $this->assertSame([], $this->db->getQueryLog());
    }

    /**
     * @group TC-136
     */
    #[Group('TC-136')]
    public function test_get_without_arguments_returns_itself(): void
    {
        $gallery = self::gallery(['5', '6']);

        $this->assertSame($gallery, $gallery->get());
        $this->assertSame($gallery[0], $gallery->get(0));
        $this->assertSame('fallback', $gallery->get(9, 'fallback'));
        $this->assertNull($gallery->get(null));
    }

    /**
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_two_queries_for_any_size(): void
    {
        $this->db->enableQueryLog();

        $gallery = self::gallery(['5', '6', '4', '7']);
        foreach ($gallery as $item) {
            $this->assertNotNull($item->filename);
        }

        $queries = array_column($this->db->getQueryLog(), 'query');
        $this->assertCount(2, $queries, implode("\n", $queries));
        $this->assertStringContainsString('"wp_posts"', $queries[0]);
        $this->assertStringContainsString('"wp_postmeta"', $queries[1]);
        foreach ($gallery as $item) {
            $this->assertTrue($item->attachment->relationLoaded('meta'));
        }
    }

    /**
     * A site's gallery reads that site's attachments and their meta.
     *
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_reads_the_owner_table_prefix(): void
    {
        $pdo = $this->db->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_type, post_mime_type, guid) VALUES (5, 'attachment', 'application/zip', 'https://example.com/site2.zip')");
        $pdo->exec("INSERT INTO wp_2_postmeta (post_id, meta_key, meta_value) VALUES (5, '_wp_attached_file', 'site2.zip')");
        $owner = (new Post)->setTablePrefix('wp_2_');
        $this->db->enableQueryLog();

        $gallery = Types::cast('gallery', ['5'], ['type' => 'gallery'], $owner, new AdvancedCustomFields($owner));

        $this->assertInstanceOf(Gallery::class, $gallery);
        $this->assertInstanceOf(File::class, $gallery[0]);
        $this->assertSame('site2.zip', $gallery[0]->filename);
        $queries = array_column($this->db->getQueryLog(), 'query');
        $this->assertCount(2, $queries);
        $this->assertStringContainsString('"wp_2_posts"', $queries[0]);
        $this->assertStringContainsString('"wp_2_postmeta"', $queries[1]);
    }

    /**
     * A gallery of more IDs than a query may bind (SQLite: 32,766) reads
     * them 1,000 per query, attachments and meta alike, in stored order.
     *
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_huge_gallery_is_read_in_chunks(): void
    {
        $count = 40500;
        $pdo = $this->db->getPdo();
        $pdo->beginTransaction();
        $insert = $pdo->prepare("INSERT INTO wp_posts (ID, post_type, post_mime_type) VALUES (?, 'attachment', 'image/jpeg')");
        for ($id = 1001; $id < 1001 + $count; $id++) {
            $insert->execute([$id]);
        }
        $pdo->commit();

        $ids = array_map('strval', range(1000 + $count, 1001));
        $this->db->enableQueryLog();

        $gallery = self::gallery($ids);

        $this->assertCount($count, $gallery);
        $this->assertSame(1000 + $count, (int) $gallery->first()->attachment->ID);
        $this->assertSame(1001, (int) $gallery->last()->attachment->ID);
        $queries = array_column($this->db->getQueryLog(), 'query');
        $chunks = (int) ceil($count / 1000);
        $this->assertCount($chunks, array_filter($queries, static fn (string $sql): bool => str_contains($sql, '"wp_posts"')));
        $this->assertCount($chunks, array_filter($queries, static fn (string $sql): bool => str_contains($sql, '"wp_postmeta"')));
        $this->assertCount(2 * $chunks, $queries);
    }

    /**
     * A gallery survives serialize() (cache, queues) with its items.
     *
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_serializes(): void
    {
        $gallery = self::gallery(['5', '7']);

        $copy = unserialize(serialize($gallery));

        $this->assertInstanceOf(Gallery::class, $copy);
        $this->assertInstanceOf(Image::class, $copy[0]);
        $this->assertInstanceOf(File::class, $copy[1]);
        $this->assertInstanceOf(Attachment::class, $copy[1]->attachment);
        $this->assertSame('doc.pdf', $copy[1]->filename);
    }

    /**
     * A type registered for "gallery" replaces the built-in caster.
     *
     * @group TC-138
     */
    #[Group('TC-138')]
    public function test_registered_type_wins(): void
    {
        Acf::registerType('gallery', static fn (mixed $raw): string => 'custom');

        $this->assertSame('custom', self::cast(['5']));
    }

    /**
     * @group TC-009
     *
     * @runInSeparateProcess
     */
    #[Group('TC-009')]
    #[RunInSeparateProcess]
    public function test_corcel_alias_resolves(): void
    {
        $this->assertSame(Gallery::class, CorcelAliases::map('Corcel\\Acf\\Field\\Gallery'));

        CorcelAliases::register();

        $this->assertTrue(class_exists('Corcel\\Acf\\Field\\Gallery'));
        $this->assertTrue(is_a(Gallery::class, 'Corcel\\Acf\\Field\\Gallery', true));
    }

    private static function meta(string $key, string $value): PostMeta
    {
        $meta = new PostMeta;
        $meta->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);

        return $meta;
    }
}
