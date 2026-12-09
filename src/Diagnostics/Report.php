<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Diagnostics;

/**
 * The rows of a doctor run, in order.
 */
final class Report
{
    /**
     * @param  list<Check>  $checks
     */
    public function __construct(private array $checks) {}

    /**
     * @return list<Check>
     */
    public function checks(): array
    {
        return $this->checks;
    }

    /**
     * True when no row failed. Warnings do not fail a report.
     */
    public function passed(): bool
    {
        foreach ($this->checks as $check) {
            if ($check->status() === Check::FAIL) {
                return false;
            }
        }

        return true;
    }
}
