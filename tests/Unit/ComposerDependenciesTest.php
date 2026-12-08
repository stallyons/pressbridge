<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Tests\TestCase;

class ComposerDependenciesTest extends TestCase
{
    /**
     * @group TC-069
     */
    #[Group('TC-069')]
    public function test_no_phpass_package_is_required(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

        $this->assertIsArray($composer);

        foreach (['require', 'require-dev'] as $section) {
            foreach (array_keys($composer[$section] ?? []) as $package) {
                $this->assertStringNotContainsString('phpass', (string) $package, $section);
            }
        }
    }
}
