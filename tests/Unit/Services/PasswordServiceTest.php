<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Services;

use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Services\PasswordService;
use Stallyons\PressBridge\Tests\Support\HashVectors;
use Stallyons\PressBridge\Tests\TestCase;

class PasswordServiceTest extends TestCase
{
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
