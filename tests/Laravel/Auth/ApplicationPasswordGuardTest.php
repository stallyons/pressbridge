<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel\Auth;

use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\EloquentUserProvider;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Container\Container;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Database\Connection;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Laravel\Auth\ApplicationPasswordGuard;
use Stallyons\PressBridge\Laravel\Auth\AuthUserProvider;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Laravel\TestCase;
use Stallyons\PressBridge\Tests\Support\LaravelGlobals;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Throwable;

/**
 * The stateless HTTP Basic guard that accepts WordPress application
 * passwords, on an in-memory SQLite WordPress database.
 *
 * @group TC-074
 * @group TC-075
 */
#[Group('TC-074')]
#[Group('TC-075')]
class ApplicationPasswordGuardTest extends TestCase
{
    private const PLAIN = 'PBfixtureAppPassword0001';

    private const GROUPED = 'PBfi xtur eApp Pass word 0001';

    private const GENERIC = '$generic$JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA7';

    private const UUID = '0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c';

    private const PHPASS_UUID = '1c2d3e4f-5a6b-4c7d-8e9f-0a1b2c3d4e5f';

    private const IP = '203.0.113.9';

    /** The route, over HTTPS: the guard refuses plain HTTP by default. */
    private const URL = 'https://localhost/pb-api';

    /** @var array<string, string> */
    private static array $hashes = [];

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        $config = $app['config'];
        $config->set('database.connections.wordpress', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_']);
        $config->set('pressbridge.connection', 'wordpress');
        $config->set('auth.providers.users', ['driver' => 'pressbridge', 'model' => GuardCountingUser::class]);
        $config->set('auth.providers.eloquent_users', ['driver' => 'eloquent', 'model' => User::class]);
        $config->set('auth.guards.api', ['driver' => 'pressbridge-app-password', 'provider' => 'users']);
        $config->set('auth.guards.wrong', ['driver' => 'pressbridge-app-password', 'provider' => 'eloquent_users']);
    }

    protected function setUp(): void
    {
        parent::setUp();

        HashFormat::flush();
        GuardCountingUser::$checks = 0;

        $pdo = $this->wp()->getPdo();
        WordPressSchema::create($pdo);
        $pdo->exec('ALTER TABLE wp_users ADD COLUMN spam INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE wp_users ADD COLUMN deleted INTEGER NOT NULL DEFAULT 0');

        $this->insertUser(7, 'editor1', 'editor1@example.com');
        $this->insertUser(8, 'spammer', 'spammer@example.com', ['spam' => 1]);
        $this->insertUser(9, 'oldsite', 'oldsite@example.com');

        $this->storeItems(7, [$this->item(self::GENERIC, self::UUID)]);
        $this->storeItems(8, [$this->item(self::GENERIC, self::UUID)]);
        $this->storeItems(9, [$this->item(self::phpass(self::PLAIN), self::PHPASS_UUID)]);

        Route::get('/pb-api', static fn () => ['id' => Auth::id()])->middleware('auth:api');
    }

    protected function tearDown(): void
    {
        HashFormat::flush();
        parent::tearDown();
        LaravelGlobals::forgetPaginationResolvers();
    }

    private static function phpass(string $plain): string
    {
        return self::$hashes[$plain] ??= (new WordPressHasher(WordPressHasher::FORMAT_PHPASS))->make($plain);
    }

