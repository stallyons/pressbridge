<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use __PHP_Incomplete_Class;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WakeupProbe;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class MetaUnserializeTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        $this->db()->table('posts')->insert(['ID' => 1, 'post_title' => 'Title', 'post_type' => 'post']);
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function store(string $key, string $value): void
    {
        $this->db()->table('postmeta')->insert(['post_id' => 1, 'meta_key' => $key, 'meta_value' => $value]);
    }

    private function post(): Post
    {
        $post = Post::query()->find(1);
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    private function armedProbePayload(): string
    {
        $probe = new WakeupProbe;
        $payload = serialize($probe);
        unset($probe);
        WakeupProbe::$touched = false;

        return str_replace('s:5:"armed";b:0;', 's:5:"armed";b:1;', $payload);
    }

    /**
     * @group TC-036
     */
    #[Group('TC-036')]
    public function test_serialized_objects_are_never_instantiated(): void
    {
        $armed = $this->armedProbePayload();
        $this->store('pb_std', 'O:8:"stdClass":0:{}');
        $this->store('pb_probe', $armed);
        $this->store('pb_list', 'a:2:{i:0;'.$armed.'i:1;s:1:"x";}');

        $post = $this->post();

        foreach (['pb_std', 'pb_probe'] as $key) {
            $this->assertInstanceOf(__PHP_Incomplete_Class::class, $post->meta->$key, "meta->$key");
            $this->assertInstanceOf(__PHP_Incomplete_Class::class, $post->$key, "attribute $key");
            $this->assertInstanceOf(__PHP_Incomplete_Class::class, $post->getMeta($key), "getMeta($key)");
        }

        foreach ([$post->meta->pb_list, $post->pb_list, $post->getMeta('pb_list')] as $list) {
            $this->assertIsArray($list);
            $this->assertInstanceOf(__PHP_Incomplete_Class::class, $list[0]);
            $this->assertSame('x', $list[1]);
        }

        unset($list);
        $this->assertFalse(WakeupProbe::$touched);
    }

    /**
     * Strings WordPress 7.1 recorded (wp71.json) as not serialized, or whose
     * serialized shape does not decode, come back exactly as stored.
     *
     * @return array<string, array{string}>
     */
    public static function malformedProvider(): array
    {
        return [
            'truncated array' => ['a:1:{'],
            'array missing a value' => ['a:1:{s:3:"key";}'],
            'string with wrong length' => ['s:5:"abc";'],
            'bare bool prefix' => ['b:'],
            'legacy pipe format' => ['_field|||0|value'],
            'int without semicolon' => ['i:12'],
            'null with trailing text' => ['N;x'],
            'object without body' => ['O:3:"Foo"'],
        ];
    }

    /**
     * @group TC-037
     *
     * @dataProvider malformedProvider
     */
    #[Group('TC-037')]
    #[DataProvider('malformedProvider')]
    public function test_malformed_serialized_values_return_raw(string $value): void
    {
        $this->store('pb_bad', $value);
        $post = $this->post();

        $errors = [];
        set_error_handler(static function (int $no, string $message) use (&$errors): bool {
            $errors[] = $message;

            return true;
        }, E_NOTICE | E_WARNING | E_DEPRECATED | E_USER_NOTICE | E_USER_WARNING | E_USER_DEPRECATED);

        try {
            $viaMeta = $post->meta->pb_bad;
            $viaAttribute = $post->pb_bad;
            $viaGetMeta = $post->getMeta('pb_bad');
        } finally {
            restore_error_handler();
        }

        $this->assertSame([], $errors);
        $this->assertSame($value, $viaMeta);
        $this->assertSame($value, $viaAttribute);
        $this->assertSame($value, $viaGetMeta);
    }
}
