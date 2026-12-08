<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use LogicException;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Meta\UserMeta;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class UserRoleWritesTest extends TestCase
{
    private const LEVELS = [
        'level_0' => true, 'level_1' => true, 'level_2' => true, 'level_3' => true,
        'level_4' => true, 'level_5' => true, 'level_6' => true, 'level_7' => true,
    ];

    private Capsule $capsule;

    private Connection $connection;

    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());
        $this->connection = $this->capsule->getConnection('wordpress');

        $roles = [
            'editor' => ['name' => 'Editor', 'capabilities' => ['read' => true, 'edit_posts' => true, 'edit_others_posts' => true] + self::LEVELS],
            'author' => ['name' => 'Author', 'capabilities' => ['read' => true, 'edit_posts' => true, 'publish_posts' => true, 'level_2' => true, 'level_1' => true, 'level_0' => true]],
            'subscriber' => ['name' => 'Subscriber', 'capabilities' => ['read' => true, 'level_0' => true]],
            'no_level' => ['name' => 'No level', 'capabilities' => ['read' => true]],
            'denied_level' => ['name' => 'Denied level', 'capabilities' => ['read' => true, 'level_9' => false]],
            'level_nine' => ['name' => 'Level nine', 'capabilities' => ['read' => true, 'level_9' => true, 'level_4' => true]],
        ];
        $this->connection->table('options')->insert(['option_name' => 'wp_user_roles', 'option_value' => serialize($roles)]);
    }

    protected function tearDown(): void
    {
        UserMeta::flushEventListeners();
        Database::reset();
        parent::tearDown();
    }

    /**
     * A user with a capabilities row (the raw meta_value, or none) and a
     * user_level row.
     */
    private function user(int $id, ?string $capabilities, string $level = '0'): User
    {
        $this->connection->table('users')->insert(['ID' => $id, 'user_login' => 'user'.$id]);

        if ($capabilities !== null) {
            $this->connection->table('usermeta')->insert(['user_id' => $id, 'meta_key' => 'wp_capabilities', 'meta_value' => $capabilities]);
        }

        $this->connection->table('usermeta')->insert(['user_id' => $id, 'meta_key' => 'wp_user_level', 'meta_value' => $level]);

        return User::findOrFail($id);
    }

    /**
     * Every stored value of a usermeta key for the user, lowest id first.
     *
     * @return list<string>
     */
    private function stored(int $id, string $key): array
    {
        /** @var list<string> $values */
        $values = $this->connection->table('usermeta')
            ->where('user_id', $id)
            ->where('meta_key', $key)
            ->orderBy('umeta_id')
            ->pluck('meta_value')
            ->all();

        return $values;
    }

    /**
     * @group TC-054
     */
    #[Group('TC-054')]
    public function test_assign_role_writes_serialized_true_and_user_level(): void
    {
        $user = $this->user(1, 'a:1:{s:10:"subscriber";b:1;}');

        $this->assertSame($user, $user->assignRole('author'));

        $this->assertSame(['a:2:{s:10:"subscriber";b:1;s:6:"author";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['2'], $this->stored(1, 'wp_user_level'));
        $this->assertSame(['subscriber', 'author'], $user->roles());
        $this->assertTrue($user->hasCapability('publish_posts'));
    }

    /**
     * @group TC-054
     */
    #[Group('TC-054')]
    public function test_remove_role_unsets_and_recomputes_user_level(): void
    {
        $user = $this->user(1, 'a:2:{s:6:"editor";b:1;s:6:"author";b:1;}', '7');

        $this->assertSame($user, $user->removeRole('editor'));

        $this->assertSame(['a:1:{s:6:"author";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['2'], $this->stored(1, 'wp_user_level'));
        $this->assertSame(['author'], $user->roles());
        $this->assertFalse($user->hasCapability('edit_others_posts'));
    }

    public function test_remove_last_role_writes_empty_array_and_level_zero(): void
    {
        $user = $this->user(1, 'a:1:{s:6:"author";b:1;}', '2');

        $user->removeRole('author');

        $this->assertSame(['a:0:{}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['0'], $this->stored(1, 'wp_user_level'));
    }

    /**
     * @group TC-054
     */
    #[Group('TC-054')]
    public function test_user_level_counts_the_user_own_level_grant(): void
    {
        $user = $this->user(1, 'a:2:{s:10:"subscriber";b:1;s:7:"level_8";b:1;}', '8');

        $user->assignRole('author');

        $this->assertSame(['a:3:{s:10:"subscriber";b:1;s:7:"level_8";b:1;s:6:"author";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['8'], $this->stored(1, 'wp_user_level'));
    }

    public function test_user_level_respects_the_user_own_level_deny(): void
    {
        $user = $this->user(1, 'a:1:{s:7:"level_9";b:0;}');

        $user->assignRole('level_nine');

        $this->assertSame(['4'], $this->stored(1, 'wp_user_level'));
        $this->assertFalse($user->hasCapability('level_9'));
    }

    public function test_user_level_keeps_the_user_own_level_after_a_role_is_removed(): void
    {
        $user = $this->user(1, 'a:2:{s:6:"author";b:1;s:7:"level_5";b:1;}', '5');

        $user->removeRole('author');

        $this->assertSame(['5'], $this->stored(1, 'wp_user_level'));
    }

    public function test_user_level_ignores_roles_without_granted_levels(): void
    {
        $user = $this->user(1, 'a:0:{}');

        $user->assignRole('no_level')->assignRole('denied_level');

        $this->assertSame(['a:2:{s:8:"no_level";b:1;s:12:"denied_level";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['0'], $this->stored(1, 'wp_user_level'));
    }

    public function test_assign_unknown_role_throws(): void
    {
        $user = $this->user(1, 'a:1:{s:10:"subscriber";b:1;}');

        try {
            $user->assignRole('pb_gone');
            $this->fail('An unknown role was assigned.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('pb_gone', $e->getMessage());
        }

        $this->assertSame(['a:1:{s:10:"subscriber";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['0'], $this->stored(1, 'wp_user_level'));
    }

    public function test_remove_held_role_whose_definition_was_deleted(): void
    {
        $user = $this->user(1, 'a:2:{s:7:"pb_gone";b:1;s:6:"author";b:1;}', '5');

        $this->assertSame($user, $user->removeRole('pb_gone'));

        $this->assertSame(['a:1:{s:6:"author";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['2'], $this->stored(1, 'wp_user_level'));
    }

    public function test_remove_role_neither_held_nor_defined_keeps_capabilities(): void
    {
        $user = $this->user(1, 'a:2:{s:7:"pb_gone";b:0;s:6:"author";b:1;}', '5');

        $user->removeRole('pb_gone')->removeRole('never_defined');

        $this->assertSame(['a:2:{s:7:"pb_gone";b:0;s:6:"author";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['2'], $this->stored(1, 'wp_user_level'));
    }

    public function test_remove_role_from_user_without_capabilities_row_inserts_none(): void
    {
        $user = $this->user(1, null, '3');

        $user->removeRole('author');

        $this->assertSame([], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['0'], $this->stored(1, 'wp_user_level'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function cancelledSaves(): array
    {
        return [
            'capabilities update' => ['wp_capabilities', 'a:1:{s:10:"subscriber";b:1;}'],
            'capabilities insert' => ['wp_capabilities', ''],
            'user_level update' => ['wp_user_level', 'a:1:{s:10:"subscriber";b:1;}'],
        ];
    }

    /**
     * @dataProvider cancelledSaves
     */
    #[DataProvider('cancelledSaves')]
    public function test_cancelled_meta_save_rolls_the_role_write_back(string $cancelledKey, string $capabilities): void
    {
        $user = $this->user(1, $capabilities === '' ? null : $capabilities, '9');
        UserMeta::saving(static fn (UserMeta $meta): ?bool => $meta->meta_key === $cancelledKey ? false : null);

        $thrown = null;

        try {
            $user->assignRole('author');
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'A cancelled save was not reported.');
        $this->assertStringNotContainsString('author', $thrown->getMessage());

        $this->assertSame($capabilities === '' ? [] : [$capabilities], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['9'], $this->stored(1, 'wp_user_level'));
    }

    public function test_role_writes_need_a_saved_user(): void
    {
        $this->expectException(LogicException::class);

        (new User)->assignRole('author');
    }

    public function test_assign_held_role_is_idempotent(): void
    {
        $user = $this->user(1, 'a:2:{s:6:"editor";b:1;s:6:"author";b:1;}', '3');

        $user->assignRole('editor');

        $this->assertSame(['a:2:{s:6:"editor";b:1;s:6:"author";b:1;}'], $this->stored(1, 'wp_capabilities'));
        // The level is still rewritten from the roles held.
        $this->assertSame(['7'], $this->stored(1, 'wp_user_level'));
    }

    public function test_remove_role_not_held_keeps_capabilities(): void
    {
        $user = $this->user(1, 'a:2:{s:10:"subscriber";b:1;s:6:"author";b:0;}', '5');

        $user->removeRole('author');

        $this->assertSame(['a:2:{s:10:"subscriber";b:1;s:6:"author";b:0;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['0'], $this->stored(1, 'wp_user_level'));
    }

    public function test_assign_role_turns_a_false_entry_true_in_place(): void
    {
        $user = $this->user(1, 'a:2:{s:6:"author";b:0;s:10:"subscriber";b:1;}');

        $user->assignRole('author');

        $this->assertSame(['a:2:{s:6:"author";b:1;s:10:"subscriber";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['2'], $this->stored(1, 'wp_user_level'));
    }

    public function test_assign_role_updates_lowest_capabilities_row(): void
    {
        $user = $this->user(1, 'a:1:{s:10:"subscriber";b:1;}');
        $this->connection->table('usermeta')->insert(['user_id' => 1, 'meta_key' => 'wp_capabilities', 'meta_value' => 'a:1:{s:6:"editor";b:1;}']);

        $user->assignRole('author');

        $this->assertSame(
            ['a:2:{s:10:"subscriber";b:1;s:6:"author";b:1;}', 'a:1:{s:6:"editor";b:1;}'],
            $this->stored(1, 'wp_capabilities')
        );
        $this->assertSame(['2'], $this->stored(1, 'wp_user_level'));
    }

    public function test_assign_role_creates_missing_capabilities_row(): void
    {
        $user = $this->user(1, null);
        $this->connection->table('usermeta')->where('meta_key', 'wp_user_level')->delete();

        $user->assignRole('author');

        $this->assertSame(['a:1:{s:6:"author";b:1;}'], $this->stored(1, 'wp_capabilities'));
        $this->assertSame(['2'], $this->stored(1, 'wp_user_level'));
    }

    public function test_assign_role_replaces_a_malformed_capabilities_value(): void
    {
        $user = $this->user(1, 'not serialized');

        $user->assignRole('author');

        $this->assertSame(['a:1:{s:6:"author";b:1;}'], $this->stored(1, 'wp_capabilities'));
    }

    public function test_role_writes_keep_user_own_caps(): void
    {
        $user = $this->user(1, 'a:3:{s:10:"subscriber";b:1;s:13:"pb_custom_cap";b:1;s:4:"read";b:0;}');

        $user->assignRole('author');

        $this->assertSame(
            ['a:4:{s:10:"subscriber";b:1;s:13:"pb_custom_cap";b:1;s:4:"read";b:0;s:6:"author";b:1;}'],
            $this->stored(1, 'wp_capabilities')
        );

        $user->removeRole('subscriber');

        $this->assertSame(
            ['a:3:{s:13:"pb_custom_cap";b:1;s:4:"read";b:0;s:6:"author";b:1;}'],
            $this->stored(1, 'wp_capabilities')
        );
        $this->assertSame(['2'], $this->stored(1, 'wp_user_level'));
        $this->assertFalse($user->hasCapability('read'));
    }

    public function test_role_writes_use_the_model_connection_and_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $pdo = $this->capsule->getConnection('second')->getPdo();
        WordPressSchema::create($pdo, 'shop_');
        $roles = serialize(['author' => ['name' => 'Author', 'capabilities' => ['level_2' => true]]]);
        $pdo->prepare("INSERT INTO shop_options (option_name, option_value) VALUES ('shop_user_roles', ?)")->execute([$roles]);
        $pdo->exec("INSERT INTO shop_users (ID, user_login) VALUES (1, 'user1')");

        /** @var User $user */
        $user = (new User)->setConnection('second')->setTablePrefix('shop_')->newQuery()->findOrFail(1);
        $user->assignRole('author');

        $this->assertSame(
            [['shop_capabilities', 'a:1:{s:6:"author";b:1;}'], ['shop_user_level', '2']],
            $pdo->query('SELECT meta_key, meta_value FROM shop_usermeta ORDER BY umeta_id')->fetchAll(PDO::FETCH_NUM)
        );
        $this->assertSame(0, $this->connection->table('usermeta')->count());
    }
}
