<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Laravel;

use Stallyons\PressBridge\Laravel\ConfigDefaults;
use Stallyons\PressBridge\Tests\TestCase;

class ConfigDefaultsTest extends TestCase
{
    public function test_missing_keys_get_defaults_at_every_level(): void
    {
        $merged = ConfigDefaults::merge(
            ['a' => 1, 'auth' => ['x' => 'auto', 'y' => false, 'deep' => ['z' => 1]]],
            ['auth' => ['y' => true, 'deep' => []]]
        );

        $this->assertSame(['auth' => ['y' => true, 'deep' => ['z' => 1], 'x' => 'auto'], 'a' => 1], $merged);
    }

    public function test_lists_and_empty_arrays_are_replaced_not_combined(): void
    {
        $merged = ConfigDefaults::merge(
            ['pipeline' => ['blocks', 'shortcodes', 'autop'], 'post_types' => []],
            ['pipeline' => ['shortcodes'], 'post_types' => ['video' => 'App\Video']]
        );

        $this->assertSame(['shortcodes'], $merged['pipeline']);
        $this->assertSame(['video' => 'App\Video'], $merged['post_types']);
    }

    public function test_user_values_and_extra_keys_win(): void
    {
        $merged = ConfigDefaults::merge(
            ['connection' => 'wordpress', 'auth' => ['x' => 'auto']],
            ['connection' => 'wp2', 'auth' => null, 'extra' => true]
        );

        $this->assertSame(['connection' => 'wp2', 'auth' => null, 'extra' => true], $merged);
    }
}
