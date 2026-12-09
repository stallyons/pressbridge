<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Diagnostics;

/**
 * One row of a doctor report: what was checked, how it went, and a detail
 * that never holds a secret.
 */
final class Check
{
    public const OK = 'ok';

    public const WARN = 'warn';

    public const FAIL = 'fail';

    public const INFO = 'info';

    /**
     * @param  string  $status  one of Check::OK, WARN, FAIL or INFO
     */
    public function __construct(
        private string $name,
        private string $status,
        private string $detail
    ) {}

    /**
     * What was checked, such as "Connection" or "Password hashes".
     */
    public function name(): string
    {
        return $this->name;
    }

    /**
     * One of Check::OK, WARN, FAIL or INFO.
     */
    public function status(): string
    {
        return $this->status;
    }

    /**
     * What was found, in one line, safe to paste into a bug report.
     */
    public function detail(): string
    {
        return $this->detail;
    }
}
