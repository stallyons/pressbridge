<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The password attribute keeps a hash every WordPress reads, keeps a 6.8+
 * hash only on a 6.8+ site, and hashes anything else.
 *
 * @group TC-073
 */
#[Group('TC-073')]
class UserPasswordInputTest extends TestCase
{
    /** A phpass vector from the WordPress 6.4 fixture ("pb-vector-ascii"). */
    private const PHPASS = '$P$B0y7aLDDIrpfWEWtDaHG//XQ/HJ8jK.';

    private const WP_BCRYPT = '$wp$2y$10$Hi1ZVn8hOAeP3r.dp.h4ne3gx6fO8cIFezcV5teeflDBW2L0.9nr2';

    private Capsule $capsule;

    private bool $configBound = false;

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
        if ($this->configBound) {
            $container = Container::getInstance();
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
        Container::getInstance()->instance('config', new Repository(['pressbridge' => ['auth' => $auth]]));
        $this->configBound = true;
    }

    private static function argon2id(): string
    {
        if (! defined('PASSWORD_ARGON2ID')) {
            self::markTestSkipped('This PHP build has no Argon2 support.');
        }

        return password_hash('x', PASSWORD_ARGON2ID);
    }

    public function test_a_laravel_bcrypt_hash_is_stored_unchanged(): void
    {
        $hash = password_hash('x', PASSWORD_BCRYPT);
        $user = new User;
        $user->password = $hash;

        $this->assertSame($hash, $user->getAttributes()['user_pass']);
        $this->assertTrue($user->checkPassword('x'));
    }

