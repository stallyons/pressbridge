<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools\FixtureBuilder;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\Fixtures\VersionMap;

/**
 * Harness test: the pinned WordPress versions used to build fixtures.
 */
class VersionMapTest extends TestCase
{
    private function map(): VersionMap
    {
        return VersionMap::fromJson((string) file_get_contents(dirname(__DIR__, 4).'/tests/fixtures/build/versions.json'));
    }

    public function test_has_ten_branches_in_order(): void
    {
        $this->assertSame(
            ['4.4', '4.9', '5.0', '5.6', '5.9', '6.4', '6.8', '6.9', '7.0', '7.1'],
            $this->map()->branches()
        );
    }

    public function test_unknown_version_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown WordPress branch "8.0"');

        $this->map()->get('8.0');
    }

    public function test_every_entry_has_all_keys(): void
    {
        foreach ($this->map()->branches() as $branch) {
            $entry = $this->map()->get($branch);

            $this->assertSame(['branch', 'wordpress', 'php', 'wp_cli', 'db'], array_keys($entry));
            $this->assertSame($branch, $entry['branch']);

            foreach ($entry as $key => $value) {
                $this->assertNotSame('', $value, "{$branch} {$key}");
            }
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function branches(): array
    {
        return [
            '4.4' => ['4.4'], '4.9' => ['4.9'], '5.0' => ['5.0'], '5.6' => ['5.6'], '5.9' => ['5.9'],
            '6.4' => ['6.4'], '6.8' => ['6.8'], '6.9' => ['6.9'], '7.0' => ['7.0'], '7.1' => ['7.1'],
        ];
    }

    /**
     * @dataProvider branches
     */
    #[DataProvider('branches')]
    public function test_wordpress_version_belongs_to_branch(string $branch): void
    {
        $this->assertStringStartsWith($branch.'.', $this->map()->get($branch)['wordpress']);
    }

    public function test_entry_missing_key_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('missing "db"');

        VersionMap::fromJson('{"versions": [{"branch": "7.1", "wordpress": "7.1.5", "php": "8.4", "wp_cli": "3.0.1"}]}');
    }

    public function test_invalid_json_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        VersionMap::fromJson('nope');
    }
}
