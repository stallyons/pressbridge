<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Hashing;

use Illuminate\Contracts\Hashing\Hasher;
use InvalidArgumentException;
use Throwable;

/**
 * Verifies every password format WordPress has used and reports which one a hash is.
 *
 * info() gives a null algo for an unrecognised hash, because Laravel treats any non-null algo as
 * "already hashed" and would store a plaintext value as is.
 *
 * Cost: a stored phpass hash sets its own round count, and a stored bcrypt or Argon2 hash carries its
 * own cost, so a crafted database row can make one check slow. That is the same trust boundary as the
 * database itself.
 */
final class WordPressHasher implements Hasher
{
    /** A complete bcrypt hash: 53 characters after the cost. */
    private const BCRYPT_SHAPE = '/^\$2[aby]\$\d\d\$[.\/0-9A-Za-z]{53}$/D';

    /** The parts of an Argon2 hash: parameters, salt and digest. */
    private const ARGON_SHAPE = '/^\$argon2id?\$(v=\d+\$)?m=\d+,t=\d+,p=\d+\$[A-Za-z0-9+\/]+\$[A-Za-z0-9+\/]+$/D';

    /** A complete phpass hash: 34 characters. */
    private const PHPASS_SHAPE = '/^\$[PH]\$[.\/0-9A-Za-z]{31}$/D';

    public const FORMAT_WP_BCRYPT = 'wp-bcrypt';

    public const FORMAT_PHPASS = 'phpass';

    private const WP_PREFIX = '$wp$2y$';

    private string $format;

    /**
     * @param  string  $format  the format make() writes: FORMAT_PHPASS (every WordPress
     *                          version reads it) or FORMAT_WP_BCRYPT (WordPress 6.8+)
     *
     * @throws InvalidArgumentException for any other format
     */
    public function __construct(string $format = self::FORMAT_PHPASS)
    {
        if ($format !== self::FORMAT_WP_BCRYPT && $format !== self::FORMAT_PHPASS) {
            throw new InvalidArgumentException('Unknown password format.');
        }

        $this->format = $format;
    }

    /**
     * The format make() writes and needsRehash() expects.
     */
    public function format(): string
    {
        return $this->format;
    }

    /**
     * @param  mixed  $hashedValue
     * @return array{algo: string|null, algoName: string, options: array<string, mixed>}
     */
    public function info($hashedValue): array
    {
        if (! is_string($hashedValue)) {
            return ['algo' => null, 'algoName' => 'unknown', 'options' => []];
        }

        try {
            if (strpos($hashedValue, self::WP_PREFIX) === 0 && preg_match(self::BCRYPT_SHAPE, substr($hashedValue, 3)) === 1) {
                return ['algo' => 'wp-bcrypt', 'algoName' => 'wp-bcrypt', 'options' => $this->bcryptOptions(substr($hashedValue, 3))];
            }

            if (preg_match(self::BCRYPT_SHAPE, $hashedValue) === 1) {
                return ['algo' => 'bcrypt', 'algoName' => 'bcrypt', 'options' => $this->bcryptOptions($hashedValue)];
            }

            foreach (['argon2id', 'argon2i'] as $argon) {
                if (strpos($hashedValue, '$'.$argon.'$') === 0 && preg_match(self::ARGON_SHAPE, $hashedValue) === 1
                    && password_get_info($hashedValue)['algoName'] === $argon) {
                    return ['algo' => $argon, 'algoName' => $argon, 'options' => $this->argonOptions($hashedValue)];
                }
            }

            if (preg_match(self::PHPASS_SHAPE, $hashedValue) === 1) {
                return ['algo' => 'phpass', 'algoName' => 'phpass', 'options' => []];
            }

            if ($this->isMd5($hashedValue)) {
                return ['algo' => 'md5', 'algoName' => 'md5', 'options' => []];
            }
        } catch (Throwable $e) {
            // Fall through to unknown.
        }

        return ['algo' => null, 'algoName' => 'unknown', 'options' => []];
    }

