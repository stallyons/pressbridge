<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\QueryException;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Model\Meta\UserMeta;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * @group TC-072
 */
#[Group('TC-072')]
class UserRememberTokenTest extends TestCase
{
    private const KEY = 'pressbridge_remember_token';

    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        HashFormat::flush();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());

        $this->connection()->table('users')->insert(['ID' => 7, 'user_login' => 'ada', 'user_email' => 'ada@example.com']);
    }

    protected function tearDown(): void
    {
        User::flushEventListeners();
        UserMeta::flushEventListeners();
        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    private function connection(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    /**
     * The stored meta values, raw: each is "<token>|<fingerprint>".
     *
     * @return list<string|null>
     */
    private function storedValues(int $userId): array
    {
        return array_values(array_map(
            static fn ($value): ?string => $value === null ? null : (string) $value,
            $this->connection()->table('usermeta')->where('user_id', $userId)->where('meta_key', self::KEY)->pluck('meta_value')->all()
        ));
    }

    /**
     * The stored tokens, each checked to carry the fingerprint of the
     * user's current password hash.
     *
     * @return list<string>
     */
    private function storedTokens(int $userId): array
    {
        $pass = (string) $this->connection()->table('users')->where('ID', $userId)->value('user_pass');
        $tokens = [];

        foreach ($this->storedValues($userId) as $value) {
            $this->assertIsString($value);
            $cut = strrpos($value, '|');
            $this->assertIsInt($cut, 'the stored token carries a fingerprint');
            $token = substr($value, 0, $cut);
            $this->assertSame(self::fingerprint($pass, $token), substr($value, $cut + 1));
            $tokens[] = $token;
        }

        return $tokens;
    }

    private static function fingerprint(string $pass, string $token): string
    {
        return substr(hash_hmac('sha256', $pass, $token), 0, 32);
    }

    public function test_the_token_name_is_the_meta_key(): void
    {
        $this->assertSame(self::KEY, (new User)->getRememberTokenName());
    }

    public function test_setting_the_token_on_a_saved_user_writes_usermeta(): void
    {
        $user = User::findOrFail(7);
        $user->setRememberToken('abc');

        $this->assertSame(['abc'], $this->storedTokens(7));
        $this->assertSame('abc', $user->getRememberToken());
        $this->assertSame('abc', User::findOrFail(7)->getRememberToken());
    }

    public function test_setting_the_token_again_replaces_it(): void
    {
        $user = User::findOrFail(7);
        $user->setRememberToken('abc');
        $user->setRememberToken('def');

        $this->assertSame(['def'], $this->storedTokens(7));
        $this->assertSame('def', $user->getRememberToken());
    }

    public function test_a_user_without_a_token_reads_null(): void
    {
        $this->assertNull(User::findOrFail(7)->getRememberToken());
        $this->assertNull((new User)->getRememberToken());
    }

    public function test_reading_the_token_costs_one_meta_query(): void
    {
        $this->connection()->table('usermeta')->insert(['user_id' => 7, 'meta_key' => self::KEY, 'meta_value' => 'abc|'.self::fingerprint('', 'abc')]);
        $user = User::findOrFail(7);

        $this->connection()->enableQueryLog();
        $this->connection()->flushQueryLog();

        $this->assertSame('abc', $user->getRememberToken());
        $this->assertSame('abc', $user->getRememberToken());
        $this->assertSame('abc', $user->remember_token);

        $this->assertCount(1, $this->connection()->getQueryLog());
    }

    public function test_a_write_updates_the_loaded_meta(): void
    {
        $user = User::findOrFail(7);
        $this->assertNull($user->getRememberToken());

        $user->setRememberToken('abc');

        $this->connection()->enableQueryLog();
        $this->connection()->flushQueryLog();

        $this->assertSame('abc', $user->getRememberToken());
        $this->assertCount(0, $this->connection()->getQueryLog());
    }

    public function test_setting_null_deletes_the_meta(): void
    {
        $user = User::findOrFail(7);
        $user->setRememberToken('abc');
        $user->setRememberToken(null);

        $this->assertSame([], $this->storedTokens(7));
        $this->assertNull($user->getRememberToken());
        $this->assertNull(User::findOrFail(7)->getRememberToken());
    }

    public function test_force_fill_on_a_new_user_creates_the_user_and_then_the_meta(): void
    {
        $this->connection()->enableQueryLog();

        $user = new User;
        $user->forceFill(['user_login' => 'bob', 'remember_token' => 'x']);
        $this->assertSame('x', $user->getRememberToken());
        $this->assertTrue($user->save());

        $this->assertSame(['x'], $this->storedTokens((int) $user->ID));
        $this->assertSame('x', $user->getRememberToken());
        $this->assertArrayNotHasKey('remember_token', $user->getAttributes());

        foreach ($this->connection()->getQueryLog() as $entry) {
            if (stripos($entry['query'], 'users') !== false && stripos($entry['query'], 'usermeta') === false) {
                $this->assertStringNotContainsString('remember_token', $entry['query']);
            }
        }
    }

    public function test_force_fill_on_a_saved_user_writes_the_meta(): void
    {
        $user = User::findOrFail(7);
        $user->forceFill(['remember_token' => 'y'])->save();

        $this->assertSame(['y'], $this->storedTokens(7));
    }

    public function test_the_token_is_not_serialised(): void
    {
        $user = User::findOrFail(7);
        $user->setRememberToken('abc');

        $this->assertArrayNotHasKey('remember_token', $user->toArray());
        $this->assertArrayNotHasKey(self::KEY, $user->toArray());
    }

    public function test_a_cancelled_save_keeps_the_held_token(): void
    {
        $allow = false;
        User::saving(static function () use (&$allow): bool {
            return $allow;
        });

        $user = new User;
        $user->forceFill(['user_login' => 'bob', 'remember_token' => 'x']);

        $this->assertFalse($user->save());
        $this->assertSame('x', $user->getRememberToken());
        $this->assertSame(0, $this->connection()->table('usermeta')->where('meta_key', self::KEY)->count());

        $allow = true;

        $this->assertTrue($user->save());
        $this->assertSame(['x'], $this->storedTokens((int) $user->ID));
    }

    public function test_a_failed_insert_keeps_the_held_token(): void
    {
        $this->connection()->getPdo()->exec(
            "CREATE TRIGGER refuse_bob BEFORE INSERT ON wp_users WHEN NEW.user_login = 'bob' BEGIN SELECT RAISE(ABORT, 'refused'); END"
        );

        $user = new User;
        $user->forceFill(['user_login' => 'bob', 'remember_token' => 'x']);

        $thrown = null;

        try {
            $user->save();
        } catch (QueryException $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(QueryException::class, $thrown);
        $this->assertFalse($user->exists);
        $this->assertSame('x', $user->getRememberToken());
        $this->assertSame(0, $this->connection()->table('usermeta')->where('meta_key', self::KEY)->count());
    }

    public function test_a_cancelled_meta_write_keeps_the_held_token_for_the_next_save(): void
    {
        $allow = false;
        UserMeta::creating(static function () use (&$allow): bool {
            return $allow;
        });

        $user = new User;
        $user->forceFill(['user_login' => 'bob', 'remember_token' => 'x']);
        $this->assertTrue($user->save());
        $this->assertSame([], $this->storedTokens((int) $user->ID));

        $allow = true;
        $user->save();

        $this->assertSame(['x'], $this->storedTokens((int) $user->ID));
    }

    public function test_a_cancelled_meta_write_on_a_saved_user_throws_without_the_token(): void
    {
        UserMeta::creating(static fn (): bool => false);
        $user = User::findOrFail(7);
        $thrown = null;

        try {
            $user->setRememberToken('secret-token-sentinel');
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(RuntimeException::class, $thrown);
        $this->assertStringNotContainsString('secret-token-sentinel', $thrown->getMessage());
        $this->assertStringContainsString(self::KEY, $thrown->getMessage());
        $this->assertSame([], $this->storedTokens(7));
    }

    public function test_replicate_does_not_carry_the_held_token(): void
    {
        $user = new User;
        $user->forceFill(['user_login' => 'bob', 'remember_token' => 'x']);

        $copy = $user->replicate();

        $this->assertNull($copy->getRememberToken());
        $this->assertTrue($copy->save());
        $this->assertSame(0, $this->connection()->table('usermeta')->where('meta_key', self::KEY)->count());
    }

    public function test_the_held_token_is_written_once(): void
    {
        $user = new User;
        $user->forceFill(['user_login' => 'bob', 'remember_token' => 'x'])->save();

        $this->connection()->table('usermeta')->where('meta_key', self::KEY)->delete();
        $user->user_email = 'bob@example.com';
        $user->save();

        $this->assertSame([], $this->storedTokens((int) $user->ID));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_the_stored_value_is_the_token_and_a_32_character_fingerprint(): void
    {
        $this->connection()->table('users')->where('ID', 7)->update(['user_pass' => '$P$Babcdefghijklmnopqrstuvwxyz01']);
        User::findOrFail(7)->setRememberToken('abc');

        $this->assertSame(['abc|'.self::fingerprint('$P$Babcdefghijklmnopqrstuvwxyz01', 'abc')], $this->storedValues(7));
        $this->assertMatchesRegularExpression('/^abc\|[0-9a-f]{32}$/', (string) $this->storedValues(7)[0]);
        $this->assertStringNotContainsString('$P$', (string) $this->storedValues(7)[0]);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_password_changed_in_the_database_invalidates_the_token(): void
    {
        $this->connection()->table('users')->where('ID', 7)->update(['user_pass' => '$P$Bfirstfirstfirstfirstfirstfir']);
        User::findOrFail(7)->setRememberToken('abc');
        $this->assertSame('abc', User::findOrFail(7)->getRememberToken());

        $this->connection()->table('users')->where('ID', 7)->update(['user_pass' => '$P$Bsecondsecondsecondsecondsec']);

        $this->assertNull(User::findOrFail(7)->getRememberToken());
        $this->assertNull(User::findOrFail(7)->remember_token);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_password_changed_through_the_model_invalidates_the_token(): void
    {
        $user = User::findOrFail(7);
        $user->setRememberToken('abc');

        $user->password = 'a new password';
        $user->save();

        $this->assertNull($user->getRememberToken());
        $this->assertNull(User::findOrFail(7)->getRememberToken());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_token_without_a_fingerprint_or_with_a_wrong_one_reads_null(): void
    {
        $this->connection()->table('usermeta')->insert(['user_id' => 7, 'meta_key' => self::KEY, 'meta_value' => 'abc']);
        $this->assertNull(User::findOrFail(7)->getRememberToken());

        $this->connection()->table('usermeta')->where('meta_key', self::KEY)->update(['meta_value' => 'abc|'.str_repeat('0', 32)]);
        $this->assertNull(User::findOrFail(7)->getRememberToken());

        $this->connection()->table('usermeta')->where('meta_key', self::KEY)->update(['meta_value' => '|'.self::fingerprint('', '')]);
        $this->assertNull(User::findOrFail(7)->getRememberToken());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_token_containing_the_separator_round_trips(): void
    {
        User::findOrFail(7)->setRememberToken('a|b');

        $this->assertSame('a|b', User::findOrFail(7)->getRememberToken());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_held_token_is_fingerprinted_with_the_password_it_was_saved_with(): void
    {
        $user = new User;
        $user->forceFill(['user_login' => 'bob', 'user_pass' => '$P$Bbobbobbobbobbobbobbobbobbobbo', 'remember_token' => 'x']);
        $user->save();

        $this->assertSame(['x'], $this->storedTokens((int) $user->ID));
        $this->assertSame('x', User::findOrFail((int) $user->ID)->getRememberToken());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_writing_a_token_without_the_password_loaded_throws_without_the_token(): void
    {
        $user = User::query()->select(['ID', 'user_login'])->findOrFail(7);
        $thrown = null;

        try {
            $user->setRememberToken('secret-token-sentinel');
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(RuntimeException::class, $thrown);
        $this->assertStringNotContainsString('secret-token-sentinel', $thrown->getMessage());
        $this->assertStringContainsString('user_pass', $thrown->getMessage());
        $this->assertSame([], $this->storedValues(7));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_reading_a_token_without_the_password_loaded_gives_null(): void
    {
        User::findOrFail(7)->setRememberToken('abc');
        $this->assertSame('abc', User::findOrFail(7)->getRememberToken());

        $this->assertNull(User::query()->select(['ID', 'user_login'])->findOrFail(7)->getRememberToken());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_deleting_a_token_without_the_password_loaded_still_works(): void
    {
        User::findOrFail(7)->setRememberToken('abc');

        User::query()->select(['ID', 'user_login'])->findOrFail(7)->setRememberToken(null);

        $this->assertSame([], $this->storedValues(7));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_held_token_on_a_user_created_without_a_password_is_bound_to_the_stored_one(): void
    {
        $user = new User;
        $user->forceFill(['user_login' => 'bob', 'remember_token' => 'x']);
        $this->assertTrue($user->save());

        $this->assertSame(['x'], $this->storedTokens((int) $user->ID));
        $this->assertSame('x', $user->getRememberToken());
        $this->assertSame('x', User::findOrFail((int) $user->ID)->getRememberToken());
    }
}
