<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Tests\TestCase;

class DependencyAllowListTest extends TestCase
{
    private const ALLOWED = [
        'illuminate/database',
        'illuminate/support',
        'thunderer/shortcode',
        'paragonie/sodium_compat',
    ];

    private const FORBIDDEN_FRAGMENTS = ['wordpress', 'wp-', 'woocommerce', 'advanced-custom-fields'];

    /**
     * @group TC-119
     */
    #[Group('TC-119')]
    public function test_runtime_requirements_are_on_the_allow_list(): void
    {
        $composer = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);
        $this->assertIsArray($composer);

        foreach (array_keys($composer['require']) as $package) {
            $allowed = $package === 'php'
                || str_starts_with($package, 'ext-')
                || in_array($package, self::ALLOWED, true);
            $this->assertTrue($allowed, "Runtime requirement {$package} is not on the allow list.");

            foreach (self::FORBIDDEN_FRAGMENTS as $fragment) {
                $this->assertStringNotContainsString($fragment, $package);
            }
        }
    }
}
