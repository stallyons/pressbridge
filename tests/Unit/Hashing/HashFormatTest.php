<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Hashing;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Model as Eloquent;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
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

        if ($this->config !== null && $container->bound('config')) {
            $container->forgetInstance('config');
            unset($container['config']);
        }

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

    public function test_a_negative_result_is_queried_again_and_a_positive_one_is_cached(): void
    {
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));

        $this->insertUser(1, '$wp$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234');
        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User));

        $this->capsule->getConnection('wordpress')->table('users')->delete();
        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User), 'cached');

        HashFormat::flush();
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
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