    private function wp(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->app['db']->connection('wordpress');

        return $connection;
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function insertUser(int $id, string $login, string $email, array $extra = []): void
    {
        $this->wp()->table('users')->insert(array_merge([
            'ID' => $id, 'user_login' => $login, 'user_email' => $email, 'user_pass' => self::phpass('pb-'.$login.'-pass'),
        ], $extra));
    }

    /**
     * @return array<string, mixed>
     */
    private function item(string $hash, string $uuid): array
    {
        return [
            'uuid' => $uuid, 'app_id' => '', 'name' => 'API client', 'password' => $hash,
            'created' => 1700000000, 'last_used' => null, 'last_ip' => null,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function storeItems(int $userId, array $items): void
    {
        $this->wp()->table('usermeta')->insert([
            'user_id' => $userId, 'meta_key' => '_application_passwords', 'meta_value' => serialize($items),
        ]);
    }

    private function storedItems(int $userId): string
    {
        return (string) $this->wp()->table('usermeta')
            ->where('user_id', $userId)->where('meta_key', '_application_passwords')->value('meta_value');
    }

    private static function basic(string $user, string $password): string
    {
        return 'Basic '.base64_encode($user.':'.$password);
    }

    private function request(?string $authorization, string $ip = self::IP, bool $secure = true): Request
    {
        $server = ['REMOTE_ADDR' => $ip];

        if ($authorization !== null) {
            $server['HTTP_AUTHORIZATION'] = $authorization;
        }

        return Request::create($secure ? self::URL : 'http://localhost/pb-api', 'GET', [], [], [], $server);
    }

    private function provider(): AuthUserProvider
    {
        return new AuthUserProvider(['model' => GuardCountingUser::class]);
    }

    private function guard(?string $authorization): CountingApplicationPasswordGuard
    {
        return new CountingApplicationPasswordGuard($this->provider(), $this->request($authorization));
    }

    public function test_a_grouped_application_password_authenticates_the_user(): void
    {
        $guard = $this->guard(self::basic('editor1', self::GROUPED));

        $user = $guard->user();

        $this->assertInstanceOf(User::class, $user);
        $this->assertSame(7, (int) $user->getAuthIdentifier());
        $this->assertSame(self::UUID, $guard->applicationPassword()['uuid'] ?? null);
        $this->assertArrayNotHasKey('password', (array) $guard->applicationPassword());
        $this->assertTrue($guard->check());
        $this->assertFalse($guard->guest());
        $this->assertSame(7, (int) $guard->id());
        $this->assertTrue($guard->hasUser());
    }

    public function test_the_ungrouped_password_and_the_email_also_work(): void
    {
        $this->assertNotNull($this->guard(self::basic('editor1', self::PLAIN))->user());
        $this->assertNotNull($this->guard(self::basic('editor1@example.com', self::GROUPED))->user());
    }

    public function test_a_phpass_item_authenticates_the_user(): void
    {
        $guard = $this->guard(self::basic('oldsite', self::GROUPED));

        $this->assertSame(9, (int) $guard->id());
        $this->assertSame(self::PHPASS_UUID, $guard->applicationPassword()['uuid'] ?? null);
    }

    public function test_the_account_password_is_refused(): void
    {
        $guard = $this->guard(self::basic('editor1', 'pb-editor1-pass'));

        $this->assertNull($guard->user());
        $this->assertNull($guard->applicationPassword());
        $this->assertFalse($guard->check());
        $this->assertTrue($guard->guest());
        $this->assertNull($guard->id());
        $this->assertSame(0, $guard->dummies);
    }

    public function test_a_wrong_application_password_is_refused(): void
    {
        $this->assertNull($this->guard(self::basic('editor1', 'PBfixtureAppPassword0002'))->user());
    }

    public function test_an_unknown_user_is_refused_after_the_same_kind_of_check(): void
    {
        $guard = $this->guard(self::basic('nobody', self::GROUPED));

        $this->assertNull($guard->user());
        $this->assertSame(1, $guard->dummies);

        // Resolved once per request.
        $guard->user();
        $guard->check();
        $this->assertSame(1, $guard->dummies);
    }

    public function test_an_unknown_user_costs_a_usermeta_read_like_a_known_one(): void
    {
        $known = $this->usermetaQueries(fn () => $this->guard(self::basic('editor1', 'wrong'))->user());
        $unknown = $this->usermetaQueries(fn () => $this->guard(self::basic('nobody', 'wrong'))->user());

        $this->assertCount(1, $known);
        $this->assertCount(1, $unknown);
        $this->assertSame(
            (string) preg_replace('/\d+/', 'N', $known[0]['query']),
            (string) preg_replace('/\d+/', 'N', $unknown[0]['query']),
            'the dummy read has the same shape as the real one'
        );
        $this->assertContains('_application_passwords', $unknown[0]['bindings']);
        $this->assertContains(0, $unknown[0]['bindings']);
    }

    public function test_a_login_that_is_not_utf_8_runs_no_query(): void
    {
        $guard = $this->guard('Basic '.base64_encode("\xE9diteur:".self::PLAIN));

        $this->assertSame([], $this->usermetaQueries(fn () => $guard->user(), false));
        $this->assertSame(0, $guard->dummies);
    }

    /**
     * The queries run on the WordPress connection (only the usermeta ones by default).
     *
     * @return list<array{query: string, bindings: array<int, mixed>}>
     */
    private function usermetaQueries(callable $run, bool $usermetaOnly = true): array
    {
        $this->wp()->flushQueryLog();
        $this->wp()->enableQueryLog();
        $run();
        $log = $this->wp()->getQueryLog();
        $this->wp()->disableQueryLog();

        $queries = [];

        foreach ($log as $entry) {
            if (! $usermetaOnly || str_contains($entry['query'], 'usermeta')) {
                $queries[] = ['query' => $entry['query'], 'bindings' => $entry['bindings']];
            }
        }

        return $queries;
    }

    public function test_a_spam_user_is_refused_after_the_password_was_checked(): void
    {
        $this->app['config']->set('pressbridge.auth.application_passwords.update_last_used', true);
        $before = $this->storedItems(8);
        $guard = $this->guard(self::basic('spammer', self::GROUPED));

        $this->assertNull($guard->user());
        $this->assertNull($guard->applicationPassword());
        $this->assertSame(1, GuardCountingUser::$checks);
        $this->assertSame(0, $guard->dummies);
        $this->assertSame($before, $this->storedItems(8), 'a refused user is never recorded as using the password');
    }

    /**
     * @return array<string, array{string|null}>
     */
    public static function malformedHeaders(): array
    {
        return [
            'no header' => [null],
            'empty header' => [''],
            'scheme only' => ['Basic'],
            'scheme and space' => ['Basic '],
            'invalid base64' => ['Basic !!!not-base64***'],
            'no colon' => ['Basic '.base64_encode('editor1'.self::PLAIN)],
            'empty user' => ['Basic '.base64_encode(':'.self::PLAIN)],
            'empty password' => ['Basic '.base64_encode('editor1:')],
            'symbols only' => ['Basic '.base64_encode('editor1:- -- ---')],
            'bearer scheme' => ['Bearer x'],
            'login not utf-8' => ['Basic '.base64_encode("edit\xC3\x28or1:".self::PLAIN)],
            'login with a lone latin-1 byte' => ['Basic '.base64_encode("\xE9diteur:".self::PLAIN)],
            'bearer with basic credentials' => ['Bearer '.base64_encode('editor1:'.self::PLAIN)],
            'basic inside another value' => ['xBasic '.base64_encode('editor1:'.self::PLAIN)],
        ];
    }

    /**
     * @dataProvider malformedHeaders
     */
    #[DataProvider('malformedHeaders')]
    public function test_a_malformed_header_gives_no_user_without_throwing(?string $header): void
    {
        $guard = $this->guard($header);

        $this->assertNull($guard->user());
        $this->assertFalse($guard->check());
        $this->assertNull($guard->applicationPassword());
    }

    public function test_the_scheme_name_is_case_insensitive(): void
    {
        $this->assertNotNull($this->guard('basic '.base64_encode('editor1:'.self::PLAIN))->user());
    }

    public function test_a_password_containing_a_colon_is_kept_whole(): void
    {
        // Split on the first colon only: "PBfi:xtur..." still strips to the password.
        $this->assertNotNull($this->guard(self::basic('editor1', 'PBfi:xtur:eApp:Pass:word:0001'))->user());
    }

    public function test_without_a_request_there_is_no_user(): void
    {
        $guard = new ApplicationPasswordGuard($this->provider());

        $this->assertNull($guard->user());
        $this->assertTrue($guard->guest());
    }

    public function test_validate_checks_credentials_without_setting_the_user(): void
    {
        $guard = $this->guard(null);

        $this->assertTrue($guard->validate(['username' => 'editor1', 'password' => self::GROUPED]));
        $this->assertFalse($guard->hasUser());
        $this->assertFalse($guard->validate(['username' => 'editor1', 'password' => 'pb-editor1-pass']));
        $this->assertFalse($guard->validate(['username' => 'spammer', 'password' => self::GROUPED]));
        $this->assertFalse($guard->validate(['username' => 'nobody', 'password' => self::GROUPED]));
        $this->assertSame(1, $guard->dummies);
        $this->assertFalse($guard->validate([]));
        $this->assertFalse($guard->validate(['username' => 'editor1']));
        $this->assertFalse($guard->validate(['username' => ['editor1'], 'password' => self::GROUPED]));
        $this->assertFalse($guard->validate(['username' => 'editor1', 'password' => 123]));
        $this->assertFalse($guard->validate(['username' => 'editor1', 'password' => '']));
        $this->assertFalse($guard->validate(['username' => "\xE9diteur", 'password' => self::GROUPED]));
        $this->assertSame(1, $guard->dummies, 'an empty password or a non-UTF-8 login does no lookup work');
        $this->assertFalse($guard->hasUser());
        $this->assertNull($guard->user());
    }

    public function test_validate_never_records_use(): void
    {
        $this->app['config']->set('pressbridge.auth.application_passwords.update_last_used', true);
        $before = $this->storedItems(7);

        $this->assertTrue($this->guard(null)->validate(['username' => 'editor1', 'password' => self::PLAIN]));
        $this->assertSame($before, $this->storedItems(7));
    }

    public function test_set_user_sets_the_user(): void
    {
        $guard = $this->guard(null);
        $user = User::query()->findOrFail(9);

        $this->assertSame($guard, $guard->setUser($user));
        $this->assertSame($user, $guard->user());
        $this->assertTrue($guard->hasUser());
        $this->assertNull($guard->applicationPassword());
    }

    public function test_set_request_resets_the_resolved_user(): void
    {
        $guard = $this->guard(self::basic('editor1', self::GROUPED));
        $this->assertSame(7, (int) $guard->id());

        $this->assertSame($guard, $guard->setRequest($this->request(self::basic('editor1', 'wrong'))));
        $this->assertFalse($guard->hasUser());
        $this->assertNull($guard->user());
        $this->assertNull($guard->applicationPassword());

        $guard->setRequest($this->request(self::basic('oldsite', self::PLAIN)));
        $this->assertSame(9, (int) $guard->id());
        $this->assertSame(self::PHPASS_UUID, $guard->applicationPassword()['uuid'] ?? null);
    }

    public function test_the_request_ip_is_recorded_when_recording_is_on(): void
    {
        $this->app['config']->set('pressbridge.auth.application_passwords.update_last_used', true);

        $this->assertNotNull($this->guard(self::basic('editor1', self::GROUPED))->user());

        $items = unserialize($this->storedItems(7));
        $this->assertIsArray($items);
        $this->assertSame(self::IP, $items[0]['last_ip']);
        $this->assertIsInt($items[0]['last_used']);
    }

    public function test_nothing_is_recorded_when_recording_is_off(): void
    {
        $before = $this->storedItems(7);

        $this->assertNotNull($this->guard(self::basic('editor1', self::GROUPED))->user());
        $this->assertSame($before, $this->storedItems(7));
    }

    public function test_the_driver_creates_the_guard(): void
    {
        $guard = Auth::guard('api');

        $this->assertInstanceOf(ApplicationPasswordGuard::class, $guard);
        $this->assertNull($guard->user());
    }

    /**
     * Newer Laravel versions re-scope a driver callback to the auth manager
     * before calling it, so the callback must not rely on self::. This binds
     * it the same way on every version.
     */
    public function test_the_driver_callback_works_when_scoped_to_the_auth_manager(): void
    {
        $auth = $this->app->make('auth');
        $creators = new \ReflectionProperty($auth, 'customCreators');
        $creators->setAccessible(true);
        $callback = $creators->getValue($auth)['pressbridge-app-password'];

        $scoped = \Closure::bind($callback, null, get_class($auth));
        $this->assertInstanceOf(\Closure::class, $scoped);

        $guard = $scoped($this->app, 'api', $this->app['config']->get('auth.guards.api'));

        $this->assertInstanceOf(ApplicationPasswordGuard::class, $guard);
    }

    public function test_a_provider_of_another_class_is_refused_naming_the_class(): void
    {
        try {
            Auth::guard('wrong');
            $this->fail('No exception was thrown.');
        } catch (Throwable $e) {
            $this->assertInstanceOf(InvalidArgumentException::class, $e);
            $this->assertStringContainsString(EloquentUserProvider::class, $e->getMessage());
            $this->assertStringContainsString(AuthUserProvider::class, $e->getMessage());
        }
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_plain_http_request_is_refused_before_any_work(): void
    {
        $queries = $this->usermetaQueries(function (): void {
            $guard = new CountingApplicationPasswordGuard($this->provider(), $this->request(self::basic('editor1', self::GROUPED), self::IP, false));

            $this->assertNull($guard->user());
            $this->assertSame(0, $guard->dummies);
        }, false);

        $this->assertSame([], $queries);
        $this->assertSame(0, GuardCountingUser::$checks);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_plain_http_route_request_gets_a_401(): void
    {
        $this->withHeaders(['Authorization' => self::basic('editor1', self::GROUPED)])
            ->getJson('http://localhost/pb-api')
            ->assertStatus(401);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_an_https_request_is_accepted(): void
    {
        $request = $this->request(self::basic('editor1', self::GROUPED));
        $this->assertTrue($request->isSecure());

        $this->assertSame(7, (int) (new ApplicationPasswordGuard($this->provider(), $request))->id());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_plain_http_is_accepted_when_require_https_is_off(): void
    {
        $this->app['config']->set('pressbridge.auth.application_passwords.require_https', false);

        $guard = new ApplicationPasswordGuard($this->provider(), $this->request(self::basic('editor1', self::GROUPED), self::IP, false));

        $this->assertSame(7, (int) $guard->id());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_plain_http_is_accepted_in_the_local_environment(): void
    {
        $this->app['env'] = 'local';
        $this->app->instance('request', $this->request(self::basic('editor1', self::GROUPED), self::IP, false));

        $this->assertSame(7, (int) Auth::guard('api')->id());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_the_environment_is_read_from_the_app_the_guard_was_built_with(): void
    {
        // The global container says local; the guard's own app does not.
        $this->app['env'] = 'local';
        $production = new LocalOnlyApp(false);
        $production->instance('request', $this->request(self::basic('editor1', self::GROUPED), self::IP, false));

        $guard = ApplicationPasswordGuard::fromAuthManager($this->app->make('auth'), $production, $this->app['config']->get('auth.guards.api'));
        $this->assertNull($guard->user());

        // And the other way round.
        $this->app['env'] = 'production';
        $local = new LocalOnlyApp(true);
        $local->instance('request', $this->request(self::basic('editor1', self::GROUPED), self::IP, false));

        $guard = ApplicationPasswordGuard::fromAuthManager($this->app->make('auth'), $local, $this->app['config']->get('auth.guards.api'));
        $this->assertSame(7, (int) $guard->id());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_guard_built_without_an_app_requires_https(): void
    {
        $this->app['env'] = 'local';

        $guard = new ApplicationPasswordGuard($this->provider(), $this->request(self::basic('editor1', self::GROUPED), self::IP, false));

        $this->assertNull($guard->user());
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_an_over_long_password_makes_no_item_checks(): void
    {
        $guard = $this->guard(self::basic('editor1', str_repeat('a', 4000)));

        $this->assertNull($guard->user());
        $this->assertSame(0, GuardCountingUser::$checks);
        $this->assertSame(1, $guard->dummies, 'the miss path runs, so the timing matches a miss');

        $this->assertNull(GuardCountingUser::findOrFail(9)->checkApplicationPassword(str_repeat('a', 4000)));
        $this->assertSame(0, GuardCountingUser::$checks);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_the_length_cap_counts_the_stripped_password(): void
    {
        // 64 characters once stripped, written in groups of four: still checked.
        $grouped = trim(chunk_split(str_repeat('a', 64), 4, ' '));
        $this->assertGreaterThan(64, strlen($grouped));
        $this->assertNull($this->guard(self::basic('editor1', $grouped))->user());
        $this->assertSame(1, GuardCountingUser::$checks);

        // 65 characters once stripped: refused before any item check.
        GuardCountingUser::$checks = 0;
        $this->assertNull($this->guard(self::basic('editor1', str_repeat('a', 65)))->user());
        $this->assertSame(0, GuardCountingUser::$checks);

        // The 24-character password in its grouped 29-character form passes.
        $this->assertNotNull($this->guard(self::basic('editor1', self::GROUPED))->user());
    }

    public function test_a_route_behind_auth_api_accepts_the_application_password(): void
    {
        $this->withHeaders(['Authorization' => self::basic('editor1', self::GROUPED)])
            ->getJson(self::URL)
            ->assertOk()
            ->assertExactJson(['id' => 7]);
    }

    public function test_a_route_behind_auth_api_refuses_a_missing_or_wrong_password(): void
    {
        $this->getJson(self::URL)->assertStatus(401);
        $this->withHeaders(['Authorization' => self::basic('editor1', 'pb-editor1-pass')])
            ->getJson(self::URL)
            ->assertStatus(401);
    }

    public function test_the_guard_follows_the_current_request(): void
    {
        $this->withHeaders(['Authorization' => self::basic('editor1', self::GROUPED)])->getJson(self::URL)->assertOk();
        $this->flushHeaders();
        $this->getJson(self::URL)->assertStatus(401);
        $this->withHeaders(['Authorization' => self::basic('oldsite', self::GROUPED)])
            ->getJson(self::URL)
            ->assertOk()
            ->assertExactJson(['id' => 9]);
    }

    public function test_the_documented_handler_adds_a_basic_challenge(): void
    {
        // The exception handler snippet from the README.
        $this->app->make(ExceptionHandler::class)->renderable(function (AuthenticationException $e, Request $request) {
            if (in_array('api', $e->guards(), true)) {
                return response()->json(['message' => $e->getMessage()], 401, ['WWW-Authenticate' => 'Basic realm="API"']);
            }

            return null;
        });

        $this->getJson(self::URL)
            ->assertStatus(401)
            ->assertHeader('WWW-Authenticate', 'Basic realm="API"');
    }

    public function test_the_documented_laravel_11_setup_gives_plain_clients_a_401(): void
    {
        $handler = $this->app->make(ExceptionHandler::class);

        if (! class_exists(Middleware::class) || ! method_exists($handler, 'shouldRenderJsonWhen')) {
            $this->markTestSkipped('Laravel 11+ application configuration only.');
        }

        // Without the setup, a client that does not ask for JSON hits the missing login route.
        $this->get(self::URL)->assertStatus(500);

        // The README's bootstrap/app.php setup, with this test's route standing in for api/*.
        Authenticate::redirectUsing(static fn (Request $request) => $request->is('pb-api') ? null : route('login'));
        $handler->shouldRenderJsonWhen(static fn (Request $request) => $request->is('pb-api') || $request->expectsJson());

        try {
            $this->get(self::URL)->assertStatus(401)->assertExactJson(['message' => 'Unauthenticated.']);
            $this->withHeaders(['Authorization' => self::basic('editor1', self::GROUPED)])->get(self::URL)->assertOk();
        } finally {
            Authenticate::redirectUsing(static fn () => route('login'));
        }
    }
}

/**
 * Counts the work done for a login that matched no user.
 */
class CountingApplicationPasswordGuard extends ApplicationPasswordGuard
{
    public int $dummies = 0;

    protected function checkWithoutUser(#[\SensitiveParameter] string $password): void
    {
        $this->dummies++;
        parent::checkWithoutUser($password);
    }
}

/**
 * Counts the stored application password hashes checked.
 */
class GuardCountingUser extends User
{
    public static int $checks = 0;

    /**
     * @param  mixed  $stored
     */
    protected function applicationPasswordMatches(#[\SensitiveParameter] string $plain, #[\SensitiveParameter] $stored): bool
    {
        self::$checks++;

        return parent::applicationPasswordMatches($plain, $stored);
    }
}

/**
 * A container that reports a fixed environment, standing in for the app a
 * guard is built with.
 */
class LocalOnlyApp extends Container
{
    public function __construct(private bool $local) {}

    /**
     * @param  string|array<int, string>  ...$environments
     */
    public function environment(...$environments): string|bool
    {
        $current = $this->local ? 'local' : 'production';

        return $environments === [] ? $current : in_array($current, $environments, true);
    }
}