    public function test_a_phpass_vector_is_stored_unchanged(): void
    {
        $user = new User;
        $user->password = self::PHPASS;

        $this->assertSame(self::PHPASS, $user->getAttributes()['user_pass']);
        $this->assertTrue($user->checkPassword('pb-vector-ascii'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function plaintexts(): array
    {
        return [
            'bcrypt prefix only' => ['$2y$abc'],
            'phpass prefix only' => ['$P$short'],
            'md5-looking' => [md5('x')],
            'wp prefix only' => ['$wp$2y$10$abc'],
            'plain' => ['correct horse'],
            'unsupported bcrypt variant' => ['$2x$10$'.str_repeat('a', 53)],
            'empty' => [''],
        ];
    }

    /**
     * @dataProvider plaintexts
     */
    #[DataProvider('plaintexts')]
    public function test_a_value_that_is_not_a_whole_hash_is_hashed(string $plain): void
    {
        $user = new User;
        $user->password = $plain;

        $stored = $user->getAttributes()['user_pass'];
        $this->assertNotSame($plain, $stored);
        $this->assertTrue((new WordPressHasher)->check($plain, $stored));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function newFormatHashes(): array
    {
        return [
            'wp-bcrypt' => ['wp-bcrypt'],
            'argon2id' => ['argon2id'],
        ];
    }

    private function hashFor(string $kind): string
    {
        return $kind === 'wp-bcrypt' ? self::WP_BCRYPT : self::argon2id();
    }

    /**
     * @dataProvider newFormatHashes
     */
    #[DataProvider('newFormatHashes')]
    public function test_a_6_8_hash_on_an_older_site_throws_without_naming_it(string $kind): void
    {
        $hash = $this->hashFor($kind);
        $parts = explode('$', $hash);
        $salt = $kind === 'wp-bcrypt' ? substr($hash, 10, 22) : $parts[4];

        $user = new User;
        $thrown = null;

        try {
            $user->password = $hash;
        } catch (InvalidArgumentException $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $thrown);
        $this->assertStringNotContainsString($hash, $thrown->getMessage());
        $this->assertStringNotContainsString($salt, $thrown->getMessage());
        $this->assertNull($thrown->getPrevious());
        $this->assertArrayNotHasKey('user_pass', $user->getAttributes());
    }

    /**
     * @dataProvider newFormatHashes
     */
    #[DataProvider('newFormatHashes')]
    public function test_a_6_8_hash_on_a_6_8_site_is_kept(string $kind): void
    {
        $this->configure(['wordpress_version' => '6.8']);
        $hash = $this->hashFor($kind);

        $user = new User;
        $user->password = $hash;

        $this->assertSame($hash, $user->getAttributes()['user_pass']);
    }

    /**
     * @group TC-079
     *
     * @dataProvider newFormatHashes
     */
    #[Group('TC-079')]
    #[DataProvider('newFormatHashes')]
    public function test_a_6_8_hash_assigned_to_user_pass_on_a_6_4_site_throws_without_naming_it(string $kind): void
    {
        $this->configure(['wordpress_version' => '6.4']);
        $hash = $this->hashFor($kind);
        $user = new User;
        $thrown = null;

        try {
            $user->user_pass = $hash;
        } catch (InvalidArgumentException $e) {
            $thrown = $e;
        }

        $this->assertInstanceOf(InvalidArgumentException::class, $thrown);
        $this->assertStringNotContainsString($hash, $thrown->getMessage());
        $this->assertStringContainsString('pressbridge.auth.wordpress_version', $thrown->getMessage());
        $this->assertArrayNotHasKey('user_pass', $user->getAttributes());
    }

    /**
     * @group TC-079
     *
     * @dataProvider newFormatHashes
     */
    #[Group('TC-079')]
    #[DataProvider('newFormatHashes')]
    public function test_a_6_8_hash_assigned_to_user_pass_on_a_6_8_site_is_kept(string $kind): void
    {
        $this->configure(['wordpress_version' => '6.8']);
        $hash = $this->hashFor($kind);

        $user = new User;
        $user->user_pass = $hash;

        $this->assertSame($hash, $user->getAttributes()['user_pass']);
    }

    /**
     * @group TC-079
     */
    #[Group('TC-079')]
    public function test_portable_hashes_assigned_to_user_pass_are_kept_on_a_6_4_site(): void
    {
        $this->configure(['wordpress_version' => '6.4']);
        $bcrypt = '$2y$10$1Wf2dQ/uVT.RmZ55fidVGe1o.jCP4dzqASpX6T/4uTcH/wYHOdTKS';

        $user = new User;
        $user->user_pass = self::PHPASS;
        $this->assertSame(self::PHPASS, $user->getAttributes()['user_pass']);

        $user->user_pass = $bcrypt;
        $this->assertSame($bcrypt, $user->getAttributes()['user_pass']);
    }

    public function test_a_6_8_hash_is_kept_when_the_table_already_holds_one(): void
    {
        $this->capsule->getConnection('wordpress')->table('users')->insert(['user_login' => 'old', 'user_pass' => self::WP_BCRYPT]);

        $user = new User;
        $user->password = self::WP_BCRYPT;

        $this->assertSame(self::WP_BCRYPT, $user->getAttributes()['user_pass']);
    }

    public function test_setting_password_clears_the_activation_key(): void
    {
        $this->capsule->getConnection('wordpress')->table('users')->insert(['ID' => 3, 'user_login' => 'a', 'user_activation_key' => 'k']);

        $user = User::findOrFail(3);
        $user->password = 'new secret';
        $user->save();

        $this->assertSame('', $this->capsule->getConnection('wordpress')->table('users')->where('ID', 3)->value('user_activation_key'));
    }

    public function test_setting_user_pass_clears_the_activation_key(): void
    {
        $this->capsule->getConnection('wordpress')->table('users')->insert(['ID' => 3, 'user_login' => 'a', 'user_activation_key' => 'k']);

        $user = User::findOrFail(3);
        $user->user_pass = self::PHPASS;
        $user->save();

        $row = $this->capsule->getConnection('wordpress')->table('users')->where('ID', 3)->first();
        $this->assertNotNull($row);
        $this->assertSame('', $row->user_activation_key);
        $this->assertSame(self::PHPASS, $row->user_pass);
    }

    public function test_a_breeze_style_reset_keeps_the_hash(): void
    {
        $this->capsule->getConnection('wordpress')->table('users')->insert(['ID' => 3, 'user_login' => 'a', 'user_activation_key' => 'k']);
        $hash = password_hash('reset-me', PASSWORD_BCRYPT);

        User::findOrFail(3)->forceFill(['password' => $hash])->save();

        $fresh = User::findOrFail(3);
        $this->assertSame($hash, $fresh->user_pass);
        $this->assertTrue($fresh->checkPassword('reset-me'));
        $this->assertSame('', $fresh->user_activation_key);
    }
}
