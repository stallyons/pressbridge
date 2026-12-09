<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support;

use Illuminate\Pagination\AbstractCursorPaginator;
use Illuminate\Pagination\AbstractPaginator;
use ReflectionProperty;

/**
 * Undoes the process-wide state a booted Laravel app leaves behind.
 *
 * A Testbench app points the paginator's static resolvers at its own
 * container. Once that app is torn down, any later test that paginates
 * outside Laravel would call into the dead container ("Target class
 * [request] does not exist"). Tests that boot an app in the same run as
 * plain integration tests call this from tearDown().
 */
final class LaravelGlobals
{
    public static function forgetPaginationResolvers(): void
    {
        $properties = [
            [AbstractPaginator::class, 'currentPathResolver'],
            [AbstractPaginator::class, 'currentPageResolver'],
            [AbstractPaginator::class, 'queryStringResolver'],
            [AbstractPaginator::class, 'viewFactoryResolver'],
            [AbstractCursorPaginator::class, 'currentCursorResolver'],
        ];

        foreach ($properties as [$class, $name]) {
            if (! property_exists($class, $name)) {
                continue;
            }

            $property = new ReflectionProperty($class, $name);
            $property->setAccessible(true);
            $property->setValue(null, null);
        }
    }
}
