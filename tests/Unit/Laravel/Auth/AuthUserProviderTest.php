<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Laravel\Auth;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;
use Illuminate\Contracts\Cache\Repository as CacheContract;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\Phpass;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Laravel\Auth\AuthUserProvider;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use stdClass;

class AuthUserProviderTest extends TestCase
{
    private const KEY = 'pressbridge_remember_token';

    private Capsule $capsule;

    private ?Repository $config = null;

    /** @var array<string, string> */
    private static array $hashes = [];

    protected function setUp(): void
    {
        parent::setUp();

        HashFormat::flush();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        $pdo = $this->capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($pdo);
        $pdo->exec('ALTER TABLE wp_users ADD COLUMN spam INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE wp_users ADD COLUMN deleted INTEGER NOT NULL DEFAULT 0');

        $this->insertUser(1, 'ada', 'ada@example.com', self::phpass('ada-pass'));
        $this->insertUser(2, 'a@b.test', 'login-owner@example.com', self::phpass('login-pass'));
        $this->insertUser(3, 'email-owner', 'a@b.test', self::phpass('email-pass'));
        $this->insertUser(4, 'xavier', 'x@y.test', self::phpass('xavier-pass'));
        $this->insertUser(5, 'spammer', 'spam@example.com', self::phpass('spam-pass'), ['spam' => 1]);
        $this->insertUser(6, 'gone', 'gone@example.com', self::phpass('gone-pass'), ['deleted' => 1]);
    }

