<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Laravel;

use Illuminate\Config\Repository;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\CorcelConfigFallback;
use Stallyons\PressBridge\Tests\TestCase;

class CorcelConfigFallbackTest extends TestCase
{
    /**
     * @group TC-004
     */
    #[Group('TC-004')]
    public function test_copies_corcel_keys_when_pressbridge_config_is_absent(): void
    {
        $config = new Repository([
            'corcel' => [
                'connection' => 'wp2',
                'post_types' => ['video' => 'App\\Video'],
                'shortcodes' => ['gallery' => 'App\\Gallery'],
                'shortcode_parser' => 'App\\Parser',
                'unknown' => 'ignored',
            ],
        ]);

        $this->assertTrue(CorcelConfigFallback::apply($config));
        $this->assertSame([
            'connection' => 'wp2',
            'post_types' => ['video' => 'App\\Video'],
            'shortcodes' => ['gallery' => 'App\\Gallery'],
            'shortcode_parser' => 'App\\Parser',
        ], $config->get('pressbridge'));
    }

    public function test_copies_only_the_keys_corcel_defines(): void
    {
        $config = new Repository(['corcel' => ['connection' => 'wp2']]);

        $this->assertTrue(CorcelConfigFallback::apply($config));
        $this->assertSame(['connection' => 'wp2'], $config->get('pressbridge'));
    }

    public function test_corcel_config_without_connection_uses_the_default_connection(): void
    {
        $config = new Repository(['corcel' => ['post_types' => []]]);

        $this->assertTrue(CorcelConfigFallback::apply($config));
        $this->assertSame(['post_types' => [], 'connection' => null], $config->get('pressbridge'));
    }

    public function test_does_nothing_when_pressbridge_config_exists(): void
    {
        $config = new Repository([
            'pressbridge' => ['connection' => 'mine'],
            'corcel' => ['connection' => 'wp2'],
        ]);

        $this->assertFalse(CorcelConfigFallback::apply($config));
        $this->assertSame(['connection' => 'mine'], $config->get('pressbridge'));
    }

    public function test_does_nothing_without_corcel_config(): void
    {
        $config = new Repository([]);

        $this->assertFalse(CorcelConfigFallback::apply($config));
        $this->assertFalse($config->has('pressbridge'));
    }

    public function test_does_nothing_when_corcel_config_is_not_an_array(): void
    {
        $config = new Repository(['corcel' => 'oops']);

        $this->assertFalse(CorcelConfigFallback::apply($config));
        $this->assertFalse($config->has('pressbridge'));
    }
}
