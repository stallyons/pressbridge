<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;

/**
 * A class cast that records every get() call it receives.
 *
 * @implements CastsAttributes<mixed, mixed>
 */
class RecordingCast implements CastsAttributes
{
    /** @var list<array{mixed, string, mixed, array<string, mixed>}> */
    public static array $calls = [];

    /**
     * @param  mixed  $model
     * @param  mixed  $value
     * @param  array<string, mixed>  $attributes
     * @return mixed
     */
    public function get($model, string $key, $value, array $attributes)
    {
        self::$calls[] = [$model, $key, $value, $attributes];

        return ['cast' => $value];
    }

    /**
     * @param  mixed  $model
     * @param  mixed  $value
     * @param  array<string, mixed>  $attributes
     * @return mixed
     */
    public function set($model, string $key, $value, array $attributes)
    {
        return $value;
    }
}
