<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Laravel\Auth;

use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Events\Dispatcher;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Laravel\Auth\ResetsPasswords;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\PasswordResetController;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use stdClass;

/**
 * @group TC-073
 */
#[Group('TC-073')]
class ResetsPasswordsTest extends TestCase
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

        $this->connection()->table('users')->insert([
            'ID' => 7, 'user_login' => 'ada', 'user_email' => 'ada@example.com',
            'user_pass' => (new WordPressHasher)->make('old-pass'), 'user_activation_key' => 'pending',
        ]);
        $this->connection()->table('usermeta')->insert(['user_id' => 7, 'meta_key' => self::KEY, 'meta_value' => 'old-token']);
    }

    protected function tearDown(): void
    {
        $container = Container::getInstance();

        foreach (['auth', 'events'] as $abstract) {
            $container->forgetInstance($abstract);
            unset($container[$abstract]);
        }

        User::flushEventListeners();
        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    private function connection(): Connection
    {
        return $this->capsule->getConnection('wordpress');
    }

    private function storedToken(): ?string
    {
        $value = $this->connection()->table('usermeta')->where('user_id', 7)->where('meta_key', self::KEY)->value('meta_value');

        return $value === null ? null : (string) $value;
    }

    public function test_reset_stores_a_hash_wordpress_accepts_and_logs_the_user_in(): void
    {
        $guard = new FakeGuard;
        $controller = new ResetController($guard);

        $controller->reset(User::findOrFail(7), 'new-pass');

        $row = $this->connection()->table('users')->where('ID', 7)->first();
        $this->assertNotNull($row);
        $this->assertTrue((new WordPressHasher)->check('new-pass', $row->user_pass));
        $this->assertFalse((new WordPressHasher)->check('old-pass', $row->user_pass));
        $this->assertStringStartsWith('$P$', $row->user_pass);
        $this->assertSame('', $row->user_activation_key);

        // Stored as "<token>|<fingerprint of the new hash>".
        $stored = $this->storedToken();
        $this->assertNotNull($stored);
        $this->assertNotSame('old-token', $stored);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{60}\|[0-9a-f]{32}$/', $stored);
        $this->assertSame(substr($stored, 0, 60), User::findOrFail(7)->getRememberToken());

        $this->assertCount(1, $guard->logins);
        $this->assertSame(7, $guard->logins[0]->getAuthIdentifier());
    }

    public function test_a_password_that_looks_like_a_hash_is_still_hashed(): void
    {
        $lookalike = (new WordPressHasher)->make('something');
        $controller = new ResetController(new FakeGuard);

        $controller->reset(User::findOrFail(7), $lookalike);

        $stored = (string) $this->connection()->table('users')->where('ID', 7)->value('user_pass');
        $this->assertNotSame($lookalike, $stored);
        $this->assertTrue((new WordPressHasher)->check($lookalike, $stored));
    }

    public function test_reset_dispatches_the_password_reset_event_when_events_are_bound(): void
    {
        $events = new Dispatcher(new Container);
        $seen = [];
        $events->listen(PasswordReset::class, static function (PasswordReset $event) use (&$seen): void {
            $seen[] = $event->user;
        });
        Container::getInstance()->instance('events', $events);

        (new ResetController(new FakeGuard))->reset(User::findOrFail(7), 'new-pass');

        $this->assertCount(1, $seen);
    }

    public function test_without_a_guard_method_the_auth_manager_guard_is_used(): void
    {
        $guard = new FakeGuard;
        $manager = new class($guard)
        {
            public function __construct(public FakeGuard $guard) {}

            public function guard(): FakeGuard
            {
                return $this->guard;
            }
        };
        Container::getInstance()->instance('auth', $manager);

        (new PasswordResetController)->reset(User::findOrFail(7), 'new-pass');

        $this->assertCount(1, $guard->logins);
        $this->assertTrue((new WordPressHasher)->check('new-pass', (string) $this->connection()->table('users')->where('ID', 7)->value('user_pass')));
    }

    public function test_a_spam_or_deleted_user_is_refused_and_nothing_changes(): void
    {
        $pdo = $this->connection()->getPdo();
        $pdo->exec('ALTER TABLE wp_users ADD COLUMN spam INTEGER NOT NULL DEFAULT 0');
        $pdo->exec('ALTER TABLE wp_users ADD COLUMN deleted INTEGER NOT NULL DEFAULT 0');
        $before = (string) $this->connection()->table('users')->where('ID', 7)->value('user_pass');

        foreach (['spam', 'deleted'] as $flag) {
            $this->connection()->table('users')->where('ID', 7)->update(['spam' => 0, 'deleted' => 0, $flag => 1]);
            $events = new Dispatcher(new Container);
            $fired = 0;
            $events->listen(PasswordReset::class, static function () use (&$fired): void {
                $fired++;
            });
            Container::getInstance()->instance('events', $events);
            $guard = new FakeGuard;
            $thrown = null;

            try {
                (new ResetController($guard))->reset(User::findOrFail(7), 'S3cr3t-sentinel-value');
            } catch (InvalidArgumentException $e) {
                $thrown = $e;
            }

            $this->assertInstanceOf(InvalidArgumentException::class, $thrown);
            $this->assertStringNotContainsString('S3cr3t-sentinel-value', $thrown->getMessage());
            $this->assertSame($before, (string) $this->connection()->table('users')->where('ID', 7)->value('user_pass'));
            $this->assertSame('old-token', $this->storedToken());
            $this->assertSame(0, $fired);
            $this->assertSame([], $guard->logins);
        }
    }

    public function test_a_cancelled_save_stops_before_the_event_and_the_login(): void
    {
        User::saving(static fn (): bool => false);
        $events = new Dispatcher(new Container);
        $fired = 0;
        $events->listen(PasswordReset::class, static function () use (&$fired): void {
            $fired++;
        });
        Container::getInstance()->instance('events', $events);
        $guard = new FakeGuard;
        $before = (string) $this->connection()->table('users')->where('ID', 7)->value('user_pass');

        (new ResetController($guard))->reset(User::findOrFail(7), 'new-pass');

        $this->assertSame($before, (string) $this->connection()->table('users')->where('ID', 7)->value('user_pass'));
        $this->assertSame('old-token', $this->storedToken());
        $this->assertSame(0, $fired);
        $this->assertSame([], $guard->logins);
    }

    public function test_a_user_that_is_not_a_pressbridge_user_is_refused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new ResetController(new FakeGuard))->reset(new stdClass, 'S3cr3t-sentinel-value');
    }

    public function test_the_trait_does_not_define_guard(): void
    {
        $trait = new ReflectionClass(ResetsPasswords::class);

        $this->assertTrue($trait->isTrait());
        $this->assertFalse($trait->hasMethod('guard'));
        $this->assertFalse(method_exists(ResetsPasswords::class, 'guard'));
        $this->assertTrue($trait->hasMethod('resetPassword'));
    }

    public function test_it_combines_with_laravels_trait_without_a_collision(): void
    {
        $guard = new FakeGuard;
        $controller = new LaravelStyleResetController($guard);

        $controller->reset(User::findOrFail(7), 'new-pass');

        $this->assertTrue((new WordPressHasher)->check('new-pass', (string) $this->connection()->table('users')->where('ID', 7)->value('user_pass')));
        $this->assertCount(1, $guard->logins);
    }
}

class FakeGuard
{
    /** @var list<mixed> */
    public array $logins = [];

    public function login(mixed $user, bool $remember = false): void
    {
        $this->logins[] = $user;
    }
}

class ResetController
{
    use ResetsPasswords;

    public function __construct(private FakeGuard $guard) {}

    protected function guard(): FakeGuard
    {
        return $this->guard;
    }

    public function reset(mixed $user, string $password): void
    {
        $this->resetPassword($user, $password);
    }
}

/**
 * Stands in for Laravel's own ResetsPasswords trait (laravel/ui), which
 * defines both guard() and resetPassword().
 */
trait StandInLaravelResetsPasswords
{
    protected function resetPassword(mixed $user, string $password): void
    {
        throw new \LogicException('The stand-in reset must not run.');
    }

    protected function guard(): FakeGuard
    {
        return $this->guard;
    }
}

class LaravelStyleResetController
{
    use ResetsPasswords, StandInLaravelResetsPasswords {
        ResetsPasswords::resetPassword insteadof StandInLaravelResetsPasswords;
    }

    public function __construct(private FakeGuard $guard) {}

    public function reset(mixed $user, string $password): void
    {
        $this->resetPassword($user, $password);
    }
}
