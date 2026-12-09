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

class UserPasswordTest extends TestCase
{
    private const WP_BCRYPT = '$wp$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234';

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

    private function stored(int $id): string
    {
        return (string) $this->capsule->getConnection('wordpress')->table('users')->where('ID', $id)->value('user_pass');
    }

    /**
     * @group TC-056
     */
    #[Group('TC-056')]
    public function test_create_with_a_plain_user_pass_stores_a_phpass_hash_on_an_old_site(): void
    {
        $user = User::create(['user_login' => 'a', 'user_pass' => 'secret']);

        $stored = $this->stored((int) $user->ID);
        $this->assertStringStartsWith('$P$', $stored);
        $this->assertTrue($user->checkPassword('secret'));
        $this->assertFalse($user->checkPassword('other'));
    }

    /**
     * @group TC-056
     */
    #[Group('TC-056')]
    public function test_create_stores_wp_bcrypt_when_the_site_runs_6_8(): void
    {
        $this->configure(['wordpress_version' => '6.8']);

        $user = User::create(['user_login' => 'a', 'user_pass' => 'secret']);

        $this->assertStringStartsWith('$wp$2y$', $this->stored((int) $user->ID));
        $this->assertTrue($user->checkPassword('secret'));
    }

    public function test_create_with_password_hashes_into_user_pass(): void
    {
        $user = User::create(['user_login' => 'a', 'password' => 'secret']);

        $this->assertStringStartsWith('$P$', $this->stored((int) $user->ID));
        $this->assertNull($user->password);
        $this->assertArrayNotHasKey('password', $user->getAttributes());
    }

    public function test_password_is_write_only(): void
    {
        $user = new User;
        $user->password = 'secret';

        $this->assertNull($user->password);
        $this->assertNull($user->getAttribute('password'));
        $this->assertArrayNotHasKey('password', $user->getAttributes());
        $this->assertNotSame('secret', $user->getAttributes()['user_pass']);
    }

    public function test_password_always_hashes_even_an_existing_hash(): void
    {
        $user = new User;
        $user->password = '$P$Babcdefghijklmnopqrstuvwxyz01';

        $this->assertNotSame('$P$Babcdefghijklmnopqrstuvwxyz01', $user->user_pass);
        $this->assertTrue($user->checkPassword('$P$Babcdefghijklmnopqrstuvwxyz01'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function existingHashes(): array
    {
        return [
            'phpass' => ['$P$Babcdefghijklmnopqrstuvwxyz01'],
            'wp-bcrypt' => [self::WP_BCRYPT],
            'bcrypt' => ['$2y$10$abcdefghijklmnopqrstuuabcdefghijklmnopqrstuvwxyz01234'],
        ];
    }

    /**
     * @dataProvider existingHashes
     */
    #[DataProvider('existingHashes')]
    public function test_an_existing_hash_assigned_to_user_pass_is_kept(string $hash): void
    {
        $user = new User;
        $user->user_pass = $hash;

        $this->assertSame($hash, $user->getAttributes()['user_pass']);
    }

    public function test_an_argon_hash_is_kept(): void
    {
        $hash = '$argon2id$v=19$m=65536,t=4,p=1$c29tZXNhbHRzb21lc2FsdA$abcdefghijklmnopqrstuvwxyzabcdefghijklmnopq';
        $user = new User;
        $user->user_pass = $hash;

        $this->assertSame($hash, $user->getAttributes()['user_pass']);
    }

    public function test_md5_looking_and_empty_values_are_hashed(): void
    {
        $md5 = md5('x');
        $user = new User;
        $user->user_pass = $md5;

        $this->assertNotSame($md5, $user->getAttributes()['user_pass']);
        $this->assertTrue($user->checkPassword($md5));

        $user->user_pass = '';
        $this->assertStringStartsWith('$P$', $user->getAttributes()['user_pass']);
        $this->assertTrue($user->checkPassword(''));
    }

    public function test_non_string_values_are_rejected_and_integers_hashed(): void
    {
        $user = new User;
        $user->user_pass = 12345;
        $this->assertTrue($user->checkPassword('12345'));

        $this->expectException(InvalidArgumentException::class);
        $user->user_pass = ['x'];
    }

    public function test_over_long_values_are_rejected(): void
    {
        $user = new User;

        $this->expectException(InvalidArgumentException::class);
        $user->user_pass = str_repeat('a', 4097);
    }

    public function test_save_of_an_existing_user_keeps_a_hash_it_did_not_touch(): void
    {
        $user = User::create(['user_login' => 'a', 'user_pass' => 'secret']);
        $before = $this->stored((int) $user->ID);

        $found = User::findOrFail($user->ID);
        $found->user_email = 'a@example.com';
        $found->save();

        $this->assertSame($before, $this->stored((int) $user->ID));
    }

    public function test_changing_the_password_of_an_existing_user_hashes_it(): void
    {
        $user = User::create(['user_login' => 'a', 'user_pass' => 'secret']);

        $found = User::findOrFail($user->ID);
        $found->password = 'changed';
        $found->save();

        $fresh = User::findOrFail($user->ID);
        $this->assertTrue($fresh->checkPassword('changed'));
        $this->assertFalse($fresh->checkPassword('secret'));
    }

    public function test_a_phpass_user_needs_rehash_under_wp_bcrypt_format(): void
    {
        $this->configure(['hash_format' => 'phpass']);
        $user = User::create(['user_login' => 'a', 'user_pass' => 'secret']);
        $this->assertFalse($user->passwordNeedsRehash());

        $this->configure(['hash_format' => 'wp-bcrypt']);
        $this->assertTrue($user->passwordNeedsRehash());
        $this->assertTrue($user->checkPassword('secret'));
    }

    public function test_password_hasher_follows_the_resolved_format(): void
    {
        $this->assertSame(WordPressHasher::FORMAT_PHPASS, (new User)->passwordHasher()->format());

        $this->configure(['hash_format' => 'wp-bcrypt']);
        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, (new User)->passwordHasher()->format());
    }

    public function test_check_password_is_false_without_a_stored_hash(): void
    {
        $this->assertFalse((new User)->checkPassword('x'));

        $user = new User;
        $user->setRawAttributes(['user_pass' => '']);
        $this->assertFalse($user->checkPassword(''));
    }

    public function test_user_pass_stays_hidden_from_serialisation(): void
    {
        $user = User::create(['user_login' => 'a', 'password' => 'secret']);

        $this->assertArrayNotHasKey('user_pass', $user->toArray());
        $this->assertArrayNotHasKey('password', $user->toArray());
    }
}
