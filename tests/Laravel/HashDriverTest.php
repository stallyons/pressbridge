<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Tests\Support\HashVectors;

/**
 * The "wordpress" driver the service provider adds to Laravel's hash manager.
 */
class HashDriverTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_wordpress_driver_resolves_to_the_wordpress_hasher(): void
    {
        $this->assertInstanceOf(WordPressHasher::class, Hash::driver('wordpress'));
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_driver_checks_a_wordpress_68_hash(): void
    {
        $vector = $this->vector('wp68/ascii-correct');
        $wrong = $this->vector('wp68/ascii-wrong');

        $this->assertStringStartsWith('$wp$2y$', $vector['hash']);
        $this->assertTrue(Hash::driver('wordpress')->check($vector['plain'], $vector['hash']));
        $this->assertFalse(Hash::driver('wordpress')->check($wrong['plain'], $wrong['hash']));
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_make_then_check_round_trips(): void
    {
        $hasher = Hash::driver('wordpress');
        $hash = $hasher->make('secret');

        $this->assertTrue($hasher->check('secret', $hash));
        $this->assertFalse($hasher->check('other', $hash));
        $this->assertFalse($hasher->needsRehash($hash));
        $this->assertSame('phpass', $hasher->info($hash)['algo']);
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_default_driver_is_unchanged(): void
    {
        $this->assertSame(config('hashing.driver'), Hash::getDefaultDriver());
        $this->assertNotSame('wordpress', Hash::getDefaultDriver());
        $this->assertNotInstanceOf(WordPressHasher::class, Hash::driver());
    }

    /**
     * @group TC-077
     */
    #[Group('TC-077')]
    public function test_provider_does_not_resolve_the_hash_manager(): void
    {
        $this->refreshApplication();

        $this->assertFalse($this->app->resolved('hash'));
    }

    /**
     * @return array{plain: string, hash: string}
     */
    private function vector(string $key): array
    {
        $checks = HashVectors::checks();

        if (! isset($checks[$key])) {
            throw new RuntimeException('Missing hash vector '.$key);
        }

        return $checks[$key];
    }
}
