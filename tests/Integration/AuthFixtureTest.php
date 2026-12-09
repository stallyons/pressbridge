<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Orchestra\Testbench\TestCase as Orchestra;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Laravel\Auth\ResetsPasswords;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\LaravelGlobals;
use Stallyons\PressBridge\Tests\Support\UsesTestDatabase;

/**
 * Laravel logins, remember-me, password resets and spam/deleted refusal
 * against real WordPress fixtures. Every fixture user's password is
 * "pb-<login>-pass".
 *
 * This is a Testbench app (Laravel's auth needs one) whose "wordpress"
 * connection points at the loaded fixture; each test runs in a transaction
 * that is rolled back. Password broker tokens live on a separate in-memory
 * SQLite connection, so nothing but rows is ever written to the fixture.
 * Like the other integration tests it skips without a database.
 */
class AuthFixtureTest extends Orchestra
{
    use UsesTestDatabase;

    private bool $opened = false;

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireTestDatabase();
        HashFormat::flush();
    }

    protected function tearDown(): void
    {
        if ($this->opened && $this->wp()->transactionLevel() > 0) {
            $this->wp()->rollBack();
        }

        HashFormat::flush();
        parent::tearDown();
        LaravelGlobals::forgetPaginationResolvers();
    }

    private function open(string $label): void
    {
        $fixture = $this->fixture($label);
        $config = $this->app['config'];

        $config->set('database.connections.wordpress', $this->connectionParams($fixture));
        $config->set('database.connections.pb_tokens', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']);
        $config->set('database.default', 'pb_tokens');
        // The password broker signs reset tokens with the app key.
        $config->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $config->set('pressbridge.connection', 'wordpress');
        $config->set('auth.providers.users', ['driver' => 'pressbridge', 'model' => User::class]);

        $this->app['db']->purge('wordpress');
        HashFormat::flush();
        $this->wp()->beginTransaction();
        $this->opened = true;
    }

    private function wp(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->app['db']->connection('wordpress');

        return $connection;
    }

    private function userId(string $login): int
    {
        return (int) $this->wp()->table('users')->where('user_login', $login)->value('ID');
    }

    private function storedHash(string $login): string
    {
        return (string) $this->wp()->table('users')->where('user_login', $login)->value('user_pass');
    }

    /**
     * @return array<string, mixed>
     */
    private function userRow(string $login): array
    {
        return (array) $this->wp()->table('users')->where('user_login', $login)->first();
    }

    private function attempt(string $key, string $login, string $password, bool $remember = false): bool
    {
        return Auth::guard()->attempt([$key => $login, 'password' => $password], $remember);
    }

    /**
     * The hash prefixes ("$2y$", "$P$", "$wp$") the fixture's real WordPress accepted.
     *
     * @return list<string>
     */
    private function acceptedPrefixes(string $vectorFile): array
    {
        $json = file_get_contents(dirname(__DIR__).'/fixtures/hashes/'.$vectorFile);
        $this->assertNotFalse($json);
        $vectors = json_decode($json, true);
        $this->assertIsArray($vectors);

        $prefixes = [];

        foreach ($vectors['checks'] ?? [] as $check) {
            if (($check['accepts'] ?? false) === true && preg_match('/^\$[^$]+\$/', (string) $check['hash'], $m) === 1) {
                $prefixes[$m[0]] = $m[0];
            }
        }

        return array_values($prefixes);
    }

    private function assertStoredHashIsWordPressReadable(string $login, string $plain, string $vectorFile): void
    {
        $stored = $this->storedHash($login);

        $this->assertMatchesRegularExpression('/^\$[^$]+\$/', $stored);
        preg_match('/^\$[^$]+\$/', $stored, $m);
        $this->assertContains($m[0], $this->acceptedPrefixes($vectorFile), 'WordPress on this fixture does not accept a '.$m[0].' hash');
        $this->assertTrue((new WordPressHasher)->check($plain, $stored));
        $this->assertSame('', $this->userRow($login)['user_activation_key']);
    }

    /**
     * Creates the broker token table on the default (SQLite) connection and
     * returns a reset token for the user.
     */
    private function resetToken(string $login): string
    {
        $table = $this->app['config']->get('auth.passwords.users.table');

        if (! is_string($table) || $table === '') {
            $table = 'password_reset_tokens';
            $this->app['config']->set('auth.passwords.users', [
                'provider' => 'users', 'table' => $table, 'expire' => 60, 'throttle' => 60,
            ]);
        }

        $this->app['config']->set('auth.passwords.users.provider', 'users');

        Schema::create($table, function ($blueprint): void {
            $blueprint->string('email')->index();
            $blueprint->string('token');
            $blueprint->timestamp('created_at')->nullable();
        });

        $this->wp()->table('users')->where('user_login', $login)->update(['user_activation_key' => '1700000000:pending-key']);

        $user = User::where('user_login', $login)->firstOrFail();
        $broker = Password::broker();
        $this->assertInstanceOf(PasswordBroker::class, $broker);

        return $broker->createToken($user);
    }

    private function resetWithBreezeCallback(string $login, string $new): void
    {
        $token = $this->resetToken($login);

        $status = Password::reset(
            ['email' => $login.'@pressbridge.test', 'password' => $new, 'password_confirmation' => $new, 'token' => $token],
            function ($user) use ($new): void {
                $user->forceFill([
                    'password' => Hash::make($new),
                    'remember_token' => Str::random(60),
                ])->save();
            }
        );

        $this->assertSame(Password::PASSWORD_RESET, $status);
    }

    private function resetWithTrait(string $login, string $new): void
    {
        $token = $this->resetToken($login);
        $controller = new class
        {
            use ResetsPasswords;

            public function reset(User $user, string $password): void
            {
                $this->resetPassword($user, $password);
            }
        };

        $status = Password::reset(
            ['email' => $login.'@pressbridge.test', 'password' => $new, 'password_confirmation' => $new, 'token' => $token],
            function ($user) use ($controller, $new): void {
                $controller->reset($user, $new);
            }
        );

        $this->assertSame(Password::PASSWORD_RESET, $status);
    }

    /**
     * @group TC-070
     */
    #[Group('TC-070')]
    public function test_users_log_in_by_email_and_by_username_on_a_6_8_site(): void
    {
        $this->open('7.1');

        $this->assertStringStartsWith('$wp$2y$', $this->storedHash('editor1'));
        $this->assertTrue($this->attempt('email', 'editor1@pressbridge.test', 'pb-editor1-pass'));
        Auth::guard()->logout();
        $this->assertTrue($this->attempt('username', 'editor1', 'pb-editor1-pass'));
        Auth::guard()->logout();
        $this->assertFalse($this->attempt('email', 'editor1@pressbridge.test', 'pb-editor1-wrong'));
        $this->assertFalse($this->attempt('username', 'editor1', 'pb-editor1-wrong'));
        $this->assertFalse($this->attempt('username', 'nobody', 'pb-editor1-pass'));
    }

    /**
     * @group TC-070
     */
    #[Group('TC-070')]
    public function test_users_log_in_by_email_and_by_username_on_a_phpass_site(): void
    {
        $this->open('6.4');

        $this->assertStringStartsWith('$P$', $this->storedHash('editor1'));
        $this->assertTrue($this->attempt('email', 'editor1@pressbridge.test', 'pb-editor1-pass'));
        Auth::guard()->logout();
        $this->assertTrue($this->attempt('username', 'editor1', 'pb-editor1-pass'));
        Auth::guard()->logout();
        $this->assertFalse($this->attempt('email', 'editor1@pressbridge.test', 'pb-editor1-wrong'));
        $this->assertFalse($this->attempt('username', 'editor1', 'pb-editor1-wrong'));
    }

    /**
     * @group TC-071
     */
    #[Group('TC-071')]
    public function test_a_login_name_that_looks_like_an_email_is_found_by_username(): void
    {
        $this->open('7.1');

        $this->wp()->table('users')->insert([
            'user_login' => 'a@b.test',
            'user_pass' => (new WordPressHasher)->make('pb-at-pass'),
            'user_nicename' => 'a-b-test',
            'user_email' => 'someone-else@pressbridge.test',
            'user_url' => '',
            'user_registered' => '2026-01-01 00:00:00',
            'user_activation_key' => '',
            'user_status' => 0,
            'display_name' => 'At Login',
        ]);

        $this->wp()->table('users')->insert([
            'user_login' => 'other-login',
            'user_pass' => (new WordPressHasher)->make('pb-other-pass'),
            'user_nicename' => 'other-login',
            'user_email' => 'a@b.test',
            'user_url' => '',
            'user_registered' => '2026-01-01 00:00:00',
            'user_activation_key' => '',
            'user_status' => 0,
            'display_name' => 'Email Owner',
        ]);

        $this->assertTrue($this->attempt('username', 'a@b.test', 'pb-at-pass'));
        Auth::guard()->logout();
        $this->assertFalse($this->attempt('username', 'a@b.test', 'pb-other-pass'), 'the login-name match wins over the email match');
        $this->assertTrue($this->attempt('username', 'someone-else@pressbridge.test', 'pb-at-pass'), 'an email typed as the username falls back to user_email');
        Auth::guard()->logout();
        $this->assertFalse($this->attempt('username', 'a@b.test', 'pb-at-wrong'));
    }

    /**
     * @group TC-072
     */
    #[Group('TC-072')]
    public function test_remember_me_stores_the_token_in_usermeta_and_leaves_the_users_row_alone(): void
    {
        $this->open('7.1');
        $id = $this->userId('editor1');
        $before = $this->userRow('editor1');

        $this->assertTrue($this->attempt('username', 'editor1', 'pb-editor1-pass', true));

        $stored = $this->wp()->table('usermeta')
            ->where('user_id', $id)->where('meta_key', 'pressbridge_remember_token')->value('meta_value');

        // Stored as "<token>|<fingerprint of the password hash>".
        $this->assertIsString($stored);
        $this->assertMatchesRegularExpression('/^.+\|[0-9a-f]{32}$/', $stored);
        $token = substr($stored, 0, (int) strrpos($stored, '|'));
        $this->assertSame($before, $this->userRow('editor1'));

        $provider = Auth::guard()->getProvider();
        $this->assertSame($id, (int) $provider->retrieveByToken($id, $token)?->getAuthIdentifier());
        $this->assertNull($provider->retrieveByToken($id, $token.'x'));
        $this->assertNull($provider->retrieveByToken($id, ''));
    }

    /**
     * @group TC-073
     */
    #[Group('TC-073')]
    public function test_a_breeze_style_reset_keeps_a_hash_a_6_8_site_reads(): void
    {
        $this->open('7.1');

        $this->resetWithBreezeCallback('editor1', 'pb-new-secret');

        $this->assertStringStartsWith('$2y$', $this->storedHash('editor1'));
        $this->assertStoredHashIsWordPressReadable('editor1', 'pb-new-secret', 'wp71.json');
        $this->assertTrue($this->attempt('username', 'editor1', 'pb-new-secret'));
    }

    /**
     * @group TC-073
     */
    #[Group('TC-073')]
    public function test_a_breeze_style_reset_keeps_a_hash_an_older_site_reads(): void
    {
        $this->open('6.4');

        $this->resetWithBreezeCallback('editor1', 'pb-new-secret');

        $this->assertStringStartsWith('$2y$', $this->storedHash('editor1'));
        $this->assertStoredHashIsWordPressReadable('editor1', 'pb-new-secret', 'wp64.json');
        $this->assertTrue($this->attempt('username', 'editor1', 'pb-new-secret'));
    }

    /**
     * @group TC-073
     */
    #[Group('TC-073')]
    public function test_a_reset_through_the_trait_writes_the_sites_format_on_a_6_8_site(): void
    {
        $this->open('7.1');

        $this->resetWithTrait('editor1', 'pb-new-secret');

        $this->assertStringStartsWith('$wp$2y$', $this->storedHash('editor1'));
        $this->assertStoredHashIsWordPressReadable('editor1', 'pb-new-secret', 'wp71.json');
    }

    /**
     * @group TC-073
     */
    #[Group('TC-073')]
    public function test_a_reset_through_the_trait_writes_phpass_on_an_older_site(): void
    {
        $this->open('6.4');

        $this->resetWithTrait('editor1', 'pb-new-secret');

        $this->assertStringStartsWith('$P$', $this->storedHash('editor1'));
        $this->assertStoredHashIsWordPressReadable('editor1', 'pb-new-secret', 'wp64.json');
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_rehash_on_login_moves_a_phpass_user_to_wp_bcrypt_on_a_6_8_site(): void
    {
        $this->open('7.1');
        $this->setPhpassHash('editor1', 'pb-editor1-pass');
        $this->app['config']->set('pressbridge.auth.rehash_on_login', true);
        $this->app['config']->set('hashing.rehash_on_login', false);

        $this->assertTrue($this->attempt('username', 'editor1', 'pb-editor1-pass'));

        $this->assertStringStartsWith('$wp$2y$', $this->storedHash('editor1'));
        $this->assertTrue((new WordPressHasher)->check('pb-editor1-pass', $this->storedHash('editor1')));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_a_phpass_hash_is_left_alone_when_rehash_on_login_is_off(): void
    {
        $this->open('7.1');
        $this->setPhpassHash('editor1', 'pb-editor1-pass');
        $before = $this->storedHash('editor1');
        $this->app['config']->set('pressbridge.auth.rehash_on_login', false);
        $this->app['config']->set('hashing.rehash_on_login', true);

        $this->assertTrue($this->attempt('username', 'editor1', 'pb-editor1-pass'));

        $this->assertSame($before, $this->storedHash('editor1'));
    }

    /**
     * @group TC-068
     */
    #[Group('TC-068')]
    public function test_rehash_on_login_keeps_phpass_on_an_older_site(): void
    {
        $this->open('6.4');
        $before = $this->storedHash('editor1');
        $this->app['config']->set('pressbridge.auth.rehash_on_login', true);
        $this->app['config']->set('hashing.rehash_on_login', true);

        $this->assertTrue($this->attempt('username', 'editor1', 'pb-editor1-pass'));

        $this->assertStringStartsWith('$P$', $this->storedHash('editor1'));
        $this->assertSame($before, $this->storedHash('editor1'));
    }

    /**
     * @group TC-078
     */
    #[Group('TC-078')]
    public function test_multisite_spam_and_deleted_users_are_refused(): void
    {
        $this->open('multisite');
        $provider = Auth::guard()->getProvider();

        foreach (['spammer1', 'deleted1'] as $login) {
            $this->assertGreaterThan(0, $this->userId($login));
            $this->assertTrue((new WordPressHasher)->check('pb-'.$login.'-pass', $this->storedHash($login)));
            $this->assertFalse($this->attempt('username', $login, 'pb-'.$login.'-pass'), $login.' must be refused');
            $this->assertFalse(Auth::guard()->check());
            $this->assertNull($provider->retrieveById($this->userId($login)));
        }

        $this->assertTrue($this->attempt('username', 'editor1', 'pb-editor1-pass'));
        $this->assertNotNull($provider->retrieveById($this->userId('editor1')));
    }

    private function setPhpassHash(string $login, string $plain): void
    {
        $this->wp()->table('users')->where('user_login', $login)->update([
            'user_pass' => (new WordPressHasher(WordPressHasher::FORMAT_PHPASS))->make($plain),
        ]);
        HashFormat::flush();
    }
}
