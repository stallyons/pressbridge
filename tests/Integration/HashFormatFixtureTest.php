<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;

/**
 * The hash format chosen for new passwords, against real WordPress databases:
 * the 7.1 fixture holds "$wp$2y$" hashes, the 6.4 fixture holds phpass.
 */
class HashFormatFixtureTest extends IntegrationTestCase
{
    private bool $connected = false;

    private bool $configured = false;

    protected function tearDown(): void
    {
        if ($this->connected && $this->db()->transactionLevel() > 0) {
            $this->db()->rollBack();
        }

        if ($this->configured) {
            $container = Container::getInstance();
            $container->forgetInstance('config');
            unset($container['config']);
        }

        HashFormat::flush();
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function open(string $label): void
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        HashFormat::flush();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
        $this->db()->beginTransaction();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    /**
     * @param  array<string, mixed>  $auth
     */
    private function configure(array $auth): void
    {
        Container::getInstance()->instance('config', new Repository(['pressbridge' => ['auth' => $auth]]));
        $this->configured = true;
    }

    /**
     * @group TC-065
     */
    #[Group('TC-065')]
    public function test_a_site_with_wp_bcrypt_hashes_gets_wp_bcrypt(): void
    {
        $this->open('7.1');

        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User));
    }

    /**
     * @group TC-065
     */
    #[Group('TC-065')]
    public function test_a_site_with_phpass_hashes_gets_phpass(): void
    {
        $this->open('6.4');

        $this->assertSame(WordPressHasher::FORMAT_PHPASS, HashFormat::for(new User));
    }

    /**
     * @group TC-066
     */
    #[Group('TC-066')]
    public function test_a_configured_version_of_6_8_gives_wp_bcrypt_on_a_phpass_site(): void
    {
        $this->open('6.4');
        $this->configure(['hash_format' => 'auto', 'wordpress_version' => '6.8']);

        $this->assertSame(WordPressHasher::FORMAT_WP_BCRYPT, HashFormat::for(new User));
    }

    /**
     * @group TC-056
     */
    #[Group('TC-056')]
    public function test_create_hashes_in_wp_bcrypt_on_a_6_8_site(): void
    {
        $this->open('7.1');

        $user = User::create(['user_login' => 'pbnew', 'user_email' => 'pbnew@pressbridge.test', 'user_pass' => 'pb-secret']);

        $stored = (string) $this->db()->table('users')->where('user_login', 'pbnew')->value('user_pass');

        $this->assertStringStartsWith('$wp$2y$', $stored);
        $this->assertSame((string) $user->getKey(), (string) $this->db()->table('users')->where('user_login', 'pbnew')->value('ID'));
        $this->assertTrue(User::where('user_login', 'pbnew')->firstOrFail()->checkPassword('pb-secret'));
        $this->assertFalse($user->checkPassword('wrong'));
    }

    /**
     * @group TC-056
     */
    #[Group('TC-056')]
    public function test_create_hashes_in_phpass_on_an_older_site(): void
    {
        $this->open('6.4');

        User::create(['user_login' => 'pbnew', 'user_email' => 'pbnew@pressbridge.test', 'user_pass' => 'pb-secret']);

        $stored = (string) $this->db()->table('users')->where('user_login', 'pbnew')->value('user_pass');

        $this->assertStringStartsWith('$P$', $stored);
        $this->assertTrue(User::where('user_login', 'pbnew')->firstOrFail()->checkPassword('pb-secret'));
    }
}
