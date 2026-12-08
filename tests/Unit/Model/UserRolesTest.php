<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class UserRolesTest extends TestCase
{
    private const ROLES = [
        'administrator' => ['name' => 'Administrator', 'capabilities' => ['read' => true, 'edit_posts' => true, 'manage_options' => true, 'level_10' => true]],
        'editor' => ['name' => 'Editor', 'capabilities' => ['read' => true, 'edit_posts' => true, 'edit_others_posts' => true, 'level_7' => true]],
        'author' => ['name' => 'Author', 'capabilities' => ['read' => true, 'edit_posts' => true, 'publish_posts' => true, 'level_2' => true]],
        'subscriber' => ['name' => 'Subscriber', 'capabilities' => ['read' => true, 'level_0' => true]],
        'grants' => ['name' => 'Grants', 'capabilities' => ['contested' => true]],
        'denies' => ['name' => 'Denies', 'capabilities' => ['contested' => false]],
        'shop_manager' => ['name' => 'Shop manager', 'capabilities' => ['manage_shop' => true]],
        'shopXmanager' => ['name' => 'Look-alike', 'capabilities' => ['look_alike' => true]],
        'senior_editor' => ['name' => 'Senior editor', 'capabilities' => ['read' => true]],
        'Editor' => ['name' => 'Capital editor', 'capabilities' => ['read' => true]],
        '100%' => ['name' => 'Percent', 'capabilities' => ['read' => true]],
        'a\\b!c' => ['name' => 'Backslash', 'capabilities' => ['read' => true]],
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
        $this->connection->table('options')->insert(['option_name' => 'wp_user_roles', 'option_value' => serialize(self::ROLES)]);
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    /**
     * @param  array<array-key, mixed>|string  $capabilities  an array to serialize, or the raw meta_value
     */
    private function user(int $id, array|string $capabilities): void
    {
        $this->connection->table('users')->insert(['ID' => $id, 'user_login' => 'user'.$id]);
        $this->connection->table('usermeta')->insert([
            'user_id' => $id,
            'meta_key' => 'wp_capabilities',
            'meta_value' => is_string($capabilities) ? $capabilities : serialize($capabilities),
        ]);
    }

    /**
     * @param  string|array<int, string>  $roles
     * @return list<string>
     */
    private function loginsWithRole(string|array $roles): array
    {
        /** @var list<string> $logins */
        $logins = User::query()->role($roles)->orderBy('ID')->pluck('user_login')->all();

        return $logins;
    }

    /**
     * @group TC-052
     */
    #[Group('TC-052')]
    public function test_roles_from_capabilities_meta(): void
    {
        $this->user(1, ['editor' => true]);
        $user = User::findOrFail(1);

        $this->assertSame(['editor'], $user->roles());
        $this->assertTrue($user->hasRole('editor'));
        $this->assertTrue($user->hasRole('author', 'editor'));
        $this->assertFalse($user->hasRole('author'));
        $this->assertFalse($user->hasRole());
    }

    public function test_roles_keep_stored_order_and_skip_false_entries(): void
    {
        $this->user(1, ['author' => true, 'subscriber' => false, 'editor' => true]);

        $this->assertSame(['author', 'editor'], User::findOrFail(1)->roles());
        $this->assertFalse(User::findOrFail(1)->hasRole('subscriber'));
    }

    /**
     * @group TC-053
     */
    #[Group('TC-053')]
    public function test_capabilities_merge_role_and_user_caps(): void
    {
        $this->user(1, ['editor' => true, 'custom_cap' => true]);
        $user = User::findOrFail(1);

        $this->assertTrue($user->hasCapability('edit_posts'));
        $this->assertTrue($user->hasCapability('custom_cap'));
        $this->assertTrue($user->hasCapability('editor'));
        $this->assertTrue($user->hasCapability('level_7'));
        $this->assertFalse($user->hasCapability('manage_options'));
        $this->assertFalse($user->hasCapability('publish_posts'));
        $this->assertSame(
            ['read' => true, 'edit_posts' => true, 'edit_others_posts' => true, 'level_7' => true, 'editor' => true, 'custom_cap' => true],
            $user->capabilities()
        );
    }

    public function test_user_level_deny_overrides_role_grant(): void
    {
        $this->user(1, 'a:3:{s:10:"subscriber";b:1;s:13:"pb_custom_cap";b:1;s:4:"read";b:0;}');
        $user = User::findOrFail(1);

        $this->assertFalse($user->hasCapability('read'));
        $this->assertTrue($user->hasCapability('pb_custom_cap'));
        $this->assertTrue($user->hasCapability('subscriber'));
        $this->assertTrue($user->hasCapability('level_0'));
        $this->assertSame(['subscriber'], $user->roles());
    }

    public function test_later_role_overrides_earlier(): void
    {
        $this->user(1, ['grants' => true, 'denies' => true]);
        $this->user(2, ['denies' => true, 'grants' => true]);

        $this->assertFalse(User::findOrFail(1)->hasCapability('contested'));
        $this->assertTrue(User::findOrFail(2)->hasCapability('contested'));
    }

    public function test_two_role_names_are_both_caps(): void
    {
        $this->user(1, ['editor' => true, 'author' => true]);
        $user = User::findOrFail(1);

        $this->assertTrue($user->hasCapability('editor'));
        $this->assertTrue($user->hasCapability('author'));
        $this->assertTrue($user->hasCapability('publish_posts'));
        $this->assertSame(['editor', 'author'], $user->roles());
    }

    public function test_undefined_held_role_is_not_a_role_but_is_a_cap(): void
    {
        $this->user(1, 'a:1:{s:7:"pb_gone";b:1;}');
        $user = User::findOrFail(1);

        $this->assertSame([], $user->roles());
        $this->assertFalse($user->hasRole('pb_gone'));
        $this->assertTrue($user->hasCapability('pb_gone'));
        $this->assertFalse($user->hasCapability('read'));
        $this->assertFalse($user->hasCapability('pb_gone_cap'));
    }

    public function test_missing_or_corrupt_roles_option_denies_role_caps(): void
    {
        $this->user(1, ['editor' => true, 'own_cap' => true]);

        foreach ([null, 'not serialized', 'a:1:{broken', serialize('a string'), 'O:8:"stdClass":1:{s:6:"editor";a:0:{}}'] as $option) {
            $this->connection->table('options')->where('option_name', 'wp_user_roles')->delete();

            if ($option !== null) {
                $this->connection->table('options')->insert(['option_name' => 'wp_user_roles', 'option_value' => $option]);
            }

            $user = User::findOrFail(1);
            $label = var_export($option, true);

            $this->assertSame([], $user->roleDefinitions(), $label);
            $this->assertSame([], $user->roles(), $label);
            $this->assertFalse($user->hasCapability('edit_posts'), $label);
            $this->assertFalse($user->hasCapability('read'), $label);
            $this->assertTrue($user->hasCapability('own_cap'), $label);
            $this->assertTrue($user->hasCapability('editor'), $label);
        }
    }

    public function test_malformed_role_entries_grant_nothing(): void
    {
        $this->connection->table('options')->where('option_name', 'wp_user_roles')->update(['option_value' => serialize([
            'editor' => ['name' => 'Editor', 'capabilities' => ['edit_posts' => true, 'odd' => 'yes', 'zero' => 0, 'arr' => [true], 'nul' => null]],
            'broken' => 'not an array',
            'nocaps' => ['name' => 'No caps'],
        ])]);
        $this->user(1, ['editor' => true, 'broken' => true, 'nocaps' => true]);
        $user = User::findOrFail(1);

        $this->assertSame(['editor', 'nocaps'], $user->roles());
        $this->assertSame(
            ['editor' => ['name' => 'Editor', 'capabilities' => ['edit_posts' => true, 'odd' => true, 'zero' => false, 'arr' => false, 'nul' => false]],
                'nocaps' => ['name' => 'No caps', 'capabilities' => []]],
            $user->roleDefinitions()
        );
        $this->assertTrue($user->hasCapability('edit_posts'));
        $this->assertFalse($user->hasCapability('arr'));
        $this->assertFalse($user->hasCapability('zero'));
        $this->assertTrue($user->hasCapability('broken'));
    }

    public function test_role_definition_without_a_name_is_not_a_role(): void
    {
        $this->connection->table('options')->where('option_name', 'wp_user_roles')->update(['option_value' => serialize([
            'noname' => ['capabilities' => ['x' => true]],
            'nullname' => ['name' => null, 'capabilities' => ['y' => true]],
        ])]);
        $this->user(1, ['noname' => true, 'nullname' => true]);
        $user = User::findOrFail(1);

        $this->assertFalse($user->hasCapability('x'));
        $this->assertFalse($user->hasCapability('y'));
        $this->assertNotContains('noname', $user->roles());
        $this->assertNotContains('nullname', $user->roles());
        $this->assertFalse($user->hasRole('noname'));
        $this->assertFalse($user->hasRole('nullname'));
        $this->assertTrue($user->hasCapability('noname'));
        $this->assertTrue($user->hasCapability('nullname'));
        $this->assertSame([], $user->roleDefinitions());
    }

    public function test_role_definitions_are_memoized_per_instance(): void
    {
        $this->user(1, ['editor' => true]);
        $user = User::findOrFail(1);
        $user->roleDefinitions();
        $this->connection->enableQueryLog();

        $user->roleDefinitions();
        $user->hasCapability('edit_posts');
        $user->roles();

        $this->assertSame([], array_filter(
            $this->connection->getQueryLog(),
            static fn (array $query): bool => str_contains((string) $query['query'], 'options')
        ));
    }

    public function test_role_definitions_follow_a_table_prefix_change(): void
    {
        WordPressSchema::create($this->connection->getPdo(), 'wp_2_');
        $this->connection->getPdo()->prepare('INSERT INTO wp_2_options (option_name, option_value) VALUES (?, ?)')->execute([
            'wp_2_user_roles',
            serialize(['editor' => ['name' => 'Site editor', 'capabilities' => ['site_cap' => true]]]),
        ]);
        $this->user(1, ['editor' => true]);
        $user = User::findOrFail(1);

        $this->assertTrue($user->hasCapability('edit_posts'));
        $this->assertSame(self::ROLES['editor'], $user->roleDefinitions()['editor']);

        $user->setTablePrefix('wp_2_');

        $this->assertSame(['editor' => ['name' => 'Site editor', 'capabilities' => ['site_cap' => true]]], $user->roleDefinitions());

        $user->setTablePrefix(null);

        $this->assertSame(self::ROLES['editor'], $user->roleDefinitions()['editor']);
    }

    public function test_capabilities_meta_with_object_is_not_instantiated(): void
    {
        $this->user(1, 'O:8:"stdClass":2:{s:6:"editor";b:1;s:4:"read";b:1;}');
        $this->user(2, 'a:3:{s:6:"editor";b:1;s:3:"obj";O:8:"stdClass":0:{}s:3:"str";s:3:"yes";}');

        $object = User::findOrFail(1);
        $this->assertSame([], $object->capabilities());
        $this->assertSame([], $object->roles());
        $this->assertFalse($object->hasCapability('read'));

        $mixed = User::findOrFail(2);
        $this->assertSame(['editor'], $mixed->roles());
        $this->assertFalse($mixed->hasCapability('obj'));
        $this->assertTrue($mixed->hasCapability('str'));
        foreach ($mixed->capabilities() as $granted) {
            $this->assertIsBool($granted);
        }
    }

    public function test_corrupt_or_missing_capabilities_meta_has_no_roles_or_caps(): void
    {
        $this->user(1, 'a:1:{broken');
        $this->connection->table('users')->insert(['ID' => 2, 'user_login' => 'user2']);

        foreach ([1, 2] as $id) {
            $user = User::findOrFail($id);
            $this->assertSame([], $user->roles());
            $this->assertSame([], $user->capabilities());
            $this->assertFalse($user->hasCapability('read'));
        }
    }

    public function test_duplicate_capabilities_rows_use_lowest_id(): void
    {
        $this->connection->table('users')->insert(['ID' => 1, 'user_login' => 'user1']);
        $this->connection->table('usermeta')->insert([
            ['umeta_id' => 9, 'user_id' => 1, 'meta_key' => 'wp_capabilities', 'meta_value' => serialize(['administrator' => true])],
            ['umeta_id' => 4, 'user_id' => 1, 'meta_key' => 'wp_capabilities', 'meta_value' => serialize(['subscriber' => true])],
        ]);
        $user = User::findOrFail(1);

        $this->assertSame(['subscriber'], $user->roles());
        $this->assertFalse($user->hasCapability('manage_options'));
    }

    public function test_role_scope_single_and_list(): void
    {
        $this->user(1, ['editor' => true]);
        $this->user(2, ['author' => true]);
        $this->user(3, ['subscriber' => true, 'editor' => false]);
        $this->user(4, ['author' => true, 'editor' => true]);
        $this->connection->table('users')->insert(['ID' => 5, 'user_login' => 'user5']);
        $this->connection->table('usermeta')->insert(['user_id' => 5, 'meta_key' => 'other_key', 'meta_value' => serialize(['editor' => true])]);

        $this->assertSame(['user1', 'user4'], $this->loginsWithRole('editor'));
        $this->assertSame(['user1', 'user2', 'user4'], $this->loginsWithRole(['editor', 'author']));
        $this->assertSame(['user3'], $this->loginsWithRole(['subscriber']));
        $this->assertSame([], $this->loginsWithRole([]));
        $this->assertSame(['user2', 'user4'], User::query()->where('ID', '>', 1)->role(['editor', 'author'])->orderBy('ID')->pluck('user_login')->all());
    }

    public function test_role_scope_rejects_non_string_roles(): void
    {
        $this->expectException(InvalidArgumentException::class);

        User::query()->role(['editor', 5]);
    }

    public function test_role_scope_escapes_like_wildcards(): void
    {
        $this->user(1, ['shopXmanager' => true]);
        $this->user(2, ['shop_manager' => true]);
        $this->user(3, ['1000' => true]);
        $this->user(4, ['100%' => true]);
        $this->user(5, ['a\\b!c' => true]);
        $this->user(6, ['aXb!c' => true]);

        $this->assertSame(['user2'], $this->loginsWithRole('shop_manager'));
        $this->assertSame(['user4'], $this->loginsWithRole('100%'));
        $this->assertSame(['user5'], $this->loginsWithRole('a\\b!c'));
        $this->assertSame([], $this->loginsWithRole('%'));
        $this->assertSame([], $this->loginsWithRole('_'));
    }

    public function test_role_scope_does_not_match_longer_names(): void
    {
        $this->user(1, ['senior_editor' => true]);
        $this->user(2, ['editors' => true]);
        $this->user(3, ['Editor' => true]);
        $this->user(4, ['editor' => true]);

        $this->assertSame(['user4'], $this->loginsWithRole('editor'));
        $this->assertSame(['user3'], $this->loginsWithRole('Editor'));
    }

    public function test_second_site_prefix_reads_wp_2_capabilities_and_wp_2_user_roles(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:'], 'second');
        $second = $this->capsule->getConnection('second');
        WordPressSchema::create($second->getPdo(), 'wp_2_');
        $pdo = $second->getPdo();
        $pdo->exec("INSERT INTO wp_2_users (ID, user_login) VALUES (1, 'site2user')");
        $statement = $pdo->prepare('INSERT INTO wp_2_usermeta (user_id, meta_key, meta_value) VALUES (1, ?, ?)');
        $statement->execute(['wp_capabilities', serialize(['administrator' => true])]);
        $statement->execute(['wp_2_capabilities', serialize(['site_role' => true])]);
        $pdo->prepare('INSERT INTO wp_2_options (option_name, option_value) VALUES (?, ?)')->execute([
            'wp_2_user_roles',
            serialize(['site_role' => ['name' => 'Site role', 'capabilities' => ['site_cap' => true]]]),
        ]);
        $pdo->prepare('INSERT INTO wp_2_options (option_name, option_value) VALUES (?, ?)')->execute(['wp_user_roles', serialize(self::ROLES)]);

        $model = (new User)->setConnection('second')->setTablePrefix('wp_2_');
        $user = $model->newQuery()->findOrFail(1);

        $this->assertSame(['site_role'], $user->roles());
        $this->assertTrue($user->hasCapability('site_cap'));
        $this->assertFalse($user->hasCapability('manage_options'));
        $this->assertSame(['site_role' => ['name' => 'Site role', 'capabilities' => ['site_cap' => true]]], $user->roleDefinitions());
        $this->assertSame(['site2user'], $model->newQuery()->role('site_role')->pluck('user_login')->all());
        $this->assertSame([], $model->newQuery()->role('administrator')->pluck('user_login')->all());
    }
}
