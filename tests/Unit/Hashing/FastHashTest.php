<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Hashing;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Hashing\FastHash;
use Stallyons\PressBridge\Tests\Support\HashVectors;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The "$generic$" fast hash WordPress 6.8+ uses for application passwords,
 * checked against vectors recorded from real installs.
 *
 * @group TC-074
 */
#[Group('TC-074')]
class FastHashTest extends TestCase
{
    /**
     * @return array<string, array{string, string, bool}>
     */
    public static function genericVectors(): array
    {
        $cases = [];

        foreach (HashVectors::applicationPasswords() as $name => $vector) {
            if (strpos($vector['hash'], '$generic$') === 0) {
                $cases[$name] = [$vector['plain'], $vector['hash'], $vector['accepts']];
            }
        }

        return $cases;
    }

    public function test_there_are_generic_vectors(): void
    {
        $this->assertGreaterThanOrEqual(4, count(self::genericVectors()));
    }

    /**
     * @dataProvider genericVectors
     */
    #[DataProvider('genericVectors')]
    public function test_check_matches_wordpress(string $plain, string $hash, bool $accepts): void
    {
        $this->assertSame($accepts, FastHash::check($plain, $hash));
    }

    public function test_hash_gives_the_wordpress_value(): void
    {
        $this->assertSame(
            '$generic$JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA7',
            FastHash::hash('PBfixtureAppPassword0001')
        );
    }

    public function test_hash_round_trips(): void
    {
        $this->assertTrue(FastHash::check('another-plain', FastHash::hash('another-plain')));
        $this->assertFalse(FastHash::check('another-plain', FastHash::hash('another-plaiN')));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function otherHashes(): array
    {
        return [
            'phpass' => ['$P$B9IIjEHlx4f6xojhtuWiZAyJrupAiD1'],
            'empty' => [''],
            'prefix only' => ['$generic$'],
            'no prefix' => ['JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA7'],
            'truncated' => ['$generic$JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA'],
        ];
    }

    /**
     * @dataProvider otherHashes
     */
    #[DataProvider('otherHashes')]
    public function test_check_refuses_other_hashes(string $hash): void
    {
        $this->assertFalse(FastHash::check('PBfixtureAppPassword0001', $hash));
    }

    public function test_check_is_false_without_sodium(): void
    {
        $this->assertFalse(FastHashWithoutSodium::check(
            'PBfixtureAppPassword0001',
            '$generic$JyDvmYbKVNSU0kAtDPFX8iG_s9S77Vz8NCaU9GA7'
        ));
    }
}

class FastHashWithoutSodium extends FastHash
{
    protected static function sodiumAvailable(): bool
    {
        return false;
    }
}
