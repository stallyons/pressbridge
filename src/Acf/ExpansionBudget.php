<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use Stallyons\PressBridge\Acf\Store\ValueStore;

/**
 * How much more work one field value may do: how many more clones it may
 * expand, or how many more repeater rows it may build. Everything read
 * within the value, including the containers built later when they are
 * read, spends from the same budget, so a definition that clones itself
 * many times over, or corrupt row counts nested in each other, can't make
 * one value take unbounded work.
 *
 * The budget is a fixed allowance plus the number of rows in a store. The
 * store is counted only when something is spent, and at first only as far
 * as its rows are loaded: a read that spends nothing, or less than what is
 * loaded, never makes a partial load complete itself.
 *
 * @internal
 */
final class ExpansionBudget
{
    private int $spent = 0;

    /** What may be spent as far as known so far; null before the first spend. */
    private ?int $limit = null;

    /** Whether $limit counts every row of the store. */
    private bool $final = false;

    public function __construct(private int $allowance, private ?ValueStore $store = null) {}

    /**
     * Spends one: false when none is left.
     */
    public function spend(): bool
    {
        return $this->take(1) === 1;
    }

    /**
     * Spends up to $wanted and returns how many were spent.
     */
    public function take(int $wanted): int
    {
        if ($wanted <= 0) {
            return 0;
        }

        if ($this->limit === null) {
            $this->limit = $this->allowance + ($this->store?->knownSize() ?? 0);
            $this->final = $this->store === null;
        }

        if (! $this->final && $this->limit - $this->spent < $wanted && $this->store !== null) {
            $this->limit = $this->allowance + $this->store->size();
            $this->final = true;
        }

        $granted = max(0, min($wanted, $this->limit - $this->spent));
        $this->spent += $granted;

        return $granted;
    }
}
