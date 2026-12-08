<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Hashing;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * The portable phpass password hash ("$P$" and "$H$"), written from the public-domain
 * algorithm description: salted, iterated MD5 with a custom base64 alphabet.
 */
final class Phpass
{
    public const MAX_LENGTH = 4096;

    private const ITOA64 = './0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz';

    private const HASH_LENGTH = 34;

    private const SETTING_LENGTH = 12;

    private const MIN_LOG2 = 7;

    private const MAX_LOG2 = 30;

    private const NEW_LOG2 = 13;

    /**
     * Hash a password with a fresh random salt (count character "B", alphabet index 13, so 2^13 rounds; prefix "$P$").
     *
     * @throws InvalidArgumentException when the password is longer than MAX_LENGTH bytes
     */
    public static function hash(#[SensitiveParameter] string $password): string
    {
        if (strlen($password) > self::MAX_LENGTH) {
            throw new InvalidArgumentException('Password is longer than '.self::MAX_LENGTH.' bytes.');
        }

        $setting = '$P$'.self::ITOA64[self::NEW_LOG2].self::encode(random_bytes(6), 6);

        return self::digest($password, $setting, self::NEW_LOG2);
    }

    /**
     * Verify a password against a "$P$" or "$H$" hash. Malformed hashes give false.
     *
     * A stored hash may ask for up to 2^30 MD5 rounds (phpass's own limit), so a crafted
     * database row costs CPU time.
     */
    public static function check(#[SensitiveParameter] string $password, string $hash): bool
    {
        if (strlen($password) > self::MAX_LENGTH || strlen($hash) !== self::HASH_LENGTH) {
            return false;
        }

        $computed = self::crypt($password, $hash);

        return $computed !== null && hash_equals($hash, $computed);
    }

    private static function crypt(#[SensitiveParameter] string $password, string $setting): ?string
    {
        $prefix = substr($setting, 0, 3);

        if ($prefix !== '$P$' && $prefix !== '$H$') {
            return null;
        }

        $log2 = strpos(self::ITOA64, $setting[3]);

        if ($log2 === false || $log2 < self::MIN_LOG2 || $log2 > self::MAX_LOG2) {
            return null;
        }

        if (strlen($setting) < self::SETTING_LENGTH) {
            return null;
        }

        return self::digest($password, $setting, $log2);
    }

    private static function digest(#[SensitiveParameter] string $password, string $setting, int $log2): string
    {
        $hash = md5(substr($setting, 4, 8).$password, true);
        $count = 1 << $log2;

        do {
            $hash = md5($hash.$password, true);
        } while (--$count);

        return substr($setting, 0, self::SETTING_LENGTH).self::encode($hash, 16);
    }

    private static function encode(string $input, int $count): string
    {
        $output = '';
        $i = 0;

        do {
            $value = ord($input[$i++]);
            $output .= self::ITOA64[$value & 0x3F];

            if ($i < $count) {
                $value |= ord($input[$i]) << 8;
            }

            $output .= self::ITOA64[($value >> 6) & 0x3F];

            if ($i++ >= $count) {
                break;
            }

            if ($i < $count) {
                $value |= ord($input[$i]) << 16;
            }

            $output .= self::ITOA64[($value >> 12) & 0x3F];

            if ($i++ >= $count) {
                break;
            }

            $output .= self::ITOA64[($value >> 18) & 0x3F];
        } while ($i < $count);

        return $output;
    }
}