    /**
     * @param  mixed  $value
     * @param  mixed  $hashedValue
     * @param  array<string, mixed>  $options
     */
    public function check(#[\SensitiveParameter] $value, $hashedValue, array $options = []): bool
    {
        try {
            $value = $this->passwordString($value);

            if ($value === null || ! is_string($hashedValue) || $hashedValue === '') {
                return false;
            }

            if (strlen($value) > Phpass::MAX_LENGTH) {
                return false;
            }

            if (strpos($hashedValue, self::WP_PREFIX) === 0) {
                $prehash = base64_encode(hash_hmac('sha384', $value, 'wp-sha384', true));

                return password_verify($prehash, substr($hashedValue, 3));
            }

            if (strpos($hashedValue, '$wp$') === 0) {
                return false;
            }

            if (preg_match('/^\$2[yab]\$/', $hashedValue) === 1
                || strpos($hashedValue, '$argon2i$') === 0
                || strpos($hashedValue, '$argon2id$') === 0) {
                return password_verify($value, $hashedValue);
            }

            if (strpos($hashedValue, '$P$') === 0 || strpos($hashedValue, '$H$') === 0) {
                return Phpass::check($value, $hashedValue);
            }

            if ($this->isMd5($hashedValue)) {
                return hash_equals($hashedValue, md5($value));
            }

            return false;
        } catch (Throwable $e) {
            // Defence in depth: should a PHP version start throwing from the password functions, still answer false.
            return false;
        }
    }

    /**
     * Hashes a password in the configured format. The $options argument is ignored: the cost is PHP's default, as WordPress does.
     * Surrounding whitespace is trimmed, as WordPress does, and the trimmed value may be at most 4,096 bytes.
     *
     * @param  mixed  $value
     * @param  array<string, mixed>  $options
     */
    public function make(#[\SensitiveParameter] $value, array $options = []): string
    {
        $value = $this->passwordString($value);

        if ($value === null) {
            throw new InvalidArgumentException('The password must be a string.');
        }

        $trimmed = trim($value);

        if (strlen($trimmed) > Phpass::MAX_LENGTH) {
            throw new InvalidArgumentException('The password is longer than 4096 bytes.');
        }

        if ($this->format === self::FORMAT_WP_BCRYPT) {
            $prehash = base64_encode(hash_hmac('sha384', $trimmed, 'wp-sha384', true));

            return '$wp'.password_hash($prehash, PASSWORD_BCRYPT);
        }

        return Phpass::hash($trimmed);
    }

    /**
     * @param  mixed  $hashedValue
     * @param  array<string, mixed>  $options
     */
    public function needsRehash($hashedValue, array $options = []): bool
    {
        if (! is_string($hashedValue)) {
            return true;
        }

        if ($this->format === self::FORMAT_WP_BCRYPT) {
            return strpos($hashedValue, self::WP_PREFIX) !== 0
                || password_needs_rehash(substr($hashedValue, 3), PASSWORD_BCRYPT);
        }

        foreach (['$P$', '$H$', self::WP_PREFIX, '$2y$', '$2a$', '$2b$', '$argon2i$', '$argon2id$'] as $prefix) {
            if (strpos($hashedValue, $prefix) === 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Strings, integers and Stringable objects count as passwords; anything else gives null.
     *
     * @param  mixed  $value
     */
    private function passwordString(#[\SensitiveParameter] $value): ?string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || (is_object($value) && method_exists($value, '__toString'))) {
            return (string) $value;
        }

        return null;
    }

    private function isMd5(string $hash): bool
    {
        return strlen($hash) === 32 && ctype_xdigit($hash);
    }

    /**
     * @return array<string, mixed>
     */
    private function bcryptOptions(string $bcrypt): array
    {
        $info = password_get_info($bcrypt);

        return ['cost' => (int) ($info['options']['cost'] ?? 0)];
    }

    /**
     * @return array<string, mixed>
     */
    private function argonOptions(string $hash): array
    {
        return password_get_info($hash)['options'];
    }
}
