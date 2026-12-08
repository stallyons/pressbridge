<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Hashing;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Tests\Support\HashVectors;
use Stallyons\PressBridge\Tests\TestCase;

class WordPressHasherMakeTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function formats(): array
    {
        return [
            'phpass' => [WordPressHasher::FORMAT_PHPASS, '/^\$P\$B.{30}$/'],
            'wp-bcrypt' => [WordPressHasher::FORMAT_WP_BCRYPT, '/^\$wp\$2y\$\d\d\$/'],
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function formatNames(): array
    {
        return [
            'phpass' => [WordPressHasher::FORMAT_PHPASS],
            'wp-bcrypt' => [WordPressHasher::FORMAT_WP_BCRYPT],
        ];
    }

    /**
     * @dataProvider formats
     *
     * @group TC-070
     */
    #[DataProvider('formats')]
    #[Group('TC-070')]
    public function test_make_round_trips_and_has_the_right_shape(string $format, string $shape): void
    {
        $hasher = new WordPressHasher($format);

        foreach (['pb', '', "p\u{e4}ss w\u{f6}rd \u{1F512}", str_repeat('a', 4096)] as $plain) {
            $hash = $hasher->make($plain);

            $this->assertMatchesRegularExpression($shape, $hash);
            $this->assertTrue($hasher->check($plain, $hash));
            $this->assertFalse($hasher->check($plain.'x', $hash));
        }
    }

    /**
     * @dataProvider formatNames
     */
    #[DataProvider('formatNames')]
    public function test_make_trims_surrounding_whitespace(string $format): void
    {
        $hasher = new WordPressHasher($format);
        $hash = $hasher->make('  pw  ');

        $this->assertTrue($hasher->check('pw', $hash));
        $this->assertFalse($hasher->check('  pw  ', $hash));
    }

    /**
     * @dataProvider formatNames
     */
    #[DataProvider('formatNames')]
    public function test_make_limits_the_trimmed_value_to_4096_bytes(string $format): void
    {
        $hasher = new WordPressHasher($format);

        $this->assertTrue($hasher->check(str_repeat('a', 4096), $hasher->make(' '.str_repeat('a', 4096).' ')));

        $input = 'secret-'.str_repeat('z', 4096);

        try {
            $hasher->make($input);
            $this->fail('Expected an exception.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringNotContainsString('secret', $e->getMessage());
            $this->assertStringNotContainsString('zzzz', $e->getMessage());
        }
    }

    /**
     * @dataProvider formatNames
     */
    #[DataProvider('formatNames')]
    public function test_make_rejects_non_strings(string $format): void
    {
        $this->expectException(InvalidArgumentException::class);

        (new WordPressHasher($format))->make(null);
    }

    public function test_needs_rehash_matches_wordpress_for_wp_bcrypt_target(): void
    {
        if (PHP_VERSION_ID < 80400) {
            $this->markTestSkipped('The recorded needs_rehash values assume the PHP 8.4 bcrypt default cost.');
        }

        $hasher = new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT);
        $count = 0;

        foreach (HashVectors::checks() as $key => $row) {
            if (strpos($key, 'wp71/') !== 0 || $row['needsRehash'] === null) {
                continue;
            }

            $count++;
            $this->assertSame($row['needsRehash'], $hasher->needsRehash($row['hash']), $key);
        }

        $this->assertGreaterThan(0, $count);
    }

    public function test_needs_rehash_for_wp_bcrypt_target_on_any_php(): void
    {
        $hasher = new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT);

        $this->assertFalse($hasher->needsRehash($hasher->make('pb')));
        $this->assertTrue($hasher->needsRehash(password_hash('pb', PASSWORD_BCRYPT)));
        $this->assertTrue($hasher->needsRehash('$P$B'.str_repeat('a', 30)));
        $this->assertTrue($hasher->needsRehash(md5('pb')));
        $this->assertTrue($hasher->needsRehash('*'));
        $this->assertTrue($hasher->needsRehash(''));
        $this->assertTrue($hasher->needsRehash(null));
        $this->assertTrue($hasher->needsRehash('$wp$2y$04$'.str_repeat('a', 53)));
    }

    public function test_needs_rehash_for_phpass_target(): void
    {
        $hasher = new WordPressHasher;

        foreach (['$P$B'.str_repeat('a', 30), '$H$B'.str_repeat('a', 30), $hasher->make('pb'), password_hash('pb', PASSWORD_BCRYPT)] as $hash) {
            $this->assertFalse($hasher->needsRehash($hash), $hash);
        }

        $this->assertFalse($hasher->needsRehash('$wp$2y$10$'.str_repeat('a', 53)));
        $this->assertFalse($hasher->needsRehash('$2a$10$'.str_repeat('a', 53)));
        $this->assertFalse($hasher->needsRehash('$2b$10$'.str_repeat('a', 53)));
        $this->assertFalse($hasher->needsRehash('$argon2i$v=19$m=65536,t=4,p=1$abc$def'));
        $this->assertFalse($hasher->needsRehash('$argon2id$v=19$m=65536,t=4,p=1$abc$def'));

        $this->assertTrue($hasher->needsRehash(md5('pb')));
        $this->assertTrue($hasher->needsRehash('*'));
        $this->assertTrue($hasher->needsRehash(''));
        $this->assertTrue($hasher->needsRehash(123));
    }

    public function test_the_wp_hash_is_the_documented_prehashed_bcrypt(): void
    {
        $hasher = new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT);
        $prehash = base64_encode(hash_hmac('sha384', 'pb', 'wp-sha384', true));

        $this->assertTrue(password_verify($prehash, substr($hasher->make('pb'), 3)));
    }

    public function test_needs_rehash_for_an_h_hash(): void
    {
        $hash = '$H$B'.str_repeat('a', 30);

        $this->assertTrue((new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT))->needsRehash($hash));
        $this->assertFalse((new WordPressHasher)->needsRehash($hash));
    }

    public function test_check_refuses_values_over_4096_bytes_in_every_format(): void
    {
        $hasher = new WordPressHasher;
        $long = str_repeat('a', 4097);
        $hashes = [
            '$wp'.password_hash(base64_encode(hash_hmac('sha384', $long, 'wp-sha384', true)), PASSWORD_BCRYPT),
            password_hash($long, PASSWORD_BCRYPT),
            md5($long),
        ];

        foreach ($hashes as $hash) {
            $this->assertFalse($hasher->check($long, $hash), substr($hash, 0, 4));
        }

        $exact = str_repeat('a', 4096);

        $this->assertTrue($hasher->check($exact, '$wp'.password_hash(base64_encode(hash_hmac('sha384', $exact, 'wp-sha384', true)), PASSWORD_BCRYPT)));
        $this->assertTrue($hasher->check($exact, md5($exact)));
    }

    /**
     * @dataProvider formatNames
     */
    #[DataProvider('formatNames')]
    public function test_integers_and_stringable_objects_are_accepted_as_strings(string $format): void
    {
        $hasher = new WordPressHasher($format);
        $hash = $hasher->make(12345678);

        $this->assertTrue($hasher->check('12345678', $hash));
        $this->assertTrue($hasher->check(12345678, $hash));

        $stringable = new class
        {
            public function __toString(): string
            {
                return 'pb-stringable';
            }
        };

        $hash = $hasher->make($stringable);

        $this->assertTrue($hasher->check('pb-stringable', $hash));
        $this->assertTrue($hasher->check($stringable, $hash));
    }

    /**
     * @dataProvider formatNames
     */
    #[DataProvider('formatNames')]
    public function test_floats_arrays_and_booleans_are_rejected(string $format): void
    {
        $hasher = new WordPressHasher($format);
        $hash = $hasher->make('1.5');

        foreach ([1.5, [], true, null] as $bad) {
            $this->assertFalse($hasher->check($bad, $hash));
        }

        foreach ([1.5, [], true] as $bad) {
            try {
                $hasher->make($bad);
                $this->fail('Expected an exception.');
            } catch (InvalidArgumentException $e) {
                $this->assertTrue(true);
            }
        }
    }
}
