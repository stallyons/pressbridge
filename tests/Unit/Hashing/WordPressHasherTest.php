<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Hashing;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\Phpass;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Tests\Support\HashVectors;
use Stallyons\PressBridge\Tests\TestCase;

class WordPressHasherTest extends TestCase
{
    /**
     * What this package is expected to answer for a recorded vector. WordPress before 6.8 rejected
     * the newer formats, but PressBridge verifies every format whatever the site's version.
     *
     * @param  array{plain: string, hash: string, accepts: bool, wordpress: string, label: string, needsRehash: ?bool}  $row
     */
    private static function expected(array $row): bool
    {
        $label = $row['label'];
        $newer = strpos($label, 'wp-bcrypt-') === 0 || strpos($label, 'argon2id-') === 0;

        if (strpos($row['hash'], '$argon2') === 0 && ! defined('PASSWORD_ARGON2ID')) {
            return false;
        }

        if ($newer && version_compare($row['wordpress'], '6.8', '<')) {
            return str_ends_with($label, '-correct');
        }

        return $row['accepts'];
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    private static function vectorsFor(string $prefix): array
    {
        $cases = [];

        foreach (HashVectors::checks($prefix) as $key => $row) {
            $cases[$key] = [$row['plain'], $row['hash'], self::expected($row)];
        }

        return $cases;
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function wpBcryptVectors(): array
    {
        return self::vectorsFor('$wp$');
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function bcryptVectors(): array
    {
        return self::vectorsFor('$2y$');
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function argon2Vectors(): array
    {
        return self::vectorsFor('$argon2');
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function phpassVectors(): array
    {
        return self::vectorsFor('$P$');
    }

    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function md5Vectors(): array
    {
        $cases = [];

        foreach (HashVectors::checks() as $key => $row) {
            if (strlen($row['hash']) === 32 && ctype_xdigit($row['hash'])) {
                $cases[$key] = [$row['plain'], $row['hash'], self::expected($row)];
            }
        }

        return $cases;
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function generatedVectors(): array
    {
        $cases = [];

        foreach (HashVectors::generated() as $key => $row) {
            if ($row['hash'] !== '*') {
                $cases[$key] = [$row['plain'], $row['hash']];
            }
        }

        return $cases;
    }

    private static function vectorHash(string $key): string
    {
        return HashVectors::checks()[$key]['hash'];
    }

    /**
     * @group TC-059
     *
     * @dataProvider wpBcryptVectors
     */
    #[Group('TC-059')]
    #[DataProvider('wpBcryptVectors')]
    public function test_wp_bcrypt_matches_recorded_result(string $plain, string $hash, bool $expected): void
    {
        $this->assertSame($expected, (new WordPressHasher)->check($plain, $hash));
    }

    /**
     * @group TC-060
     *
     * @dataProvider bcryptVectors
     */
    #[Group('TC-060')]
    #[DataProvider('bcryptVectors')]
    public function test_bcrypt_matches_recorded_result(string $plain, string $hash, bool $expected): void
    {
        $this->assertSame($expected, (new WordPressHasher)->check($plain, $hash));
    }

    /**
     * @group TC-061
     *
     * @dataProvider argon2Vectors
     */
    #[Group('TC-061')]
    #[DataProvider('argon2Vectors')]
    public function test_argon2_matches_recorded_result(string $plain, string $hash, bool $expected): void
    {
        $this->assertSame($expected, (new WordPressHasher)->check($plain, $hash));
    }

    /**
     * @group TC-062
     *
     * @dataProvider phpassVectors
     */
    #[Group('TC-062')]
    #[DataProvider('phpassVectors')]
    public function test_phpass_matches_recorded_result(string $plain, string $hash, bool $expected): void
    {
        $this->assertSame($expected, (new WordPressHasher)->check($plain, $hash));
    }

    /**
     * @group TC-063
     *
     * @dataProvider md5Vectors
     */
    #[Group('TC-063')]
    #[DataProvider('md5Vectors')]
    public function test_md5_matches_recorded_result(string $plain, string $hash, bool $expected): void
    {
        $this->assertSame($expected, (new WordPressHasher)->check($plain, $hash));
    }

    /**
     * @dataProvider generatedVectors
     */
    #[DataProvider('generatedVectors')]
    public function test_generated_hashes_verify_the_trimmed_plaintext(string $plain, string $hash): void
    {
        $this->assertTrue((new WordPressHasher)->check(trim($plain), $hash));
    }

    public function test_all_format_groups_have_vectors(): void
    {
        $this->assertNotEmpty(self::wpBcryptVectors());
        $this->assertNotEmpty(self::bcryptVectors());
        $this->assertNotEmpty(self::argon2Vectors());
        $this->assertNotEmpty(self::phpassVectors());
        $this->assertNotEmpty(self::md5Vectors());
        $this->assertNotEmpty(self::generatedVectors());
    }

    /**
     * @return array<string, array{mixed, mixed}>
     */
    public static function badInput(): array
    {
        $phpass = '$P$B'.str_repeat('a', 30);

        return [
            'empty hash' => ['x', ''],
            'unknown prefix' => ['x', '$zz$abc'],
            'star' => ['x', '*'],
            'null hash' => ['x', null],
            'null value' => [null, $phpass],
            'array value' => [['a'], $phpass],
            'array hash' => ['x', ['$P$']],
            'int value' => [123, $phpass],
            'wp prefix, not bcrypt' => ['x', '$wp$2a$10$'.str_repeat('a', 53)],
            'wp prefix only' => ['x', '$wp$'],
            '31 hex' => ['x', str_repeat('a', 31)],
            '33 hex' => ['x', str_repeat('a', 33)],
            '32 non-hex' => ['x', str_repeat('z', 32)],
            'uppercase md5' => ['pb-vector-ascii', strtoupper(md5('pb-vector-ascii'))],
        ];
    }

    /**
     * @param  mixed  $value
     * @param  mixed  $hash
     *
     * @group TC-064
     *
     * @dataProvider badInput
     */
    #[Group('TC-064')]
    #[DataProvider('badInput')]
    public function test_bad_input_is_false_without_throwing($value, $hash): void
    {
        $this->assertFalse((new WordPressHasher)->check($value, $hash));
    }

    /**
     * @group TC-064
     */
    #[Group('TC-064')]
    public function test_nul_byte_is_false_without_throwing(): void
    {
        $hasher = new WordPressHasher;

        $this->assertFalse($hasher->check("a\0b", self::vectorHash('wp71/ascii-correct')));
        $this->assertFalse($hasher->check("a\0b", self::vectorHash('wp71/bcrypt-correct')));
        $this->assertFalse($hasher->check("a\0b", self::vectorHash('wp71/phpass-correct')));
    }

    /**
     * @group TC-063
     */
    #[Group('TC-063')]
    public function test_lowercase_md5_verifies_and_uppercase_does_not(): void
    {
        $hasher = new WordPressHasher;

        $this->assertTrue($hasher->check('pb-vector-ascii', md5('pb-vector-ascii')));
        $this->assertFalse($hasher->check('pb-vector-ascii', strtoupper(md5('pb-vector-ascii'))));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function infoAlgos(): array
    {
        return [
            'wp-bcrypt' => ['wp71/wp-bcrypt-correct', 'wp-bcrypt'],
            'bcrypt' => ['wp71/bcrypt-correct', 'bcrypt'],
            'argon2id' => ['wp71/argon2id-correct', 'argon2id'],
            'phpass' => ['wp71/phpass-correct', 'phpass'],
            'md5' => ['wp71/md5-correct', 'md5'],
        ];
    }

    /**
     * @dataProvider infoAlgos
     */
    #[DataProvider('infoAlgos')]
    public function test_info_reports_the_algorithm(string $key, string $algo): void
    {
        $info = (new WordPressHasher)->info(self::vectorHash($key));

        $this->assertSame($algo, $info['algo']);
        $this->assertIsString($info['algoName']);
        $this->assertIsArray($info['options']);
    }

    public function test_info_reports_unknown(): void
    {
        $hasher = new WordPressHasher;

        // A null algo matters: Laravel treats any non-null algo as "already hashed".
        foreach (['*', '$wp$2a$10$abc', '', null] as $hash) {
            $this->assertSame(['algo' => null, 'algoName' => 'unknown', 'options' => []], $hasher->info($hash));
        }
    }

    /**
     * @group TC-059
     */
    #[Group('TC-059')]
    public function test_wp_prefix_other_than_2y_is_not_verified(): void
    {
        $hasher = new WordPressHasher;
        $real = self::vectorHash('wp71/ascii-correct');
        $this->assertTrue($hasher->check('pb-vector-ascii', $real));

        $altered = '$wp$2a$'.substr($real, strlen('$wp$2y$'));

        $this->assertFalse($hasher->check('pb-vector-ascii', $altered));
        $this->assertSame(['algo' => null, 'algoName' => 'unknown', 'options' => []], $hasher->info($altered));
    }

    /**
     * @group TC-059
     */
    #[Group('TC-059')]
    public function test_wp_prefix_on_an_argon2_hash_is_not_verified(): void
    {
        if (! defined('PASSWORD_ARGON2ID')) {
            $this->markTestSkipped('Argon2id is not available.');
        }

        $prehash = base64_encode(hash_hmac('sha384', 'pb-vector-ascii', 'wp-sha384', true));
        $hash = '$wp'.password_hash($prehash, PASSWORD_ARGON2ID);

        $this->assertFalse((new WordPressHasher)->check('pb-vector-ascii', $hash));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function bcryptVariants(): array
    {
        return ['2a' => ['$2a$'], '2b' => ['$2b$']];
    }

    /**
     * @group TC-060
     *
     * @dataProvider bcryptVariants
     */
    #[Group('TC-060')]
    #[DataProvider('bcryptVariants')]
    public function test_bcrypt_2a_and_2b_prefixes_verify(string $prefix): void
    {
        $hasher = new WordPressHasher;
        $real = self::vectorHash('wp71/bcrypt-correct');
        $variant = $prefix.substr($real, 4);
        $plain = HashVectors::checks()['wp71/bcrypt-correct']['plain'];
        $wrong = HashVectors::checks()['wp71/bcrypt-wrong']['plain'];

        $this->assertTrue($hasher->check($plain, $variant));
        $this->assertFalse($hasher->check($wrong, $variant));
        $this->assertSame('bcrypt', $hasher->info($variant)['algo']);
    }

    /**
     * @group TC-062
     */
    #[Group('TC-062')]
    public function test_h_prefix_verifies_through_the_hasher(): void
    {
        $hasher = new WordPressHasher;
        $legacy = '$H$'.substr(Phpass::hash('pb'), 3);

        $this->assertTrue($hasher->check('pb', $legacy));
        $this->assertFalse($hasher->check('nope', $legacy));
        $this->assertSame('phpass', $hasher->info($legacy)['algo']);
    }

    /**
     * @group TC-061
     */
    #[Group('TC-061')]
    public function test_argon2i_verifies_and_reports_options(): void
    {
        if (! defined('PASSWORD_ARGON2I')) {
            $this->markTestSkipped('Argon2i is not available.');
        }

        $hasher = new WordPressHasher;
        $hash = password_hash('pb', PASSWORD_ARGON2I);

        $this->assertTrue($hasher->check('pb', $hash));
        $this->assertFalse($hasher->check('nope', $hash));

        $info = $hasher->info($hash);
        $this->assertSame('argon2i', $info['algo']);
        $this->assertArrayHasKey('memory_cost', $info['options']);
        $this->assertArrayHasKey('time_cost', $info['options']);
        $this->assertArrayHasKey('threads', $info['options']);
    }

    /**
     * @group TC-061
     */
    #[Group('TC-061')]
    public function test_argon2id_info_reports_options(): void
    {
        if (! defined('PASSWORD_ARGON2ID')) {
            $this->markTestSkipped('Argon2id is not available.');
        }

        $options = (new WordPressHasher)->info(self::vectorHash('wp71/argon2id-correct'))['options'];

        $this->assertArrayHasKey('memory_cost', $options);
        $this->assertArrayHasKey('time_cost', $options);
        $this->assertArrayHasKey('threads', $options);
    }

    public function test_info_reports_the_bcrypt_cost(): void
    {
        $hasher = new WordPressHasher;

        $this->assertSame(12, $hasher->info(self::vectorHash('wp71/wp-bcrypt-correct'))['options']['cost']);
        $this->assertSame(10, $hasher->info(self::vectorHash('wp71/wp-bcrypt-cost-other'))['options']['cost']);
        $this->assertSame(12, $hasher->info(self::vectorHash('wp71/bcrypt-correct'))['options']['cost']);
    }

    public function test_constructor_rejects_unknown_format(): void
    {
        $this->expectException(InvalidArgumentException::class);

        new WordPressHasher('md5');
    }

    public function test_format_reports_the_constructor_value(): void
    {
        $this->assertSame('phpass', (new WordPressHasher)->format());
        $this->assertSame('wp-bcrypt', (new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT))->format());
    }
}