    protected function tearDown(): void
    {
        $container = Container::getInstance();

        if ($this->config !== null && $container->bound('config')) {
            $container->forgetInstance('config');
            unset($container['config']);
        }

        User::flushEventListeners();
        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    private static function phpass(string $plain): string
    {
        return self::$hashes[$plain] ??= (new WordPressHasher(WordPressHasher::FORMAT_PHPASS))->make($plain);
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function insertUser(int $id, string $login, string $email, string $pass, array $extra = []): void
    {
        $this->connection()->table('users')->insert(array_merge([
            'ID' => $id, 'user_login' => $login, 'user_email' => $email, 'user_pass' => $pass,
        ], $extra));
    }

    private function connection(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    /**
     * @param  array<string, mixed>  $auth
     */
    private function configure(array $auth): void
    {
        $this->config = new Repository(['pressbridge' => ['auth' => $auth]]);
        Container::getInstance()->instance('config', $this->config);
    }

    /**
     * Stores a remember token the way the user model writes it: the token
     * and a fingerprint of the user's current password hash.
     */
    private function storeToken(int $id, string $token): void
    {
        $fingerprint = substr(hash_hmac('sha256', $this->storedPass($id), $token), 0, 32);

        $this->connection()->table('usermeta')->insert(['user_id' => $id, 'meta_key' => self::KEY, 'meta_value' => $token.'|'.$fingerprint]);
    }

    private function likeQueries(): int
    {
        return count(array_filter(
            $this->connection()->getQueryLog(),
            static fn (array $entry): bool => stripos($entry['query'], 'like') !== false
        ));
    }

    private function storedPass(int $id): string
    {
        return (string) $this->connection()->table('users')->where('ID', $id)->value('user_pass');
    }

    private function idOf(?Authenticatable $user): mixed
    {
        return $user === null ? null : $user->getAuthIdentifier();
    }

    public function test_it_is_a_user_provider(): void
    {
        $this->assertInstanceOf(UserProvider::class, new AuthUserProvider);
    }

    /**
     * @group TC-070
     */
    #[Group('TC-070')]
    public function test_lookup_by_email(): void
    {
        $provider = new AuthUserProvider;

        $this->assertSame(1, $this->idOf($provider->retrieveByCredentials(['email' => 'ada@example.com', 'password' => 'x'])));
        $this->assertSame(1, $this->idOf($provider->retrieveByCredentials(['user_email' => 'ada@example.com'])));
        $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody@example.com', 'password' => 'x']));
    }

    /**
     * @group TC-070
     */
    #[Group('TC-070')]
    public function test_lookup_by_username_and_user_login(): void
    {
        $provider = new AuthUserProvider;

        $this->assertSame(1, $this->idOf($provider->retrieveByCredentials(['username' => 'ada', 'password' => 'x'])));
        $this->assertSame(1, $this->idOf($provider->retrieveByCredentials(['user_login' => 'ada'])));
        $this->assertSame(1, $this->idOf($provider->retrieveByCredentials(['login' => 'ada'])));
        $this->assertSame(1, $this->idOf($provider->retrieveByCredentials(['ID' => 1])));
        $this->assertSame(1, $this->idOf($provider->retrieveByCredentials(['id' => '1'])));
        $this->assertNull($provider->retrieveByCredentials(['username' => 'nobody']));
    }

    /**
     * @group TC-071
     */
    #[Group('TC-071')]
    public function test_a_login_name_that_looks_like_an_email_finds_its_owner_first(): void
    {
        $provider = new AuthUserProvider;

        $this->assertSame(2, $this->idOf($provider->retrieveByCredentials(['username' => 'a@b.test', 'password' => 'x'])));
    }

    /**
     * @group TC-071
     */
    #[Group('TC-071')]
    public function test_a_username_with_an_at_sign_falls_back_to_the_email(): void
    {
        $provider = new AuthUserProvider;

        $this->assertSame(4, $this->idOf($provider->retrieveByCredentials(['username' => 'x@y.test', 'password' => 'x'])));
        $this->assertNull($provider->retrieveByCredentials(['username' => 'ada@nowhere.test']));
    }

    public function test_a_username_without_an_at_sign_does_not_fall_back(): void
    {
        $this->insertUser(9, 'other', 'plainname', self::phpass('p'));

        $this->assertNull((new AuthUserProvider)->retrieveByCredentials(['username' => 'plainname']));
    }

    public function test_a_closure_credential_is_applied(): void
    {
        $provider = new AuthUserProvider;

        $found = $provider->retrieveByCredentials([
            'email' => 'ada@example.com',
            'scope' => static function ($query): void {
                $query->where('user_login', 'ada');
            },
        ]);
        $this->assertSame(1, $this->idOf($found));

        $this->assertNull($provider->retrieveByCredentials([
            'email' => 'ada@example.com',
            'scope' => static function ($query): void {
                $query->where('user_login', 'someone-else');
            },
        ]));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_an_unknown_credential_key_throws_naming_the_key(): void
    {
        $this->connection()->enableQueryLog();
        $thrown = null;

        try {
            (new AuthUserProvider)->retrieveByCredentials(['email' => 'ada@example.com', 'password' => 'x', 'active' => 1]);
        } catch (InvalidArgumentException $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $thrown);
        $this->assertStringContainsString('active', $thrown->getMessage());
        $this->assertSame([], $this->connection()->getQueryLog());
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function unusableCredentials(): array
    {
        return [
            'empty' => [[]],
            'password only' => [['password' => 'ada-pass']],
            'password confirmation only' => [['password' => 'ada-pass', 'password_confirmation' => 'ada-pass']],
        ];
    }

    /**
     * @param  array<string, mixed>  $credentials
     *
     * @dataProvider unusableCredentials
     */
    #[DataProvider('unusableCredentials')]
    public function test_credentials_without_a_lookup_key_give_null(array $credentials): void
    {
        $this->connection()->enableQueryLog();

        $this->assertNull((new AuthUserProvider)->retrieveByCredentials($credentials));
        $this->assertSame([], $this->connection()->getQueryLog());
    }

    public function test_a_non_scalar_lookup_value_throws_naming_the_key(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('email');

        (new AuthUserProvider)->retrieveByCredentials(['email' => ['ada@example.com', 'x@y.test']]);
    }

    /**
     * @group TC-078
     */
    #[Group('TC-078')]
    public function test_spam_and_deleted_users_are_still_found_by_credentials(): void
    {
        $provider = new AuthUserProvider;

        $this->assertSame(5, $this->idOf($provider->retrieveByCredentials(['email' => 'spam@example.com'])));
        $this->assertSame(6, $this->idOf($provider->retrieveByCredentials(['username' => 'gone'])));
    }

    /**
     * @group TC-070
     */
    #[Group('TC-070')]
    public function test_validate_credentials_checks_the_password(): void
    {
        $provider = new AuthUserProvider;
        $user = User::findOrFail(1);

        $this->assertTrue($provider->validateCredentials($user, ['email' => 'ada@example.com', 'password' => 'ada-pass']));
        $this->assertFalse($provider->validateCredentials($user, ['email' => 'ada@example.com', 'password' => 'wrong']));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function oddPasswords(): array
    {
        return [
            'missing' => [['email' => 'ada@example.com']],
            'null' => [['password' => null]],
            'array' => [['password' => ['ada-pass']]],
            'object' => [['password' => new stdClass]],
            'float' => [['password' => 1.5]],
            'bool' => [['password' => true]],
            'empty' => [['password' => '']],
        ];
    }

    /**
     * @group TC-079
     *
     * @param  array<string, mixed>  $credentials
     *
     * @dataProvider oddPasswords
     */
    #[Group('TC-079')]
    #[DataProvider('oddPasswords')]
    public function test_validate_credentials_with_odd_input_is_false_without_throwing(array $credentials): void
    {
        $this->assertFalse((new AuthUserProvider)->validateCredentials(User::findOrFail(1), $credentials));
    }

    public function test_an_integer_password_is_checked(): void
    {
        $this->insertUser(9, 'numeric', 'n@example.com', self::phpass('123456'));

        $this->assertTrue((new AuthUserProvider)->validateCredentials(User::findOrFail(9), ['password' => 123456]));
    }

    /**
     * @group TC-078
     */
    #[Group('TC-078')]
    public function test_spam_and_deleted_users_are_refused_with_the_right_password(): void
    {
        $provider = new AuthUserProvider;

        $this->assertFalse($provider->validateCredentials(User::findOrFail(5), ['password' => 'spam-pass']));
        $this->assertFalse($provider->validateCredentials(User::findOrFail(6), ['password' => 'gone-pass']));
    }

    /**
     * @group TC-078
     */
    #[Group('TC-078')]
    public function test_retrieve_by_id_refuses_spam_and_deleted_users(): void
    {
        $provider = new AuthUserProvider;

        $this->assertSame(1, $this->idOf($provider->retrieveById(1)));
        $this->assertSame(1, $this->idOf($provider->retrieveById('1')));
        $this->assertNull($provider->retrieveById(5));
        $this->assertNull($provider->retrieveById(6));
        $this->assertNull($provider->retrieveById(999));
        $this->assertNull($provider->retrieveById(null));
        $this->assertNull($provider->retrieveById(['1']));
    }

    /**
     * @group TC-072
     */
    #[Group('TC-072')]
    public function test_retrieve_by_token_with_the_right_token_returns_the_user(): void
    {
        $this->storeToken(1, 'right-token');

        $this->assertSame(1, $this->idOf((new AuthUserProvider)->retrieveByToken(1, 'right-token')));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function badTokens(): array
    {
        return [
            'wrong' => ['wrong-token'],
            'prefix' => ['right'],
            'longer' => ['right-token-and-more'],
            'empty' => [''],
            'null' => [null],
            'array' => [['right-token']],
            'integer' => [0],
        ];
    }

    /**
     * @group TC-072
     *
     * @param  mixed  $token
     *
     * @dataProvider badTokens
     */
    #[Group('TC-072')]
    #[DataProvider('badTokens')]
    public function test_retrieve_by_token_with_a_bad_token_returns_null($token): void
    {
        $this->storeToken(1, 'right-token');

        $this->assertNull((new AuthUserProvider)->retrieveByToken(1, $token));
    }

    /**
     * @group TC-072
     *
     * @param  mixed  $token
     *
     * @dataProvider badTokens
     */
    #[Group('TC-072')]
    #[DataProvider('badTokens')]
    public function test_retrieve_by_token_without_a_stored_token_returns_null($token): void
    {
        $this->assertNull((new AuthUserProvider)->retrieveByToken(1, $token));
    }

    public function test_retrieve_by_token_with_an_empty_stored_token_returns_null(): void
    {
        $this->connection()->table('usermeta')->insert(['user_id' => 1, 'meta_key' => self::KEY, 'meta_value' => '']);

        $this->assertNull((new AuthUserProvider)->retrieveByToken(1, ''));
    }

    /**
     * @group TC-078
     */
    #[Group('TC-078')]
    public function test_retrieve_by_token_refuses_a_spam_user(): void
    {
        $this->storeToken(5, 'spam-token');

        $this->assertNull((new AuthUserProvider)->retrieveByToken(5, 'spam-token'));
    }

    /**
     * @group TC-072
     * @group TC-079
     */
    #[Group('TC-072')]
    #[Group('TC-079')]
    public function test_a_password_changed_in_the_database_invalidates_the_remember_token(): void
    {
        (new AuthUserProvider)->updateRememberToken(User::findOrFail(1), 'kept-token');
        $this->assertSame(1, $this->idOf((new AuthUserProvider)->retrieveByToken(1, 'kept-token')));

        $this->connection()->table('users')->where('ID', 1)->update(['user_pass' => self::phpass('changed-in-wordpress')]);

        $this->assertNull(User::findOrFail(1)->getRememberToken());
        $this->assertNull((new AuthUserProvider)->retrieveByToken(1, 'kept-token'));
    }

    /**
     * @group TC-072
     * @group TC-079
     */
    #[Group('TC-072')]
    #[Group('TC-079')]
    public function test_the_raw_stored_value_is_not_a_token(): void
    {
        (new AuthUserProvider)->updateRememberToken(User::findOrFail(1), 'kept-token');
        $stored = $this->connection()->table('usermeta')->where('user_id', 1)->where('meta_key', self::KEY)->value('meta_value');
        $this->assertIsString($stored);
        $this->assertStringStartsWith('kept-token|', $stored);

        $this->assertNull((new AuthUserProvider)->retrieveByToken(1, $stored));
    }

    /**
     * @group TC-072
     * @group TC-079
     */
    #[Group('TC-072')]
    #[Group('TC-079')]
    public function test_a_token_stored_without_a_fingerprint_is_refused(): void
    {
        $this->connection()->table('usermeta')->insert(['user_id' => 1, 'meta_key' => self::KEY, 'meta_value' => 'bare-token']);

        $this->assertNull((new AuthUserProvider)->retrieveByToken(1, 'bare-token'));
    }

    public function test_retrieve_by_token_for_an_unknown_user_returns_null(): void
    {
        $this->assertNull((new AuthUserProvider)->retrieveByToken(999, 'anything'));
    }

    /**
     * @group TC-072
     */
    #[Group('TC-072')]
    public function test_update_remember_token_writes_meta_and_leaves_the_users_row(): void
    {
        $user = User::findOrFail(1);
        $this->connection()->enableQueryLog();

        (new AuthUserProvider)->updateRememberToken($user, 'new-token');

        $this->assertSame('new-token|'.substr(hash_hmac('sha256', $this->storedPass(1), 'new-token'), 0, 32), $this->connection()->table('usermeta')
            ->where('user_id', 1)->where('meta_key', self::KEY)->value('meta_value'));

        foreach ($this->connection()->getQueryLog() as $entry) {
            $this->assertDoesNotMatchRegularExpression('/^\s*update\s+"?wp_users"?/i', $entry['query']);
        }

        $this->assertSame(1, $this->idOf((new AuthUserProvider)->retrieveByToken(1, 'new-token')));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_rehash_on_login_upgrades_a_phpass_hash_on_a_six_eight_site(): void
    {
        $this->configure(['rehash_on_login' => true, 'wordpress_version' => '6.8']);
        $user = User::findOrFail(1);

        $this->assertTrue((new AuthUserProvider)->validateCredentials($user, ['password' => 'ada-pass']));

        $this->assertStringStartsWith('$wp$2y$', $this->storedPass(1));
        $this->assertTrue((new WordPressHasher)->check('ada-pass', $this->storedPass(1)));
        $this->assertTrue((new AuthUserProvider)->validateCredentials(User::findOrFail(1), ['password' => 'ada-pass']));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_without_rehash_on_login_the_hash_is_unchanged(): void
    {
        $this->configure(['rehash_on_login' => false, 'wordpress_version' => '6.8']);
        $provider = new AuthUserProvider;
        $user = User::findOrFail(1);

        $this->assertTrue($provider->validateCredentials($user, ['password' => 'ada-pass']));
        $provider->rehashPasswordIfRequired($user, ['password' => 'ada-pass']);

        $this->assertSame(self::phpass('ada-pass'), $this->storedPass(1));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_without_any_config_the_hash_is_unchanged(): void
    {
        $this->assertTrue((new AuthUserProvider)->validateCredentials(User::findOrFail(1), ['password' => 'ada-pass']));

        $this->assertSame(self::phpass('ada-pass'), $this->storedPass(1));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_a_wrong_password_never_rehashes(): void
    {
        $this->configure(['rehash_on_login' => true, 'wordpress_version' => '6.8']);

        $this->assertFalse((new AuthUserProvider)->validateCredentials(User::findOrFail(1), ['password' => 'wrong']));

        $this->assertSame(self::phpass('ada-pass'), $this->storedPass(1));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_forced_rehash_runs_even_when_rehash_on_login_is_off(): void
    {
        $this->configure(['rehash_on_login' => false, 'wordpress_version' => '6.8']);

        (new AuthUserProvider)->rehashPasswordIfRequired(User::findOrFail(1), ['password' => 'ada-pass'], true);

        $this->assertStringStartsWith('$wp$2y$', $this->storedPass(1));
        $this->assertTrue((new WordPressHasher)->check('ada-pass', $this->storedPass(1)));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_rehash_with_a_wrong_password_does_nothing(): void
    {
        $this->configure(['wordpress_version' => '6.8']);

        (new AuthUserProvider)->rehashPasswordIfRequired(User::findOrFail(1), ['password' => 'wrong'], true);
        (new AuthUserProvider)->rehashPasswordIfRequired(User::findOrFail(1), ['password' => null], true);

        $this->assertSame(self::phpass('ada-pass'), $this->storedPass(1));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_a_phpass_site_keeps_its_phpass_hash(): void
    {
        $this->configure(['rehash_on_login' => true, 'wordpress_version' => '6.4']);

        $this->assertTrue((new AuthUserProvider)->validateCredentials(User::findOrFail(1), ['password' => 'ada-pass']));

        $this->assertSame(self::phpass('ada-pass'), $this->storedPass(1));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_rehash_writes_only_the_password_columns(): void
    {
        $this->configure(['rehash_on_login' => true, 'wordpress_version' => '6.8']);
        $this->connection()->table('users')->where('ID', 1)->update(['user_activation_key' => 'pending-reset']);
        $user = User::findOrFail(1);
        $user->display_name = 'Unsaved Change';

        $this->connection()->enableQueryLog();
        $this->assertTrue((new AuthUserProvider)->validateCredentials($user, ['password' => 'ada-pass']));

        $updates = array_values(array_filter(
            $this->connection()->getQueryLog(),
            static fn (array $entry): bool => preg_match('/^\s*update\s+"?wp_users"?/i', $entry['query']) === 1
        ));

        $this->assertCount(1, $updates);
        $this->assertStringContainsString('user_pass', $updates[0]['query']);
        $this->assertStringContainsString('user_activation_key', $updates[0]['query']);
        $this->assertStringNotContainsString('display_name', $updates[0]['query']);

        $row = $this->connection()->table('users')->where('ID', 1)->first();
        $this->assertNotNull($row);
        $this->assertSame('', $row->display_name);
        $this->assertSame('', $row->user_activation_key);

        // The model keeps the new hash as saved and the app's own change as pending.
        $this->assertSame($this->storedPass(1), $user->getAuthPassword());
        $this->assertFalse($user->isDirty('user_pass'));
        $this->assertTrue($user->isDirty('display_name'));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_rehash_twice_is_harmless(): void
    {
        $this->configure(['rehash_on_login' => true, 'wordpress_version' => '6.8']);
        $provider = new AuthUserProvider;
        $user = User::findOrFail(1);

        $this->assertTrue($provider->validateCredentials($user, ['password' => 'ada-pass']));
        $first = $this->storedPass(1);
        $provider->rehashPasswordIfRequired($user, ['password' => 'ada-pass']);

        $this->assertSame($first, $this->storedPass(1));
    }

    public function test_a_model_that_is_not_a_user_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(stdClass::class);

        new AuthUserProvider(['model' => stdClass::class]);
    }

    public function test_a_model_class_that_does_not_exist_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new AuthUserProvider(['model' => 'App\\Models\\Missing']);
    }

    public function test_a_user_subclass_is_used_for_lookups(): void
    {
        $provider = new AuthUserProvider(['model' => ProviderTestUser::class]);

        $this->assertInstanceOf(ProviderTestUser::class, $provider->retrieveByCredentials(['email' => 'ada@example.com']));
        $this->assertInstanceOf(ProviderTestUser::class, $provider->retrieveById(1));
    }

    public function test_the_subclass_query_scopes_apply(): void
    {
        $provider = new AuthUserProvider(['model' => ProviderTestEditorsOnly::class]);

        $this->assertNull($provider->retrieveByCredentials(['email' => 'ada@example.com']));
        $this->assertNull($provider->retrieveById(1));
        $this->assertSame(4, $this->idOf($provider->retrieveById(4)));
    }

    /**
     * The bcrypt cost PHP writes, as WordPressHasher makes a wp-bcrypt hash.
     */
    private static function phpBcryptCost(): int
    {
        $hasher = new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT);
        $cost = $hasher->info($hasher->make('x'))['options']['cost'] ?? null;

        return is_int($cost) ? $cost : 0;
    }

    /**
     * @return array<string, string>
     */
    private static function dummyHashes(): array
    {
        return [
            WordPressHasher::FORMAT_PHPASS => (string) (new \ReflectionClassConstant(AuthUserProvider::class, 'DUMMY_PHPASS'))->getValue(),
            WordPressHasher::FORMAT_WP_BCRYPT => (string) (new \ReflectionClassConstant(AuthUserProvider::class, 'DUMMY_WP_BCRYPT_'.self::phpBcryptCost()))->getValue(),
        ];
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_miss_checks_the_password_against_a_dummy_in_the_site_format(): void
    {
        $provider = new CountingAuthUserProvider;

        $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody@example.com', 'password' => 'guess']));

        $dummy = self::dummyHashes()[WordPressHasher::FORMAT_PHPASS] ?? null;
        $this->assertIsString($dummy);
        $this->assertSame('phpass', (new WordPressHasher)->info($dummy)['algo']);
        $this->assertSame([$dummy], $provider->checked);
    }

    /**
     * @group TC-065
     * @group TC-079
     */
    #[Group('TC-065')]
    #[Group('TC-079')]
    public function test_a_cold_miss_runs_no_table_scan_and_checks_the_phpass_dummy(): void
    {
        $provider = new CountingAuthUserProvider;
        $this->connection()->enableQueryLog();

        $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody@example.com', 'password' => 'guess']));
        HashFormat::flush();
        $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody-else@example.com', 'password' => 'guess']));

        $this->assertSame(0, $this->likeQueries());
        $dummy = self::dummyHashes()[WordPressHasher::FORMAT_PHPASS];
        $this->assertSame([$dummy, $dummy], $provider->checked);
    }

    /**
     * @group TC-065
     * @group TC-079
     */
    #[Group('TC-065')]
    #[Group('TC-079')]
    public function test_a_miss_uses_a_cached_wp_bcrypt_answer(): void
    {
        $this->connection()->table('users')->where('ID', 4)->update(['user_pass' => '$wp$2y$10$Hi1ZVn8hOAeP3r.dp.h4ne3gx6fO8cIFezcV5teeflDBW2L0.9nr2']);
        HashFormat::for(new User);
        $provider = new CountingAuthUserProvider;

        $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody@example.com', 'password' => 'guess']));

        $this->assertSame([self::dummyHashes()[WordPressHasher::FORMAT_WP_BCRYPT]], $provider->checked);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_the_dummy_hashes_are_fixed_and_of_their_format(): void
    {
        $hasher = new WordPressHasher;
        $dummies = self::dummyHashes();

        $this->assertSame('phpass', $hasher->info((string) $dummies[WordPressHasher::FORMAT_PHPASS])['algo']);
        $this->assertSame('wp-bcrypt', $hasher->info((string) $dummies[WordPressHasher::FORMAT_WP_BCRYPT])['algo']);
        $this->assertTrue($hasher->check('', (string) $dummies[WordPressHasher::FORMAT_PHPASS]));
        $this->assertTrue($hasher->check('', (string) $dummies[WordPressHasher::FORMAT_WP_BCRYPT]));

        $wpBcrypt = new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT);
        $this->assertSame(
            $wpBcrypt->info($wpBcrypt->make('x'))['options']['cost'],
            $hasher->info((string) $dummies[WordPressHasher::FORMAT_WP_BCRYPT])['options']['cost'] ?? null,
            'the dummy costs what a real wp-bcrypt hash costs on this PHP'
        );

        foreach ([10, 12] as $cost) {
            $fixed = (string) (new \ReflectionClassConstant(AuthUserProvider::class, 'DUMMY_WP_BCRYPT_'.$cost))->getValue();
            $this->assertSame($cost, $hasher->info($fixed)['options']['cost'] ?? null);
            $this->assertTrue($hasher->check('', $fixed));
        }
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_the_dummy_actually_checked_on_a_six_eight_site_has_the_php_cost(): void
    {
        $this->configure(['wordpress_version' => '6.8']);
        $provider = new CountingAuthUserProvider;

        $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody@example.com', 'password' => 'guess']));

        $this->assertCount(1, $provider->checked);
        $this->assertSame(self::phpBcryptCost(), (new WordPressHasher)->info($provider->checked[0])['options']['cost'] ?? null);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_hit_and_a_miss_make_the_same_cache_round_trips(): void
    {
        $store = new CountingArrayStore;
        Container::getInstance()->instance(CacheContract::class, new CacheRepository($store));

        try {
            $provider = new AuthUserProvider;

            HashFormat::flush();
            $this->assertNotNull($provider->retrieveByCredentials(['email' => 'ada@example.com', 'password' => 'guess']));
            $hitReads = $store->reads;

            $store->reads = 0;
            HashFormat::flush();
            $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody@example.com', 'password' => 'guess']));

            $this->assertSame(1, $hitReads);
            $this->assertSame($hitReads, $store->reads);
        } finally {
            Container::getInstance()->forgetInstance(CacheContract::class);
            unset(Container::getInstance()[CacheContract::class]);
        }
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_miss_and_a_hit_run_the_same_number_of_queries(): void
    {
        $provider = new AuthUserProvider;
        $this->connection()->enableQueryLog();

        HashFormat::flush();
        $this->connection()->flushQueryLog();
        $hit = $provider->retrieveByCredentials(['email' => 'ada@example.com', 'password' => 'wrong']);
        $this->assertNotNull($hit);
        $this->assertFalse($provider->validateCredentials($hit, ['password' => 'wrong']));
        $hitQueries = count($this->connection()->getQueryLog());

        HashFormat::flush();
        $this->connection()->flushQueryLog();
        $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody@example.com', 'password' => 'wrong']));
        $missQueries = count($this->connection()->getQueryLog());

        $this->assertSame($hitQueries, $missQueries);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_on_a_six_eight_site_the_dummy_is_wp_bcrypt(): void
    {
        $this->configure(['wordpress_version' => '6.8']);
        $provider = new CountingAuthUserProvider;

        $this->assertNull($provider->retrieveByCredentials(['username' => 'nobody', 'password' => 'guess']));

        $dummy = self::dummyHashes()[WordPressHasher::FORMAT_WP_BCRYPT] ?? null;
        $this->assertIsString($dummy);
        $this->assertStringStartsWith('$wp$2y$', $dummy);
        $this->assertSame([$dummy], $provider->checked);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_found_user_or_a_miss_without_a_password_checks_no_dummy(): void
    {
        $provider = new CountingAuthUserProvider;

        $this->assertNotNull($provider->retrieveByCredentials(['email' => 'ada@example.com', 'password' => 'guess']));
        $this->assertNull($provider->retrieveByCredentials(['email' => 'nobody@example.com']));

        $this->assertSame([], $provider->checked);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_null_lookup_value_is_a_miss_that_still_checks_the_dummy(): void
    {
        $provider = new CountingAuthUserProvider;
        $this->connection()->enableQueryLog();

        $this->assertNull($provider->retrieveByCredentials(['email' => null, 'password' => 'guess']));
        $this->assertNull($provider->retrieveByCredentials(['username' => null, 'password' => 'guess']));
        $this->assertNull($provider->retrieveByCredentials(['username' => null]));

        $this->assertCount(2, $provider->checked);
        $this->assertSame([], array_values(array_filter(
            $this->connection()->getQueryLog(),
            static fn (array $entry): bool => stripos($entry['query'], 'user_login') !== false || stripos($entry['query'], 'user_email') !== false
        )));
    }

    /**
     * @group TC-078
     */
    #[Group('TC-078')]
    public function test_the_hash_is_checked_for_a_spam_user_before_refusing(): void
    {
        $provider = new CountingAuthUserProvider;

        $this->assertFalse($provider->validateCredentials(User::findOrFail(5), ['password' => 'spam-pass']));
        $this->assertSame([self::phpass('spam-pass')], $provider->checked);

        $this->assertFalse($provider->validateCredentials(User::findOrFail(6), ['password' => 'wrong']));
        $this->assertSame([self::phpass('spam-pass'), self::phpass('gone-pass')], $provider->checked);
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_a_newer_hash_written_meanwhile_survives_the_rehash(): void
    {
        $this->configure(['rehash_on_login' => true, 'wordpress_version' => '6.8']);
        $user = User::findOrFail(1);
        $newer = (new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT))->make('changed-elsewhere');
        $this->connection()->table('users')->where('ID', 1)->update(['user_pass' => $newer]);

        $this->assertTrue((new AuthUserProvider)->validateCredentials($user, ['password' => 'ada-pass']));
        (new AuthUserProvider)->rehashPasswordIfRequired($user, ['password' => 'ada-pass'], true);

        $this->assertSame($newer, $this->storedPass(1));
        $this->assertSame(self::phpass('ada-pass'), $user->getAuthPassword());
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_a_password_with_surrounding_spaces_is_not_rehashed_into_a_lockout(): void
    {
        $this->configure(['rehash_on_login' => true, 'wordpress_version' => '6.8']);
        $stored = Phpass::hash(' padded ');
        $this->insertUser(9, 'padded', 'padded@example.com', $stored);

        $this->assertTrue((new AuthUserProvider)->validateCredentials(User::findOrFail(9), ['password' => ' padded ']));

        $this->assertSame($stored, $this->storedPass(9));
        $this->assertTrue((new AuthUserProvider)->validateCredentials(User::findOrFail(9), ['password' => ' padded ']));
    }
}

class ProviderTestUser extends User {}

class ProviderTestEditorsOnly extends User
{
    protected static function booted(): void
    {
        static::addGlobalScope('xavier', static function ($query): void {
            $query->where('user_login', 'xavier');
        });
    }
}

class CountingAuthUserProvider extends AuthUserProvider
{
    /** @var list<string> */
    public array $checked = [];

    protected function verifyPassword(#[\SensitiveParameter] $password, string $hash): bool
    {
        $this->checked[] = $hash;

        return parent::verifyPassword($password, $hash);
    }
}

/**
 * Counts reads from the cache store.
 */
class CountingArrayStore extends ArrayStore
{
    public int $reads = 0;

    /**
     * @param  string  $key
     * @return mixed
     */
    public function get($key)
    {
        $this->reads++;

        return parent::get($key);
    }
}
