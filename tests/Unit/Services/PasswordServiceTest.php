<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Services;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager;
use Illuminate\Database\Eloquent\Model;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Services\PasswordService;
use Stallyons\PressBridge\Tests\Support\HashVectors;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PasswordServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        $container = Container::getInstance();

        if ($container->bound('config')) {
            $container->forgetInstance('config');
            unset($container['config']);
        }

        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    public function test_check_needs_no_database(): void
    {
        Database::reset();
        $service = new PasswordService;
        $hash = (new WordPressHasher)->make('pb');

        $this->assertTrue($service->check('pb', $hash));
        $this->assertFalse($service->check('no', $hash));
    }

    public function test_without_a_configured_connection_it_writes_phpass(): void
    {
        Database::reset();
        $capsule = new Manager;
        $capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:'], 'elsewhere');
        $capsule->bootEloquent();
        HashFormat::flush();

        try {
            $this->assertStringStartsWith('$P$', (new PasswordService)->makeHash('pb'));
        } finally {
            Model::unsetConnectionResolver();
        }
    }

    public function test_without_a_hasher_it_follows_the_resolved_format(): void
    {
        Database::reset();
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($capsule->getConnection('wordpress')->getPdo());
        HashFormat::flush();

        $service = new PasswordService;
        $this->assertStringStartsWith('$P$', $service->makeHash('pb'));

        Container::getInstance()->instance('config', new Repository(['pressbridge' => ['auth' => ['hash_format' => 'wp-bcrypt']]]));

        $this->assertStringStartsWith('$wp$2y$', $service->makeHash('pb'));
        $this->assertTrue($service->check('pb', $service->makeHash('pb')));
    }

    public function test_make_hash_gives_phpass_that_check_accepts(): void
    {
        $service = new PasswordService;
        $hash = $service->makeHash('pb');

        $this->assertStringStartsWith('$P$B', $hash);
        $this->assertTrue($service->check('pb', $hash));
        $this->assertFalse($service->check('other', $hash));
    }

    public function test_check_accepts_recorded_vectors_and_rejects_the_wrong_twin(): void
    {
        $service = new PasswordService;
        $seen = [];

        foreach (HashVectors::checks() as $key => $row) {
            if (strpos($key, 'wp71/') !== 0) {
                continue;
            }

            foreach (['wp-bcrypt', 'phpass', 'md5'] as $kind) {
                if ($row['label'] === $kind.'-correct') {
                    $this->assertTrue($service->check($row['plain'], $row['hash']), $key);
                    $seen[$kind] = true;
                }

                if ($row['label'] === $kind.'-wrong') {
                    $this->assertFalse($service->check($row['plain'], $row['hash']), $key);
                }
            }
        }

        $this->assertCount(3, $seen);
    }

    public function test_a_service_with_a_wp_bcrypt_hasher_makes_wp_hashes(): void
    {
        $service = new PasswordService(new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT));
        $hash = $service->makeHash('pb');

        $this->assertStringStartsWith('$wp$2y$', $hash);
        $this->assertTrue($service->check('pb', $hash));
    }
}
