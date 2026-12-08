<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Hashing;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\Phpass;
use Stallyons\PressBridge\Tests\Support\HashVectors;
use Stallyons\PressBridge\Tests\TestCase;

class PhpassTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function checkVectors(): array
    {
        $cases = [];

        foreach (HashVectors::checks('$P$') as $key => $row) {
            $cases[$key] = [$row['plain'], $row['hash'], $row['accepts']];
        }

        return $cases;
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function generatedVectors(): array
    {
        $cases = [];

        foreach (HashVectors::generated('$P$') as $key => $row) {
            $cases[$key] = [$row['plain'], $row['hash']];
        }

        return $cases;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function malformedHashes(): array
    {
        return [
            'prefix only' => ['$P$'],
            'prefix and count' => ['$P$B'],
            'short' => ['$P$Babc'],
            'too long' => ['$P$B12345678'.str_repeat('a', 22).'x'],
            'count 0 (log2 2)' => ['$P$012345678'.str_repeat('a', 22)],
            'count z (above 30)' => ['$P$z12345678'.str_repeat('a', 22)],
            'one short (33 characters)' => [substr('$P$B12345678'.str_repeat('a', 22), 0, 33)],
            'count 4 (log2 6)' => ['$P$412345678'.str_repeat('a', 22)],
            'wrong prefix' => ['$X$B12345678abcdefghijklmnopqrstuv'],
            'star' => ['*'],
            'empty' => [''],
        ];
    }

    /**
     * @group TC-062
     *
     * @dataProvider checkVectors
     */
    #[Group('TC-062')]
    #[DataProvider('checkVectors')]
    public function test_check_matches_recorded_wordpress_result(string $plain, string $hash, bool $accepts): void
    {
        $this->assertSame($accepts, Phpass::check($plain, $hash));
    }

    /**
     * @dataProvider generatedVectors
     */
    #[DataProvider('generatedVectors')]
    public function test_check_accepts_trimmed_generated_plaintext(string $plain, string $hash): void
    {
        $this->assertTrue(Phpass::check(trim($plain), $hash));
    }

    public function test_all_vector_files_load_and_contribute_phpass_checks(): void
    {
        $expected = ['wp44', 'wp49', 'wp50', 'wp56', 'wp59', 'wp64', 'wp68', 'wp69', 'wp70', 'wp71'];

        $this->assertSame($expected, array_keys(HashVectors::files()));

        foreach ($expected as $file) {
            $own = array_filter(
                array_keys(HashVectors::checks('$P$')),
                static fn (string $key): bool => strpos($key, $file.'/') === 0
            );

            $this->assertNotEmpty($own, $file.' has no $P$ check vector');
        }

        $this->assertNotEmpty(self::generatedVectors());
    }

    public function test_lowest_accepted_count_character_verifies(): void
    {
        // Count character "5" is alphabet index 7 (128 rounds), the lowest accepted.
        $salt = '12345678';
        $digest = md5($salt.'pb', true);

        for ($i = 0; $i < 128; $i++) {
            $digest = md5($digest.'pb', true);
        }

        $alphabet = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';
        $encoded = '';

        foreach (str_split($digest, 3) as $group) {
            $value = 0;

            foreach (str_split($group) as $position => $byte) {
                $value |= ord($byte) << (8 * $position);
            }

            // 3 bytes give 4 characters, a final single byte gives 2.
            for ($c = 0; $c < strlen($group) + 1; $c++) {
                $encoded .= $alphabet[($value >> (6 * $c)) & 0x3F];
            }
        }

        $hash = '$P$5'.$salt.$encoded;

        $this->assertSame(34, strlen($hash));
        $this->assertTrue(Phpass::check('pb', $hash));
        $this->assertFalse(Phpass::check('pc', $hash));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function roundTripInputs(): array
    {
        return [
            'ascii' => ['pb'],
            'empty' => [''],
            'unicode' => ["p\u{00e4}ssw\u{00f6}rd \u{1F512} \u{4E2D}\u{6587}"],
            'max length' => [str_repeat('a', Phpass::MAX_LENGTH)],
        ];
    }

    /**
     * @dataProvider roundTripInputs
     */
    #[DataProvider('roundTripInputs')]
    public function test_round_trip(string $password): void
    {
        $hash = Phpass::hash($password);

        $this->assertMatchesRegularExpression('/^\$P\$B[.\/0-9A-Za-z]{30}$/', $hash);
        $this->assertTrue(Phpass::check($password, $hash));
        $this->assertFalse(Phpass::check($password.'x', $hash));
    }

    public function test_hashes_are_salted(): void
    {
        $this->assertNotSame(Phpass::hash('pb'), Phpass::hash('pb'));
    }

    public function test_hash_rejects_over_long_input_without_leaking_it(): void
    {
        try {
            Phpass::hash(str_repeat('a', Phpass::MAX_LENGTH + 1));
            $this->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException $e) {
            $this->assertStringNotContainsString('aaaa', $e->getMessage());
        }
    }

    public function test_check_rejects_over_long_input(): void
    {
        $hash = Phpass::hash('pb');

        $this->assertFalse(Phpass::check(str_repeat('a', Phpass::MAX_LENGTH + 1), $hash));
    }

    /**
     * @dataProvider malformedHashes
     */
    #[DataProvider('malformedHashes')]
    public function test_malformed_hash_is_false(string $hash): void
    {
        $this->assertFalse(Phpass::check('pb', $hash));
    }

    public function test_h_prefix_verifies_like_p(): void
    {
        $hash = Phpass::hash('pb');
        $legacy = '$H$'.substr($hash, 3);

        $this->assertTrue(Phpass::check('pb', $legacy));
        $this->assertFalse(Phpass::check('nope', $legacy));
    }
}
