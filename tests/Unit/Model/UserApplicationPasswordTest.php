<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\FastHash;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Model\Meta\UserMeta;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\HashVectors;
use Stallyons\PressBridge\Tests\Support\Models\ProbedApplicationPasswordUser;
use Stallyons\PressBridge\Tests\Support\WakeupProbe;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Application passwords stored in usermeta "_application_passwords".
 *
 * @group TC-074
 * @group TC-075
 * @group TC-076
 */
#[Group('TC-074')]
#[Group('TC-075')]
#[Group('TC-076')]
class UserApplicationPasswordTest extends TestCase
{
    private const KEY = '_application_passwords';

    private const PLAIN = 'PBfixtureAppPassword0001';

    private const GENERIC = '$generic$JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA7';

    private const IP = '203.0.113.9';

    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        HashFormat::flush();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());

        $this->connection()->table('users')->insert(['ID' => 7, 'user_login' => 'editor1', 'user_email' => 'editor1@example.com']);
    }

    protected function tearDown(): void
    {
        $container = Container::getInstance();

        if ($container->bound('config')) {
            $container->forgetInstance('config');
            unset($container['config']);
        }

        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    private function connection(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    private function recording(bool $on): void
    {
        Container::getInstance()->instance('config', new Repository([
            'pressbridge' => ['auth' => ['application_passwords' => ['update_last_used' => $on]]],
        ]));
    }

    /**
     * @return array<string, mixed>
     */
    private function item(string $hash, string $uuid = '0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c', ?int $lastUsed = null, ?string $lastIp = null): array
    {
        return [
            'uuid' => $uuid,
            'app_id' => '',
            'name' => 'Item '.$uuid,
            'password' => $hash,
            'created' => 1700000000,
            'last_used' => $lastUsed,
            'last_ip' => $lastIp,
        ];
    }

    private function store(string $value, int $userId = 7): int
    {
        return (int) $this->connection()->table('usermeta')->insertGetId([
            'user_id' => $userId, 'meta_key' => self::KEY, 'meta_value' => $value,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function storeItems(array $items): int
    {
        return $this->store(serialize($items));
    }

    private function storedValue(int $id): string
    {
        return (string) $this->connection()->table('usermeta')->where('umeta_id', $id)->value('meta_value');
    }

    /**
     * @return array<string, array{string, string, bool, string}>
     */
    public static function vectors(): array
    {
        $cases = [];

        foreach (HashVectors::applicationPasswords() as $name => $vector) {
            $cases[$name] = [$vector['plain'], $vector['hash'], $vector['accepts'], $vector['label']];
        }

        return $cases;
    }

    /**
     * The checker strips separators first, so the spaced vector (which
     * WordPress's own hash check refuses before stripping) matches here.
     *
     * @dataProvider vectors
     */
    #[DataProvider('vectors')]
    public function test_each_vector_is_checked_like_wordpress(string $plain, string $hash, bool $accepts, string $label): void
    {
        $this->storeItems([$this->item($hash)]);
        $expected = $accepts || $label === 'app-password-spaced';

        $matched = User::findOrFail(7)->checkApplicationPassword($plain);

        if (! $expected) {
            $this->assertNull($matched);

            return;
        }

        $this->assertNotNull($matched);
        $this->assertArrayNotHasKey('password', $matched);
        $this->assertSame('0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c', $matched['uuid']);
        $this->assertSame(['uuid', 'app_id', 'name', 'created', 'last_used', 'last_ip'], array_keys($matched));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function groupedInput(): array
    {
        return [
            'spaces' => ['PBfi xtur eApp Pass word 0001', true],
            'dashes' => ['PBfi-xtur-eApp-Pass-word-0001', true],
            'padded' => ['  PBfixtureAppPassword0001 ', true],
            'symbols only' => ['- - -', false],
            'empty' => ['', false],
        ];
    }

    /**
     * @dataProvider groupedInput
     */
    #[DataProvider('groupedInput')]
    public function test_grouped_input_is_stripped_before_checking(string $plain, bool $matches): void
    {
        $this->storeItems([$this->item(self::GENERIC)]);

        $this->assertSame($matches, User::findOrFail(7)->checkApplicationPassword($plain) !== null);
    }

    public function test_an_empty_input_never_matches_an_empty_hash(): void
    {
        $this->storeItems([$this->item(''), $this->item('$generic$')]);

        $this->assertNull(User::findOrFail(7)->checkApplicationPassword('- -'));
    }

    /**
     * @return array<string, array{int}>
     */
    public static function positions(): array
    {
        return ['first' => [0], 'second' => [1], 'third' => [2]];
    }

    /**
     * @dataProvider positions
     */
    #[DataProvider('positions')]
    public function test_the_match_is_found_in_any_position(int $position): void
    {
        $items = [];

        for ($i = 0; $i < 3; $i++) {
            $items[] = $this->item($i === $position ? self::GENERIC : FastHash::hash('other'.$i), 'uuid-'.$i);
        }

        $this->storeItems($items);
        $matched = User::findOrFail(7)->checkApplicationPassword(self::PLAIN);

        $this->assertNotNull($matched);
        $this->assertSame('uuid-'.$position, $matched['uuid']);
    }

    public function test_a_phpass_item_matches_next_to_a_generic_one(): void
    {
        $this->storeItems([
            $this->item(FastHash::hash('other'), 'uuid-a'),
            $this->item('$P$BlwwavRTtoWG9niToaja0QuhI1Euuw0', 'uuid-b'),
        ]);

        $this->assertSame('uuid-b', User::findOrFail(7)->checkApplicationPassword(self::PLAIN)['uuid'] ?? null);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function corruptMeta(): array
    {
        return [
            'plain string' => ['not serialized'],
            'empty' => [''],
            'serialized string' => [serialize('text')],
            'serialized integer' => [serialize(5)],
            'list of non-arrays' => [serialize(['x', 5, null, true])],
            'item without password' => [serialize([['uuid' => 'u', 'name' => 'n']])],
            'password not a string' => [serialize([['uuid' => 'u', 'password' => ['x']]])],
            'object payload' => ['O:8:"stdClass":1:{s:8:"password";s:49:"'.self::GENERIC.'";}'],
            'list of objects' => ['a:1:{i:0;O:8:"stdClass":1:{s:8:"password";s:49:"'.self::GENERIC.'";}}'],
            'broken serialization' => ['a:1:{i:0;a:1:{s:8:"password";s:49:"'.self::GENERIC.'";}'],
            'unknown hash format' => [serialize([['uuid' => 'u', 'password' => '$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz012']])],
        ];
    }

    /**
     * @dataProvider corruptMeta
     */
    #[DataProvider('corruptMeta')]
    public function test_corrupt_meta_is_no_match(string $stored): void
    {
        $this->store($stored);
        $user = User::findOrFail(7);

        $this->assertNull($user->checkApplicationPassword(self::PLAIN));
        $this->assertIsArray($user->applicationPasswords());
    }

    public function test_a_user_without_application_passwords_has_none(): void
    {
        $user = User::findOrFail(7);

        $this->assertSame([], $user->applicationPasswords());
        $this->assertNull($user->checkApplicationPassword(self::PLAIN));
    }

    public function test_another_users_items_are_not_used(): void
    {
        $this->connection()->table('users')->insert(['ID' => 8, 'user_login' => 'other']);
        $this->store(serialize([$this->item(self::GENERIC)]), 8);

        $this->assertNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN));
        $this->assertNotNull(User::findOrFail(8)->checkApplicationPassword(self::PLAIN));
    }

    public function test_the_lowest_meta_row_is_used(): void
    {
        $this->storeItems([$this->item(FastHash::hash('firstRow'), 'uuid-first')]);
        $this->storeItems([$this->item(self::GENERIC, 'uuid-second')]);
        $user = User::findOrFail(7);

        $this->assertNull($user->checkApplicationPassword(self::PLAIN));
        $this->assertSame('uuid-first', $user->checkApplicationPassword('firstRow')['uuid'] ?? null);
        $this->assertSame(['uuid-first'], array_column($user->applicationPasswords(), 'uuid'));
    }

    public function test_listing_never_shows_a_hash(): void
    {
        $this->storeItems([$this->item(self::GENERIC, 'uuid-a'), $this->item('$P$BlwwavRTtoWG9niToaja0QuhI1Euuw0', 'uuid-b', 1700000500, '198.51.100.1')]);

        $listed = User::findOrFail(7)->applicationPasswords();

        $this->assertSame(['uuid-a', 'uuid-b'], array_column($listed, 'uuid'));

        foreach ($listed as $item) {
            $this->assertArrayNotHasKey('password', $item);
            $this->assertSame(['uuid', 'app_id', 'name', 'created', 'last_used', 'last_ip'], array_keys($item));
        }

        $this->assertSame(1700000500, $listed[1]['last_used']);
        $this->assertSame('198.51.100.1', $listed[1]['last_ip']);
        $this->assertStringNotContainsString('$generic$', serialize($listed));
        $this->assertStringNotContainsString('$P$', serialize($listed));
    }

    public function test_recording_is_off_by_default(): void
    {
        $id = $this->storeItems([$this->item(self::GENERIC)]);
        $before = $this->storedValue($id);

        $this->assertNotNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP));
        $this->assertSame($before, $this->storedValue($id));
    }

    public function test_recording_off_leaves_the_meta_unchanged(): void
    {
        $this->recording(false);
        $id = $this->storeItems([$this->item(self::GENERIC)]);
        $before = $this->storedValue($id);

        $this->assertNotNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP));
        $this->assertSame($before, $this->storedValue($id));
    }

    public function test_recording_on_sets_last_used_and_last_ip_only_on_the_matched_item(): void
    {
        $this->recording(true);
        $other = $this->item(FastHash::hash('other'), 'uuid-other', 1600000000, '198.51.100.7');
        $id = $this->storeItems([$other, $this->item(self::GENERIC, 'uuid-match')]);

        $matched = User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP);
        $this->assertSame('uuid-match', $matched['uuid'] ?? null);

        $stored = unserialize($this->storedValue($id));
        $this->assertIsArray($stored);
        $this->assertSame($other, $stored[0]);

        $expected = $this->item(self::GENERIC, 'uuid-match');
        $this->assertEqualsWithDelta(time(), $stored[1]['last_used'], 5);
        $this->assertIsInt($stored[1]['last_used']);
        $this->assertSame(self::IP, $stored[1]['last_ip']);
        unset($expected['last_used'], $expected['last_ip'], $stored[1]['last_used'], $stored[1]['last_ip']);
        $this->assertSame($expected, $stored[1]);
    }

    public function test_recording_needs_an_ip(): void
    {
        $this->recording(true);
        $id = $this->storeItems([$this->item(self::GENERIC)]);
        $before = $this->storedValue($id);

        $this->assertNotNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN));
        $this->assertSame($before, $this->storedValue($id));
    }

    public function test_recording_does_not_happen_for_a_wrong_password(): void
    {
        $this->recording(true);
        $id = $this->storeItems([$this->item(self::GENERIC)]);
        $before = $this->storedValue($id);

        $this->assertNull(User::findOrFail(7)->checkApplicationPassword('wrong', self::IP));
        $this->assertSame($before, $this->storedValue($id));
    }

    public function test_a_second_use_within_a_day_writes_nothing(): void
    {
        $this->recording(true);
        $this->storeItems([$this->item(self::GENERIC)]);
        $this->assertNotNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP));

        $user = User::findOrFail(7);
        $this->connection()->enableQueryLog();
        $this->connection()->flushQueryLog();

        $this->assertNotNull($user->checkApplicationPassword(self::PLAIN, '198.51.100.2'));

        foreach ($this->connection()->getQueryLog() as $query) {
            $this->assertStringStartsWith('select', strtolower(ltrim($query['query'])));
        }
    }

    public function test_a_use_after_a_day_writes_again(): void
    {
        $this->recording(true);
        $old = time() - 86401;
        $id = $this->storeItems([$this->item(self::GENERIC, 'uuid-a', $old, '198.51.100.1')]);

        $this->assertNotNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP));

        $stored = unserialize($this->storedValue($id));
        $this->assertIsArray($stored);
        $this->assertEqualsWithDelta(time(), $stored[0]['last_used'], 5);
        $this->assertSame(self::IP, $stored[0]['last_ip']);
    }

    public function test_a_use_just_under_a_day_later_writes_nothing(): void
    {
        $this->recording(true);
        $id = $this->storeItems([$this->item(self::GENERIC, 'uuid-a', time() - 86000, '198.51.100.1')]);
        $before = $this->storedValue($id);

        $this->assertNotNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP));
        $this->assertSame($before, $this->storedValue($id));
    }

    public function test_recording_writes_to_the_lowest_row_only(): void
    {
        $this->recording(true);
        $first = $this->storeItems([$this->item(self::GENERIC, 'uuid-first')]);
        $second = $this->storeItems([$this->item(self::GENERIC, 'uuid-second')]);
        $secondBefore = $this->storedValue($second);

        $this->assertSame('uuid-first', User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP)['uuid'] ?? null);

        $this->assertSame(self::IP, unserialize($this->storedValue($first))[0]['last_ip']);
        $this->assertSame($secondBefore, $this->storedValue($second));
    }

    public function test_a_concurrent_change_wins_over_the_recording(): void
    {
        $this->recording(true);
        $id = $this->storeItems([$this->item(self::GENERIC, 'uuid-match')]);
        $changed = serialize([$this->item(self::GENERIC, 'uuid-match'), $this->item(FastHash::hash('added'), 'uuid-added')]);

        $user = ProbedApplicationPasswordUser::findOrFail(7);
        $user->change = function () use ($id, $changed): void {
            $this->connection()->table('usermeta')->where('umeta_id', $id)->update(['meta_value' => $changed]);
        };

        $matched = $user->checkApplicationPassword(self::PLAIN, self::IP);

        $this->assertSame('uuid-match', $matched['uuid'] ?? null);
        $this->assertSame(1, $user->writes);
        $this->assertSame($changed, $this->storedValue($id));
    }

    public function test_a_failed_write_does_not_throw(): void
    {
        $this->recording(true);
        $id = $this->storeItems([$this->item(self::GENERIC)]);
        $before = $this->storedValue($id);
        $this->connection()->getPdo()->exec("CREATE TRIGGER refuse_meta BEFORE UPDATE ON wp_usermeta BEGIN SELECT RAISE(ABORT, 'refused'); END");

        $this->assertNotNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP));
        $this->assertSame($before, $this->storedValue($id));
    }

    public function test_a_loaded_meta_relation_sees_the_recorded_use(): void
    {
        $this->recording(true);
        $this->storeItems([$this->item(self::GENERIC)]);
        $user = User::findOrFail(7);
        $user->load('meta');

        $this->assertNotNull($user->checkApplicationPassword(self::PLAIN, self::IP));

        $this->assertSame(self::IP, $user->getRawMeta(self::KEY)[0]['last_ip'] ?? null);
    }

    public function test_every_item_is_checked_even_when_the_first_matches(): void
    {
        $this->storeItems([
            $this->item(self::GENERIC, 'uuid-a'),
            $this->item(FastHash::hash('other1'), 'uuid-b'),
            $this->item(FastHash::hash('other2'), 'uuid-c'),
        ]);
        $user = ProbedApplicationPasswordUser::findOrFail(7);

        $this->assertSame('uuid-a', $user->checkApplicationPassword(self::PLAIN)['uuid'] ?? null);
        $this->assertSame(3, $user->checks);
    }

    public function test_an_integer_password_is_no_match(): void
    {
        $this->storeItems([['uuid' => 'u', 'password' => 12345]]);

        $this->assertNull(User::findOrFail(7)->checkApplicationPassword('12345'));
    }

    public function test_an_h_phpass_item_matches(): void
    {
        // A "$H$" hash is the "$P$" algorithm under another marker.
        $this->storeItems([$this->item('$H$BlwwavRTtoWG9niToaja0QuhI1Euuw0', 'uuid-h')]);
        $user = User::findOrFail(7);

        $this->assertSame('uuid-h', $user->checkApplicationPassword(self::PLAIN)['uuid'] ?? null);
        $this->assertNull($user->checkApplicationPassword('x'.self::PLAIN));
    }

    /**
     * @return array<string, array{int|null, bool}>
     */
    public static function lastUsedValues(): array
    {
        return [
            'non-numeric string' => [null, true],
            'numeric string, recent' => [100, false],
            'numeric string, a day old' => [86401, true],
        ];
    }

    /**
     * @dataProvider lastUsedValues
     */
    #[DataProvider('lastUsedValues')]
    public function test_a_string_last_used_is_read_numerically(?int $age, bool $writes): void
    {
        $this->recording(true);
        $item = $this->item(self::GENERIC);
        $item['last_used'] = $age === null ? 'yesterday' : (string) (time() - $age);
        $id = $this->storeItems([$item]);
        $before = $this->storedValue($id);

        $this->assertNotNull(User::findOrFail(7)->checkApplicationPassword(self::PLAIN, self::IP));

        if ($writes) {
            $this->assertSame(self::IP, unserialize($this->storedValue($id))[0]['last_ip']);
        } else {
            $this->assertSame($before, $this->storedValue($id));
        }
    }

    public function test_a_stored_object_is_never_woken_up(): void
    {
        $probe = new WakeupProbe;
        $values = [
            serialize([$probe]),
            serialize([['uuid' => 'u', 'password' => $probe]]),
            serialize($probe),
        ];
        WakeupProbe::$touched = false;

        foreach ($values as $value) {
            $this->connection()->table('usermeta')->delete();
            $this->store($value);
            $user = User::findOrFail(7);

            $this->assertNull($user->checkApplicationPassword(self::PLAIN));
            $user->applicationPasswords();
        }

        $this->assertFalse(WakeupProbe::$touched);
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function drivers(): array
    {
        $drivers = ['mysql' => ['mysql', true], 'sqlite' => ['sqlite', false]];

        if (class_exists('Illuminate\\Database\\MariaDbConnection')) {
            $drivers['mariadb'] = ['mariadb', true];
        }

        return $drivers;
    }

    /**
     * MySQL and MariaDB compare meta_value with a case- and accent-insensitive
     * collation, so the compare-and-set compares bytes there.
     *
     * @dataProvider drivers
     */
    #[DataProvider('drivers')]
    public function test_the_write_compares_bytes_on_mysql_and_mariadb(string $driver, bool $binary): void
    {
        if ($driver !== 'sqlite') {
            Database::reset();
            // Never connected: the SQL is only compiled.
            Database::connect(['driver' => $driver, 'host' => '127.0.0.1', 'port' => '1', 'database' => 'none', 'username' => 'none', 'password' => '']);
        }

        $user = new ProbedApplicationPasswordUser;
        $user->setAttribute('ID', 7);
        $user->exists = true;
        $row = new UserMeta;
        $row->setAttribute('umeta_id', 3);

        $query = $user->writeQueryFor($row, 'stored');
        $sql = $query->toSql();

        if ($binary) {
            $this->assertStringContainsString('BINARY meta_value = ?', $sql);
        } else {
            $this->assertStringNotContainsString('BINARY', $sql);
            $this->assertStringContainsString('"meta_value" = ?', $sql);
        }

        $this->assertSame([7, 3, 'stored'], $query->getBindings());
    }
}
