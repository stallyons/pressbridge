<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * @group TC-073
 */
#[Group('TC-073')]
class UserAuthenticatableTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        HashFormat::flush();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());

        $this->capsule->getConnection('wordpress')->table('users')->insert([
            'ID' => 7, 'user_login' => 'ada', 'user_pass' => '$P$B0y7aLDDIrpfWEWtDaHG//XQ/HJ8jK.',
            'user_email' => 'ada@example.com',
        ]);
    }

    protected function tearDown(): void
    {
        $container = Container::getInstance();
        $container->forgetInstance(Dispatcher::class);
        unset($container[Dispatcher::class]);

        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    public function test_the_user_is_authenticatable_and_can_reset_its_password(): void
    {
        $user = new User;

        $this->assertInstanceOf(Authenticatable::class, $user);
        $this->assertInstanceOf(CanResetPassword::class, $user);
    }

    public function test_identifier_name_and_value(): void
    {
        $user = User::findOrFail(7);

        $this->assertSame('ID', $user->getAuthIdentifierName());
        $this->assertSame(7, (int) $user->getAuthIdentifier());
    }

    public function test_auth_password_is_the_stored_hash(): void
    {
        $user = User::findOrFail(7);

        $this->assertSame('user_pass', $user->getAuthPasswordName());
        $this->assertSame('$P$B0y7aLDDIrpfWEWtDaHG//XQ/HJ8jK.', $user->getAuthPassword());
        $this->assertNull($user->password);
    }

    public function test_auth_password_is_empty_without_a_stored_hash(): void
    {
        $this->assertSame('', (new User)->getAuthPassword());
    }

    public function test_email_for_password_reset_is_the_user_email(): void
    {
        $this->assertSame('ada@example.com', User::findOrFail(7)->getEmailForPasswordReset());
    }

    public function test_mail_notifications_route_to_the_user_email_and_others_to_nothing(): void
    {
        $user = User::findOrFail(7);

        $this->assertSame('ada@example.com', $user->routeNotificationFor('mail'));
        $this->assertNull($user->routeNotificationFor('database'));
    }

    public function test_reset_notification_does_nothing_without_a_dispatcher(): void
    {
        $this->assertFalse(Container::getInstance()->bound(Dispatcher::class));

        User::findOrFail(7)->sendPasswordResetNotification('t');

        $this->addToAssertionCount(1);
    }

    /**
     * Without a bound dispatcher the notification class is never autoloaded:
     * with illuminate/auth but not illuminate/notifications installed, loading
     * it would be fatal (its parent class is missing).
     *
     * @runInSeparateProcess
     */
    #[RunInSeparateProcess]
    public function test_reset_notification_does_not_load_the_notification_class_without_a_dispatcher(): void
    {
        $requested = [];
        $spy = static function (string $class) use (&$requested): void {
            $requested[] = $class;
        };
        spl_autoload_register($spy, true, true);

        try {
            $this->assertFalse(class_exists(ResetPassword::class, false));

            User::findOrFail(7)->sendPasswordResetNotification('t');
        } finally {
            spl_autoload_unregister($spy);
        }

        $this->assertNotContains(ResetPassword::class, $requested);
        $this->assertFalse(class_exists(ResetPassword::class, false));
    }

    public function test_reset_notification_goes_through_the_bound_dispatcher(): void
    {
        if (! class_exists(ResetPassword::class)) {
            $this->markTestSkipped('illuminate/auth is not installed.');
        }

        $dispatcher = new class implements Dispatcher
        {
            /** @var list<array{mixed, mixed}> */
            public array $sent = [];

            public function send($notifiables, $notification)
            {
                $this->sent[] = [$notifiables, $notification];
            }

            public function sendNow($notifiables, $notification, ?array $channels = null)
            {
                $this->sent[] = [$notifiables, $notification];
            }
        };
        Container::getInstance()->instance(Dispatcher::class, $dispatcher);

        $user = User::findOrFail(7);
        $user->sendPasswordResetNotification('t');

        $this->assertCount(1, $dispatcher->sent);
        $this->assertSame($user, $dispatcher->sent[0][0]);
        $this->assertInstanceOf(ResetPassword::class, $dispatcher->sent[0][1]);
        $this->assertSame('t', $dispatcher->sent[0][1]->token);
    }

    public function test_a_user_without_spam_or_deleted_attributes_is_not_refused(): void
    {
        $this->assertFalse(User::findOrFail(7)->isRefusedLogin());
    }

    public function test_a_spam_user_is_refused(): void
    {
        $user = new User;
        $user->setRawAttributes(['ID' => 1, 'spam' => 1, 'deleted' => 0]);

        $this->assertTrue($user->isRefusedLogin());
    }

    public function test_a_deleted_user_is_refused(): void
    {
        $user = new User;
        $user->setRawAttributes(['ID' => 1, 'spam' => '0', 'deleted' => '1']);

        $this->assertTrue($user->isRefusedLogin());
    }

    public function test_zero_spam_and_deleted_flags_are_not_refused(): void
    {
        $user = new User;
        $user->setRawAttributes(['ID' => 1, 'spam' => '0', 'deleted' => '0']);

        $this->assertFalse($user->isRefusedLogin());
    }
}
