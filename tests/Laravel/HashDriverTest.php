<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Illuminate\Database\QueryException;
use Illuminate\Hashing\HashManager;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Manager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\Phpass;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Tests\Support\HashVectors;

/**
 * The "wordpress" driver the service provider adds to Laravel's hash manager.
 */
class HashDriverTest extends TestCase
{
    /** Registered by each test, so the hash manager can be resolved first. */
    private bool $withProvider = true;

    protected function setUp(): void
    {
        parent::setUp();
        HashFormat::flush();
    }

    protected function tearDown(): void
    {
        HashFormat::flush();
        parent::tearDown();
    }

    protected function getPackageProviders($app)
    {
        return $this->withProvider ? [PressBridgeServiceProvider::class] : [];
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_wordpress_driver_resolves_to_the_wordpress_hasher(): void
    {
        $this->assertInstanceOf(WordPressHasher::class, Hash::driver('wordpress'));
    }

    /**
     * Laravel 13's Manager::extend() binds the creator to the manager, so
     * inside it self:: names the manager. The creator must still build the
     * hasher when its scope is the manager's.
     *
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_driver_creator_works_when_bound_to_the_hash_manager(): void
    {
        $manager = $this->app->make('hash');
        $creators = (new \ReflectionProperty(Manager::class, 'customCreators'));
        $creators->setAccessible(true);
        /** @var array<string, \Closure> $all */
        $all = $creators->getValue($manager);
        $bound = \Closure::bind($all['wordpress'], null, HashManager::class);

        $this->assertNotNull($bound);
        $this->assertInstanceOf(WordPressHasher::class, $bound($this->app));
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function wpBcryptVectors(): array
    {
        $cases = [];

        foreach (HashVectors::checks('$wp$2y$') as $name => $vector) {
            // Earlier versions record that they can't read $wp$ hashes.
            if (version_compare($vector['wordpress'], '6.8', '>=')) {
                $cases[$name] = [$vector['plain'], $vector['hash'], $vector['accepts']];
            }
        }

        return $cases;
    }

    /**
     * Every $wp$2y$ check recorded from WordPress 6.8 and later.
     *
     * @group TC-077
     *
     * @dataProvider wpBcryptVectors
     */
    #[Group('TC-077')]
    #[DataProvider('wpBcryptVectors')]
    public function test_driver_checks_recorded_wordpress_hashes(string $plain, string $hash, bool $accepts): void
    {
        $this->assertSame($accepts, Hash::driver('wordpress')->check($plain, $hash));
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_recorded_vectors_cover_wordpress_68_to_71(): void
    {
        $files = array_unique(array_map(static fn (string $name): string => explode('/', $name)[0], array_keys(self::wpBcryptVectors())));
        sort($files);

        $this->assertSame(['wp68', 'wp69', 'wp70', 'wp71'], $files);
    }

    /**
     * Without a WordPress users table to look at, the driver writes phpass.
     *
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_make_then_check_round_trips(): void
    {
        $hasher = Hash::driver('wordpress');
        $hash = $hasher->make('secret');

        $this->assertTrue($hasher->check('secret', $hash));
        $this->assertFalse($hasher->check('other', $hash));
        $this->assertFalse($hasher->needsRehash($hash));
        $this->assertSame('phpass', $hasher->info($hash)['algo']);
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_configured_wp_bcrypt_format_is_written(): void
    {
        config(['pressbridge.auth.hash_format' => 'wp-bcrypt']);

        $hasher = Hash::driver('wordpress');
        $hash = $hasher->make('secret');

        $this->assertStringStartsWith('$wp$2y$', $hash);
        $this->assertTrue($hasher->check('secret', $hash));
        $this->assertFalse($hasher->needsRehash($hash));
        $this->assertTrue($hasher->needsRehash(Phpass::hash('secret')));
        $this->assertTrue($hasher->needsRehash(md5('secret')));
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_wordpress_version_below_68_writes_phpass(): void
    {
        config(['pressbridge.auth.wordpress_version' => '6.4']);

        $hasher = Hash::driver('wordpress');
        $hash = $hasher->make('secret');

        $this->assertStringStartsWith('$P$', $hash);
        $this->assertTrue($hasher->check('secret', $hash));
        $this->assertFalse($hasher->needsRehash($hash));
        $this->assertFalse($hasher->needsRehash('$wp'.password_hash('secret', PASSWORD_BCRYPT)));
        $this->assertTrue($hasher->needsRehash(md5('secret')));
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_unreadable_users_table_falls_back_to_phpass(): void
    {
        // A connection whose users table does not exist: the lookup fails.
        config(['database.connections.wordpress' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_']]);

        $hasher = Hash::driver('wordpress');
        $vector = HashVectors::checks('$wp$2y$')['wp68/ascii-correct'];

        $this->assertStringStartsWith('$P$', $hasher->make('secret'));
        $this->assertTrue($hasher->check($vector['plain'], $vector['hash']));
    }

    /**
     * The fallback is logged with the exception class and code only: a
     * database error message can name the host, user or query.
     *
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_phpass_fallback_logs_a_warning_without_the_error_message(): void
    {
        config(['database.connections.wordpress' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_']]);
        Log::spy();

        Hash::driver('wordpress');

        Log::shouldHaveReceived('warning')->once()->withArgs(static function ($message): bool {
            return is_string($message)
                && str_contains($message, QueryException::class)
                && str_contains($message, 'phpass')
                && ! str_contains($message, 'no such table')
                && ! str_contains($message, 'wp_users')
                && ! str_contains($message, 'select');
        });
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_no_warning_when_the_format_is_configured(): void
    {
        config(['pressbridge.auth.hash_format' => 'phpass']);
        Log::spy();

        Hash::driver('wordpress');

        Log::shouldNotHaveReceived('warning');
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_default_driver_is_unchanged(): void
    {
        $this->assertSame(config('hashing.driver'), Hash::getDefaultDriver());
        $this->assertNotSame('wordpress', Hash::getDefaultDriver());
        $this->assertNotInstanceOf(WordPressHasher::class, Hash::driver());
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_provider_does_not_resolve_the_hash_manager(): void
    {
        $this->refreshApplication();

        $this->assertFalse($this->app->resolved('hash'));
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_driver_is_added_when_the_hash_manager_was_resolved_first(): void
    {
        $this->withProvider = false;
        $this->refreshApplication();

        $manager = $this->app->make('hash');
        $this->assertInstanceOf(HashManager::class, $manager);

        $this->app->register(PressBridgeServiceProvider::class);

        $this->assertInstanceOf(WordPressHasher::class, $manager->driver('wordpress'));
        $this->assertSame($manager, $this->app->make('hash'));
    }
}
