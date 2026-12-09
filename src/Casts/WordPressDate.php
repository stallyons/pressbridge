<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Casts;

use DateTimeInterface;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A WordPress DATETIME column: local wall-clock time stored as "Y-m-d H:i:s",
 * with "0000-00-00 00:00:00" for "no date" (the columns are NOT NULL).
 *
 * @implements CastsAttributes<Carbon, mixed>
 */
class WordPressDate implements CastsAttributes
{
    public const ZERO_DATE = '0000-00-00 00:00:00';

    public const FORMAT = 'Y-m-d H:i:s';

    /**
     * The stored date as a Carbon in the app timezone, or null for a zero date.
     *
     * @param  Model  $model
     * @param  string  $key
     * @param  mixed  $value
     * @param  array<string, mixed>  $attributes
     */
    public function get($model, $key, $value, $attributes): ?Carbon
    {
        return self::parse($value);
    }

    /**
     * @param  Model  $model
     * @param  string  $key
     * @param  mixed  $value
     * @param  array<string, mixed>  $attributes
     */
    public function set($model, $key, $value, $attributes): string
    {
        return self::toStorage($value);
    }

    /**
     * Any date value as the string WordPress stores: DateTime objects are
     * converted to the app timezone, strings and timestamps are read in it,
     * and null or an empty string becomes the zero date.
     */
    public static function toStorage(mixed $value): string
    {
        if ($value === null || $value === '' || $value === self::ZERO_DATE) {
            return self::ZERO_DATE;
        }

        $timezone = date_default_timezone_get();

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->setTimezone($timezone)->format(self::FORMAT);
        }

        if (is_int($value) || is_float($value) || (is_string($value) && is_numeric($value))) {
            return Carbon::createFromTimestamp((float) $value, $timezone)->format(self::FORMAT);
        }

        if (! is_string($value)) {
            throw new \InvalidArgumentException('A WordPress date must be a date string, a timestamp or a DateTimeInterface.');
        }

        return Carbon::parse($value, $timezone)->setTimezone($timezone)->format(self::FORMAT);
    }

    /**
     * A stored date string as a Carbon in the app timezone (null for a zero or empty date).
     */
    public static function parse(mixed $value): ?Carbon
    {
        if ($value === null || $value === '' || $value === self::ZERO_DATE) {
            return null;
        }

        if ($value instanceof DateTimeInterface) {
            return Carbon::instance($value)->setTimezone(date_default_timezone_get());
        }

        $value = (string) (is_scalar($value) ? $value : '');
        $timezone = date_default_timezone_get();
        $date = Carbon::hasFormat($value, self::FORMAT) ? Carbon::createFromFormat(self::FORMAT, $value, $timezone) : false;

        return ($date instanceof Carbon ? $date : Carbon::parse($value, $timezone))->setTimezone($timezone);
    }

    /**
     * A stored local date string as the matching UTC string (zero stays zero).
     */
    public static function toGmt(mixed $local): string
    {
        $date = self::parse($local);

        return $date === null ? self::ZERO_DATE : $date->copy()->setTimezone('UTC')->format(self::FORMAT);
    }
}
