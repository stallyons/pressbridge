<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Tools;

use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tools\PhpunitCommand;

class PhpunitCommandTest extends TestCase
{
    public function test_command_is_php_binary_plus_phpunit_script(): void
    {
        $command = PhpunitCommand::build('php', '/r', 'phpunit.xml.dist', ['--group', 'TC-1']);

        $this->assertSame('php', $command[0]);
        $this->assertStringEndsWith(
            'vendor/phpunit/phpunit/phpunit',
            str_replace('\\', '/', $command[1])
        );
        $this->assertSame(
            ['-c', '/r'.DIRECTORY_SEPARATOR.'phpunit.xml.dist', '--group', 'TC-1'],
            array_slice($command, 2)
        );
    }
}
