<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Exceptions;

use InvalidArgumentException;

/**
 * Terms given to attachTerms(), detachTerms() or syncTerms() that do not
 * exist in the taxonomy. Nothing was written.
 */
class TermNotFound extends InvalidArgumentException
{
    private string $taxonomy = '';

    /** @var list<int|string> */
    private array $missing = [];

    /**
     * @param  array<int|string>  $missing  the items as given (a Term model is listed by its term_id)
     */
    public static function items(string $taxonomy, array $missing): self
    {
        $missing = array_values($missing);

        $exception = new self(sprintf(
            'Terms not found in taxonomy [%s]: %s.',
            $taxonomy,
            implode(', ', $missing)
        ));
        $exception->taxonomy = $taxonomy;
        $exception->missing = $missing;

        return $exception;
    }

    /**
     * The taxonomy the missing terms were looked up in, such as "post_tag".
     */
    public function taxonomy(): string
    {
        return $this->taxonomy;
    }

    /**
     * The items that were not found, in the order given.
     *
     * @return list<int|string>
     */
    public function missing(): array
    {
        return $this->missing;
    }
}
