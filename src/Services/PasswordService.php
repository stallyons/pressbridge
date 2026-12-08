<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Services;

use Stallyons\PressBridge\Hashing\WordPressHasher;

/**
 * Corcel-compatible password helper: makeHash() and check().
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
final class PasswordService
{
    private WordPressHasher $hasher;

    public function __construct(?WordPressHasher $hasher = null)
    {
        $this->hasher = $hasher ?? new WordPressHasher;
    }

    /**
     * @param  mixed  $password
     */
    public function makeHash(#[\SensitiveParameter] $password): string
    {
        return $this->hasher->make($password);
    }

    /**
     * @param  mixed  $password
     * @param  mixed  $hash
     */
    public function check(#[\SensitiveParameter] $password, $hash): bool
    {
        return $this->hasher->check($password, $hash);
    }
}
