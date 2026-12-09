<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Services;

use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Model\User;

/**
 * Corcel-compatible password helper: makeHash() and check().
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
final class PasswordService
{
    private ?WordPressHasher $hasher;

    /**
     * Without a hasher, each call uses the format the site can read
     * (see HashFormat), on the default connection.
     */
    public function __construct(?WordPressHasher $hasher = null)
    {
        $this->hasher = $hasher;
    }

    private function hasher(): WordPressHasher
    {
        return $this->hasher ?? HashFormat::hasherFor(new User);
    }

    /**
     * @param  mixed  $password
     */
    public function makeHash(#[\SensitiveParameter] $password): string
    {
        return $this->hasher()->make($password);
    }

    /**
     * @param  mixed  $password
     * @param  mixed  $hash
     */
    public function check(#[\SensitiveParameter] $password, $hash): bool
    {
        return ($this->hasher ?? new WordPressHasher)->check($password, $hash);
    }
}
