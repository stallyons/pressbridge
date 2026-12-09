<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Support;

/**
 * Formats a stored amount ("57.00000000", "5", "5.5") as a decimal string
 * with a fixed number of decimals, rounding half away from zero. The digits
 * are worked on as a string, so no float rounding creeps in.
 *
 * @internal
 */
final class Money
{
    /** Decimals kept of an amount a database driver returns as a float. */
    private const FLOAT_DECIMALS = 10;

    /**
     * The amount with $decimals decimals, or null when the value is missing,
     * empty or not a plain decimal number.
     */
    public static function format(mixed $value, int $decimals): ?string
    {
        $decimals = max(0, $decimals);

        if (is_int($value)) {
            $value = (string) $value;
        } elseif (is_float($value)) {
            // Some drivers (SQLite) return numeric columns as numbers.
            if (! is_finite($value)) {
                return null;
            }

            $value = sprintf('%.'.self::FLOAT_DECIMALS.'F', $value);
        }

        if (! is_string($value) || preg_match('/^([+-]?)([0-9]*)(?:\.([0-9]*))?$/', trim($value), $parts) !== 1) {
            return null;
        }

        $whole = $parts[2];
        $fraction = $parts[3] ?? '';

        if ($whole === '' && $fraction === '') {
            return null;
        }

        $fraction = str_pad($fraction, $decimals + 1, '0');
        $digits = ($whole === '' ? '0' : $whole).substr($fraction, 0, $decimals);

        if ($fraction[$decimals] >= '5') {
            $digits = self::increment($digits);
        }

        $digits = str_pad(ltrim($digits, '0'), $decimals + 1, '0', STR_PAD_LEFT);
        $negative = $parts[1] === '-' && trim($digits, '0') !== '';
        $sign = $negative ? '-' : '';

        if ($decimals === 0) {
            return $sign.$digits;
        }

        return $sign.substr($digits, 0, -$decimals).'.'.substr($digits, -$decimals);
    }

    /**
     * Adds one to a string of digits.
     */
    private static function increment(string $digits): string
    {
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            if ($digits[$i] !== '9') {
                $digits[$i] = (string) ((int) $digits[$i] + 1);

                return $digits;
            }

            $digits[$i] = '0';
        }

        return '1'.$digits;
    }
}
