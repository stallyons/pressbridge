<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Hashing;

use RuntimeException;
use SensitiveParameter;

/**
 * The "$generic$" fast hash WordPress 6.8 and later uses for application
 * passwords: an unsalted BLAKE2b digest (30 bytes, keyed with a fixed
 * string), base64url-encoded without padding. It is meant for long random
 * secrets only, never for passwords a person chose.
 *
 * Needs sodium_crypto_generichash() from ext-sodium or paragonie/sodium_compat.
 */
class FastHash
{
    private const MARKER = '$generic$';

    private const CONTEXT = 'wp_fast_hash_6.8+';

    private const LENGTH = 30;

    /**
     * The "$generic$" hash of a value.
     *
     * @throws RuntimeException when neither ext-sodium nor sodium_compat is installed
     */
    public static function hash(#[SensitiveParameter] string $plain): string
    {
        if (! static::sodiumAvailable()) {
            throw new RuntimeException('The $generic$ hash needs ext-sodium or paragonie/sodium_compat.');
        }

        $digest = sodium_crypto_generichash($plain, self::CONTEXT, self::LENGTH);

        return self::MARKER.rtrim(strtr(base64_encode($digest), '+/', '-_'), '=');
    }

    /**
     * Whether a value matches a "$generic$" hash, in constant time. Any other
     * hash, or no sodium, gives false. Never throws.
     */
    public static function check(#[SensitiveParameter] string $plain, #[SensitiveParameter] string $hash): bool
    {
        if (! static::sodiumAvailable()) {
            return false;
        }

        // A hash without the marker can never equal the computed value.
        return hash_equals(static::hash($plain), $hash);
    }

    /**
     * Whether sodium_crypto_generichash() can be called.
     */
    protected static function sodiumAvailable(): bool
    {
        return function_exists('sodium_crypto_generichash');
    }
}
