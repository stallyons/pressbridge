<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * PHPUnit 9 (the Laravel 9 cells) reads only docblock annotations, and
 * PHPUnit 12 reads only attributes, so every DataProvider and Group attribute
 * on a test needs its docblock twin.
 */
final class TestAnnotationTwinsTest extends TestCase
{
    public function test_every_data_provider_and_group_attribute_has_a_docblock_twin(): void
    {
        $missing = [];
        $root = dirname(__DIR__);
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS));

        foreach ($files as $file) {
            if (! $file->isFile() || $file->getExtension() !== 'php') {
                continue;
            }

            $source = (string) file_get_contents($file->getPathname());

            // A docblock (optional), then attributes, then the method.
            preg_match_all(
                '~(/\*\*(?:(?!\*/).)*\*/\s*)?((?:#\[[^\]]*\]\s*)+)(?:public|protected|private)?\s*(?:static\s+)?function\s+(\w+)~s',
                $source,
                $methods,
                PREG_SET_ORDER
            );

            foreach ($methods as $method) {
                $docblock = $method[1];
                $attributes = $method[2];
                $name = substr($file->getPathname(), strlen($root) + 1).'::'.$method[3];

                preg_match_all("~#\[DataProvider\('(\w+)'\)\]~", $attributes, $providers);
                foreach ($providers[1] as $provider) {
                    if (! preg_match('~@dataProvider\s+'.preg_quote($provider, '~').'\b~', $docblock)) {
                        $missing[] = $name.' lacks @dataProvider '.$provider;
                    }
                }

                preg_match_all("~#\[Group\('([^']+)'\)\]~", $attributes, $groups);
                foreach ($groups[1] as $group) {
                    if (! preg_match('~@group\s+'.preg_quote($group, '~').'(\s|\*)~', $docblock)) {
                        $missing[] = $name.' lacks @group '.$group;
                    }
                }
            }
        }

        $this->assertSame([], $missing);
    }
}
