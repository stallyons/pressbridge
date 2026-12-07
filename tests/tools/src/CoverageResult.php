<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools;

final class CoverageResult
{
    /**
     * @param  list<string>  $lines
     */
    public function __construct(private bool $passed, private array $lines)
    {
    }

    public function passed(): bool
    {
        return $this->passed;
    }

    /**
     * @return list<string>
     */
    public function lines(): array
    {
        return $this->lines;
    }
}
