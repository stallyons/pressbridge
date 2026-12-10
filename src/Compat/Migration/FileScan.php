<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Compat\Migration;

/**
 * The result of scanning one file for Corcel references.
 *
 * @internal
 */
final class FileScan
{
    /** @var list<Finding> */
    private array $findings;

    private ?string $newContent;

    private ?string $error;

    /**
     * @param  list<Finding>  $findings
     */
    public function __construct(array $findings, ?string $newContent = null, ?string $error = null)
    {
        $this->findings = $findings;
        $this->newContent = $newContent;
        $this->error = $error;
    }

    /**
     * @return list<Finding>
     */
    public function findings(): array
    {
        return $this->findings;
    }

    /**
     * The rewritten file, or null when nothing is rewritten.
     */
    public function newContent(): ?string
    {
        return $this->newContent;
    }

    /**
     * Why the file was skipped: it did not parse before or after the change.
     */
    public function error(): ?string
    {
        return $this->error;
    }
}
