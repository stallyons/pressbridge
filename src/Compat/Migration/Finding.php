<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Compat\Migration;

/**
 * One Corcel reference found in a file: rewritten, to change by hand, or
 * reported for information only.
 *
 * @internal
 */
final class Finding
{
    /** Rewritten automatically. */
    public const REWRITE = 'rewrite';

    /** Must be changed by hand. */
    public const MANUAL = 'manual';

    /** For information only; left as it is. */
    public const NOTICE = 'notice';

    private string $kind;

    private string $file;

    private int $line;

    private string $found;

    private ?string $replacement;

    private string $reason;

    public function __construct(string $kind, string $file, int $line, string $found, ?string $replacement, string $reason)
    {
        $this->kind = $kind;
        $this->file = $file;
        $this->line = $line;
        $this->found = $found;
        $this->replacement = $replacement;
        $this->reason = $reason;
    }

    public function kind(): string
    {
        return $this->kind;
    }

    public function file(): string
    {
        return $this->file;
    }

    public function line(): int
    {
        return $this->line;
    }

    public function found(): string
    {
        return $this->found;
    }

    /**
     * The new text, or for a manual finding or notice a hint at it. Null
     * when there is nothing to suggest.
     */
    public function replacement(): ?string
    {
        return $this->replacement;
    }

    public function reason(): string
    {
        return $this->reason;
    }
}
