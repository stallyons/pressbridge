<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\PhpunitConfig;

class PhpunitConfigTest extends TestCase
{
    /**
     * @return array<string, array{string, string}>
     */
    public static function versions(): array
    {
        return [
            '9.6' => ['9.6.39', 'phpunit-9.xml.dist'],
            '10.5' => ['10.5.67', 'phpunit.xml.dist'],
            '11.5' => ['11.5.58', 'phpunit.xml.dist'],
            '12.5' => ['12.5.47', 'phpunit.xml.dist'],
        ];
    }

    /**
     * @dataProvider versions
     */
    #[DataProvider('versions')]
    public function test_config_file_matches_phpunit_version(string $version, string $expected): void
    {
        $this->assertSame($expected, PhpunitConfig::forVersion($version));
    }

    public function test_below_9_6_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PhpunitConfig::forVersion('9.5.28');
    }

    public function test_garbage_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        PhpunitConfig::forVersion('abc');
    }
}
