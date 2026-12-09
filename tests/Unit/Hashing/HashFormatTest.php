<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Hashing;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository as CacheRepository;
use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Contracts\Cache\Repository as CacheContract;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model as Eloquent;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class HashFormatTest extends TestCase
{
    private const WPB = '$wp$2y$10$Hi1ZVn8hOAeP3r.dp.h4ne3gx6fO8cIFezcV5teeflDBW2L0.9nr2';

    private Capsule $capsule;

    private ?Repository $config = null;

    protected function setUp(): void
    {
        parent::setUp();

        HashFormat::flush();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());
    }

    protected function tearDown(): void
    {
        $container = Container::getInstance();
        $container->forgetInstance(CacheContract::class);
        unset($container[CacheContract::class]);

        if ($this->config !== null && $container->bound('config')) {
            $container->forgetInstance('config');
            unset($container['config']);
        }

        HashFormat::setClock(null);
        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $auth
     */
    private function configure(array $auth): void
    {
        $this->config = new Repository(['pressbridge' => ['auth' => $auth]]);
        Container::getInstance()->instance('config', $this->config);
    }

    private function insertUser(int $id, string $pass, string $table = 'users'): void
    {
        $this->capsule->getConnection('wordpress')->table($table)->insert(['ID' => $id, 'user_login' => 'u'.$id, 'user_pass' => $pass]);
    }

    /**
     * @group TC-065
     */
    #[Group('TC-065')]
    public function test_without_config_or_wp_bcrypt_rows_the_format_is_phpass(): void
    {
        $this->insertUser(1, '$P$Babcdefghijklmnopqrstuvwxyz01');

        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    public function test_without_any_database_the_format_is_phpass(): void
    {
        Database::reset();
        Eloquent::unsetConnectionResolver();

        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    public function test_an_empty_users_table_gives_phpass(): void
    {
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    public function test_a_wp_bcrypt_row_gives_wp_bcrypt(): void
    {
        $this->insertUser(1, '$wp$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234');

        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User));
    }

    public function test_configured_format_wins_over_the_table(): void
    {
        $this->insertUser(1, '$wp$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234');
        $this->configure(['hash_format' => 'phpass', 'wordpress_version' => '7.0']);

        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));

        $this->configure(['hash_format' => ' WP-Bcrypt ', 'wordpress_version' => '6.4']);

        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User));
    }

    public function test_auto_and_null_fall_through(): void
    {
        $this->configure(['hash_format' => 'auto']);
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));

        $this->configure(['hash_format' => null]);
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function invalidFormats(): array
    {
        return [['bcrypt'], ['md5'], [''], [true], [['phpass']]];
    }

    /**
     * @dataProvider invalidFormats
     *
     * @param  mixed  $value
     */
    #[DataProvider('invalidFormats')]
    public function test_an_unknown_format_throws_naming_the_setting($value): void
    {
        $this->configure(['hash_format' => $value]);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pressbridge.auth.hash_format');

        HashFormat::for(new User);
    }

    /**
     * @return array<string, array{mixed, string}>
     */
    public static function versions(): array
    {
        return [
            'string 6.8' => ['6.8', WordPressHasher::FORMAT_WP_BCRYPT],
            'string 6.8.1' => ['6.8.1', WordPressHasher::FORMAT_WP_BCRYPT],
            'float 6.8' => [6.8, WordPressHasher::FORMAT_WP_BCRYPT],
            'int 7' => [7, WordPressHasher::FORMAT_WP_BCRYPT],
            'string 7.1' => ['7.1', WordPressHasher::FORMAT_WP_BCRYPT],
            'string 6.7.2' => ['6.7.2', WordPressHasher::FORMAT_PHPASS],
            'float 6.4' => [6.4, WordPressHasher::FORMAT_PHPASS],
            'int 5' => [5, WordPressHasher::FORMAT_PHPASS],
        ];
    }

    /**
     * @group TC-066
     *
     * @dataProvider versions
     *
     * @param  mixed  $version
     */
    #[Group('TC-066')]
    #[DataProvider('versions')]
    public function test_wordpress_version_decides_without_the_table($version, string $expected): void
    {
        $this->configure(['wordpress_version' => $version]);

        $this->assertSame($expected, HashFormat::for(new User));
    }

    public function test_a_version_below_6_8_forces_phpass_even_with_wp_bcrypt_rows(): void
    {
        $this->insertUser(1, '$wp$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234');
        $this->configure(['wordpress_version' => '6.7']);

        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    public function test_an_empty_or_null_version_is_not_set(): void
    {
        $this->insertUser(1, '$wp$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234');

        foreach (['', null] as $version) {
            $this->configure(['wordpress_version' => $version]);
            $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User));
            HashFormat::flush();
        }
    }

    /**
     * The test clock: seconds, moved by hand.
     */
    private float $now = 1000.0;

    private function useTestClock(): void
    {
        HashFormat::setClock(fn (): float => $this->now);
    }

    private function likeQueries(): int
    {
        return count(array_filter(
            $this->capsule->getConnection('wordpress')->getQueryLog(),
            static fn (array $entry): bool => stripos($entry['query'], 'like') !== false
        ));
    }

    /**
     * @group TC-065
     * @group TC-079
     */
    #[Group('TC-065')]
    #[Group('TC-079')]
    public function test_a_negative_answer_is_cached_for_five_minutes_and_a_positive_one_for_good(): void
    {
        $this->useTestClock();
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));

        $this->insertUser(1, self::WPB);
        $this->now += 299;
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User), 'negative answer cached');

        $this->now += 1;
        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User), 'negative answer expired');

        $this->capsule->getConnection('wordpress')->table('users')->delete();
        $this->now += 100000;
        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User), 'positive answer cached');

        HashFormat::flush();
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    /**
     * @group TC-065
     * @group TC-079
     */
    #[Group('TC-065')]
    #[Group('TC-079')]
    public function test_two_misses_in_a_row_run_the_table_query_once_until_the_ttl_passes(): void
    {
        $this->useTestClock();
        $connection = $this->capsule->getConnection('wordpress');
        $connection->enableQueryLog();

        HashFormat::for(new User);
        HashFormat::for(new User);
        $this->assertSame(1, $this->likeQueries());

        $this->now += 300;
        HashFormat::for(new User);
        $this->assertSame(2, $this->likeQueries());
    }

    /**
     * @group TC-066
     * @group TC-079
     */
    #[Group('TC-066')]
    #[Group('TC-079')]
    public function test_a_configured_version_wins_over_a_cached_negative_answer(): void
    {
        $this->useTestClock();
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));

        $this->configure(['wordpress_version' => '6.8']);

        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_the_default_clock_caches_a_negative_answer(): void
    {
        $connection = $this->capsule->getConnection('wordpress');
        $connection->enableQueryLog();

        HashFormat::for(new User);
        HashFormat::for(new User);

        $this->assertSame(1, $this->likeQueries());
    }

    private function bindCache(CacheContract $cache): void
    {
        Container::getInstance()->instance(CacheContract::class, $cache);
    }

    /**
     * The store key for the default users table.
     */
    private function storeKey(): string
    {
        $connection = $this->capsule->getConnection('wordpress');

        return 'pressbridge.hash_format.'.sha1($connection->getName()."\0".$connection->getDatabaseName()."\0".'wp_');
    }

    /**
     * @return array<string, array{string|null, string}>
     */
    public static function storedAnswers(): array
    {
        return [
            'negative' => [null, WordPressHasher::FORMAT_PHPASS],
            'positive' => [self::WPB, WordPressHasher::FORMAT_WP_BCRYPT],
        ];
    }

    /**
     * @group TC-065
     * @group TC-079
     *
     * @dataProvider storedAnswers
     */
    #[Group('TC-065')]
    #[Group('TC-079')]
    #[DataProvider('storedAnswers')]
    public function test_the_answer_is_kept_in_the_app_cache_across_requests(?string $hash, string $expected): void
    {
        if ($hash !== null) {
            $this->insertUser(1, $hash);
        }

        $this->bindCache(new CacheRepository(new ArrayStore));
        $this->capsule->getConnection('wordpress')->enableQueryLog();

        $this->assertSame($expected, HashFormat::for(new User));
        $this->assertSame(1, $this->likeQueries());

        // A new PHP-FPM request: the static cache is gone, the app cache is not.
        HashFormat::flush();

        $this->assertSame($expected, HashFormat::for(new User));
        $this->assertSame(1, $this->likeQueries());
    }

    /**
     * @group TC-065
     * @group TC-079
     */
    #[Group('TC-065')]
    #[Group('TC-079')]
    public function test_the_app_cache_keeps_the_answer_for_the_right_time(): void
    {
        $cache = new CacheRepository(new ArrayStore);
        $this->bindCache($cache);

        HashFormat::for(new User);
        $stored = $cache->get($this->storeKey());
        $this->assertIsArray($stored);
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, $stored[0]);
        $this->assertIsInt($stored[1]);
        $this->assertLessThanOrEqual(time() + 300, $stored[1]);
        $this->assertGreaterThanOrEqual(time() + 299, $stored[1]);

        $this->insertUser(1, self::WPB);
        HashFormat::forget(new User);
        HashFormat::for(new User);
        $this->assertSame([WordPressHasher::FORMAT_WP_BCRYPT, null], $cache->get($this->storeKey()));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_an_expired_negative_answer_in_the_app_cache_is_ignored(): void
    {
        $cache = new CacheRepository(new ArrayStore);
        $this->bindCache($cache);
        $cache->put($this->storeKey(), [WordPressHasher::FORMAT_PHPASS, time() - 1], 300);
        $this->insertUser(1, self::WPB);

        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_a_cache_that_throws_falls_back_to_the_static_cache(): void
    {
        $cache = $this->createMock(CacheContract::class);
        $cache->method('get')->willThrowException(new RuntimeException('cache down'));
        $cache->method('put')->willThrowException(new RuntimeException('cache down'));
        $cache->method('forget')->willThrowException(new RuntimeException('cache down'));
        $this->bindCache($cache);
        $this->capsule->getConnection('wordpress')->enableQueryLog();

        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
        $this->assertSame(1, $this->likeQueries());

        HashFormat::forget(new User);
        $this->assertNull(HashFormat::known(new User));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_forget_clears_the_store_entry_and_flush_does_not(): void
    {
        $cache = new CacheRepository(new ArrayStore);
        $this->bindCache($cache);

        HashFormat::for(new User);
        HashFormat::flush();
        $this->assertTrue($cache->has($this->storeKey()), 'flush() leaves the app cache');

        HashFormat::forget(new User);
        $this->assertFalse($cache->has($this->storeKey()));
        $this->assertNull(HashFormat::known(new User));
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_known_answers_without_querying_the_table(): void
    {
        $this->insertUser(1, self::WPB);
        $this->capsule->getConnection('wordpress')->enableQueryLog();

        $this->assertNull(HashFormat::known(new User), 'nothing cached and no config');
        $this->assertSame(0, $this->likeQueries());

        HashFormat::for(new User);
        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::known(new User));

        HashFormat::flush();
        $this->configure(['wordpress_version' => '6.4']);
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::known(new User));

        $this->configure(['hash_format' => 'wp-bcrypt']);
        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::known(new User));
        $this->assertSame(1, $this->likeQueries());
    }

    public function test_the_cache_is_isolated_by_connection_and_prefix(): void
    {
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'zz_'], 'prefixed');
        $prefixed = $this->capsule->getConnection('prefixed');
        WordPressSchema::create($prefixed->getPdo(), 'zz_');
        $prefixed->table('users')->insert(['ID' => 1, 'user_login' => 'a', 'user_pass' => '$wp$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234']);

        $other = new User;
        $other->setConnection('prefixed');

        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for($other));
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    public function test_the_cache_is_isolated_by_database(): void
    {
        $dir = sys_get_temp_dir();
        $a = tempnam($dir, 'pba');
        $b = tempnam($dir, 'pbb');
        $this->assertIsString($a);
        $this->assertIsString($b);

        try {
            $this->capsule->addConnection(['driver' => 'sqlite', 'database' => $a, 'prefix' => 'wp_'], 'swap');
            WordPressSchema::create($this->capsule->getConnection('swap')->getPdo());
            $this->capsule->getConnection('swap')->table('users')->insert(['ID' => 1, 'user_login' => 'a', 'user_pass' => self::WPB]);

            $user = new User;
            $user->setConnection('swap');
            $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for($user));

            // Same connection name and prefix, now another database holding no wp-bcrypt row.
            $this->capsule->getDatabaseManager()->purge('swap');
            $this->capsule->addConnection(['driver' => 'sqlite', 'database' => $b, 'prefix' => 'wp_'], 'swap');
            WordPressSchema::create($this->capsule->getConnection('swap')->getPdo());

            $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for($user));
        } finally {
            $this->capsule->getDatabaseManager()->purge('swap');
            @unlink($a);
            @unlink($b);
        }
    }

    public function test_the_models_own_table_prefix_is_used(): void
    {
        $connection = $this->capsule->getConnection('wordpress');
        WordPressSchema::create($connection->getPdo(), 'other_');
        $connection->getPdo()->exec("INSERT INTO other_users (ID, user_login, user_pass) VALUES (1, 'a', '".self::WPB."')");

        $other = new class extends User
        {
            protected ?string $tablePrefix = 'other_';
        };

        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for($other));
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    public function test_hasher_for_returns_a_hasher_writing_the_resolved_format(): void
    {
        $this->assertStringStartsWith('$P$', HashFormat::hasherFor(new User)->make('x'));

        $this->configure(['hash_format' => 'wp-bcrypt']);

        $this->assertStringStartsWith('$wp$2y$', HashFormat::hasherFor(new User)->make('x'));
    }
}
