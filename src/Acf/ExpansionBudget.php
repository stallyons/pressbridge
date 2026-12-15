<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

/**
 * How many more clones one field value may expand. Every clone read within
 * the value, including the containers built later when they are read,
 * spends from the same budget, so a definition that clones itself many
 * times over can't make one value take unbounded work.
 *
 * @internal
 */
final class ExpansionBudget
{
    public function __construct(private int $left) {}

    /**
     * Spends one expansion: false when none is left.
     */
    public function spend(): bool
    {
        if ($this->left <= 0) {
            return false;
        }

        $this->left--;

        return true;
    }
}
