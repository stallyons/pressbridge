<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;

/**
 * Field definitions read from the acf fixture: the acf-field posts that ACF
 * wrote, and the local JSON it exported for the same groups.
 */
class FieldDefinitionsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor(null);
    }

    protected function tearDown(): void
    {
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    private function connect(): Post
    {
        Database::reset();
        Database::connect($this->connectionParams($this->fixture('acf')));

        return new Post;
    }

    /**
     * @group TC-100
     */
    #[Group('TC-100')]
    public function test_acf_field_posts_load_in_one_query(): void
    {
        $post = $this->connect();
        $connection = Capsule::connection('wordpress');
        $connection->enableQueryLog();
        $connection->flushQueryLog();

        $definitions = FieldDefinitions::forModel($post);
        $select = $definitions->find('field_pb_select');
        $date = $definitions->find('field_pb_date');
        $title = $definitions->find('field_pb_group_title');

        $this->assertCount(1, $connection->getQueryLog());

        $this->assertSame('PB Green', $select['choices']['green'] ?? null);
        $this->assertSame('pb_select', $select['name'] ?? null);
        $this->assertSame('select', $select['type'] ?? null);
        $this->assertSame('PB Select', $select['label'] ?? null);
        $this->assertIsInt($select['ID'] ?? null);
        $this->assertSame('date_picker', $date['type'] ?? null);

        $this->assertSame('text', $title['type'] ?? null);
        $this->assertSame('field_pb_group', $title['parent_key'] ?? null);
        $group = $definitions->find('field_pb_group');
        $this->assertNotNull($group);
        $this->assertArrayNotHasKey('parent_key', $group);
        $this->assertSame(
            ['field_pb_group_title', 'field_pb_group_count'],
            array_column($group['sub_fields'], 'key')
        );
        $this->assertSame('field_pb_group', $group['sub_fields'][0]['parent_key']);

        $this->assertSame(44, $definitions->count());
        $this->assertCount(1, $connection->getQueryLog());
    }

    /**
     * @group TC-099
     */
    #[Group('TC-099')]
    public function test_json_only_definitions(): void
    {
        $post = $this->connect();
        $connection = Capsule::connection('wordpress');
        $connection->enableQueryLog();
        $connection->flushQueryLog();

        FieldDefinitions::ignoreDatabaseFor($post->getConnectionName());
        Acf::useJsonPaths([dirname(__DIR__, 2).'/fixtures/acf/json']);

        $definitions = FieldDefinitions::forModel($post);

        $this->assertSame('date_picker', $definitions->find('field_pb_date')['type'] ?? null);
        $this->assertSame('field_pb_group', $definitions->find('field_pb_group_count')['parent_key'] ?? null);
        $this->assertSame(44, $definitions->count());
        $this->assertSame([], $connection->getQueryLog());
    }
}
