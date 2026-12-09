<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;

/**
 * The application's config repository, or null when there is none (plain
 * Capsule use, without Laravel's config).
 *
 * @internal
 */
final class ContainerConfig
{
    public static function repository(): ?Repository
    {
        $container = Container::getInstance();

        if (! $container->bound('config')) {
            return null;
        }

        /** @var mixed $config Laravel's config repository, or a Fluent under Capsule */
        $config = $container->make('config');

        return $config instanceof Repository ? $config : null;
    }
}
