<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Orchestra\Testbench\TestCase as Orchestra;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\LaravelGlobals;
use Stallyons\PressBridge\Tests\Support\UsesTestDatabase;

/**
 * API requests authenticated with the application password real WordPress
 * stored for editor1 (plaintext "PBfixtureAppPassword0001", shown by
 * WordPress in groups of four). Fixtures before 6.8 hold it as phpass,
 * 6.8 and later as "$generic$"; 4.9 has none.
 *
 * A Testbench app whose "wordpress" connection points at the loaded
 * fixture; each test runs in a transaction that is rolled back. Like the
 * other integration tests it skips without a database.
 */
class ApplicationPasswordFixtureTest extends Orchestra
{
    use UsesTestDatabase;

    private const KEY = '_application_passwords';

    private const GROUPED = 'PBfi xtur eApp Pass word 0001';

    private const UUID = '0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c';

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
        Route::get('/pb-api/me', static fn () => ['login' => Auth::user()?->getAttribute('user_login')])->middleware('auth:api');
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
        $config->set('app.key', 'base64:'.base64_encode(str_repeat('k', 32)));
        $config->set('pressbridge.connection', 'wordpress');
        $config->set('auth.providers.users', ['driver' => 'pressbridge', 'model' => User::class]);
        $config->set('auth.guards.api', ['driver' => 'pressbridge-app-password', 'provider' => 'users']);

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

    private function storedItems(): ?string
    {
        $id = $this->wp()->table('users')->where('user_login', 'editor1')->value('ID');
        $value = $this->wp()->table('usermeta')
            ->where('user_id', $id)->where('meta_key', self::KEY)->orderBy('umeta_id')->value('meta_value');

        return is_string($value) ? $value : null;
    }

    private function storedHash(): string
    {
        $items = unserialize((string) $this->storedItems());
        $this->assertIsArray($items);
        $this->assertSame(self::UUID, $items[0]['uuid'] ?? null);

        return (string) $items[0]['password'];
    }

    private function basicGet(string $login, string $password): TestResponse
    {
        return $this->withHeaders(['Authorization' => 'Basic '.base64_encode($login.':'.$password)])->getJson('https://localhost/pb-api/me');
    }

    private function assertAcceptedOverHttp(): void
    {
        $this->basicGet('editor1', self::GROUPED)->assertOk()->assertExactJson(['login' => 'editor1']);
        $this->basicGet('editor1@pressbridge.test', self::GROUPED)->assertOk()->assertExactJson(['login' => 'editor1']);
        $this->basicGet('editor1', 'pb-editor1-pass')->assertStatus(401);
        $this->basicGet('editor1', 'PBfi xtur eApp Pass word 0002')->assertStatus(401);
        $this->basicGet('nobody', self::GROUPED)->assertStatus(401);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function phpassSites(): array
    {
        return ['5.6' => ['5.6'], '6.4' => ['6.4']];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function fastHashSites(): array
    {
        return ['6.8' => ['6.8'], '7.1' => ['7.1']];
    }

    /**
     * @group TC-075
     *
     * @dataProvider phpassSites
     */
    #[Group('TC-075')]
    #[DataProvider('phpassSites')]
    public function test_a_phpass_application_password_opens_an_api_route(string $label): void
    {
        $this->open($label);

        $this->assertStringStartsWith('$P$', $this->storedHash());
        $this->assertAcceptedOverHttp();
    }

    /**
     * @group TC-074
     *
     * @dataProvider fastHashSites
     */
    #[Group('TC-074')]
    #[DataProvider('fastHashSites')]
    public function test_a_generic_application_password_opens_an_api_route(string $label): void
    {
        $this->open($label);

        $this->assertStringStartsWith('$generic$', $this->storedHash());
        $this->assertAcceptedOverHttp();
    }

    /**
     * @group TC-074
     */
    #[Group('TC-074')]
    public function test_a_site_without_application_passwords_refuses_the_request(): void
    {
        $this->open('4.9');

        $this->assertNull($this->storedItems());
        $this->basicGet('editor1', self::GROUPED)->assertStatus(401);
        $this->basicGet('editor1', 'pb-editor1-pass')->assertStatus(401);
    }

    /**
     * @group TC-076
     */
    #[Group('TC-076')]
    public function test_with_recording_off_the_meta_row_is_untouched(): void
    {
        $this->open('7.1');
        $this->app['config']->set('pressbridge.auth.application_passwords.update_last_used', false);
        $before = $this->storedItems();

        $this->basicGet('editor1', self::GROUPED)->assertOk();

        $this->assertSame($before, $this->storedItems());
    }

    /**
     * @group TC-076
     */
    #[Group('TC-076')]
    public function test_with_recording_on_last_used_and_last_ip_are_written(): void
    {
        $this->open('7.1');
        $this->app['config']->set('pressbridge.auth.application_passwords.update_last_used', true);
        $before = unserialize((string) $this->storedItems());
        $this->assertIsArray($before);
        $started = time();

        $this->basicGet('editor1', self::GROUPED)->assertOk();

        $after = unserialize((string) $this->storedItems());
        $this->assertIsArray($after);
        $this->assertCount(count($before), $after);
        $this->assertSame('127.0.0.1', $after[0]['last_ip']);
        $this->assertIsInt($after[0]['last_used']);
        $this->assertGreaterThanOrEqual($started, $after[0]['last_used']);

        unset($before[0]['last_used'], $before[0]['last_ip'], $after[0]['last_used'], $after[0]['last_ip']);
        $this->assertSame($before, $after);
    }
}
