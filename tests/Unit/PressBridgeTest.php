<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit;

use Illuminate\Container\Container;
use Illuminate\Foundation\Application;
use Stallyons\PressBridge\PressBridge;
use Stallyons\PressBridge\Tests\TestCase;

class PressBridgeTest extends TestCase
{
    private ?Container $previous = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->previous = Container::getInstance();
    }

    protected function tearDown(): void
    {
        Container::setInstance($this->previous);
        parent::tearDown();
    }

    public function test_is_not_laravel_with_a_plain_container(): void
    {
        Container::setInstance(new Container);

        $this->assertFalse(PressBridge::isLaravel());
    }

    public function test_is_laravel_inside_a_laravel_application(): void
    {
        Container::setInstance(new Application(sys_get_temp_dir()));

        $this->assertTrue(PressBridge::isLaravel());
    }

    public function test_is_laravel_inside_a_lumen_application(): void
    {
        Container::setInstance(new class extends Container
        {
            public function version(): string
            {
                return 'Lumen (10.0.4) (Laravel Components ^10.0)';
            }
        });

        $this->assertTrue(PressBridge::isLaravel());
    }

    public function test_is_not_laravel_with_another_versioned_container(): void
    {
        Container::setInstance(new class extends Container
        {
            public function version(): string
            {
                return 'Something 1.0';
            }
        });

        $this->assertFalse(PressBridge::isLaravel());
    }
}
