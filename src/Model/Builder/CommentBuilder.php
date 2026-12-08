<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Builder;

use Illuminate\Database\Eloquent\Builder;

/**
 * Query scopes for comments. WordPress stores comment_approved as a string
 * ('1', '0', 'spam', 'trash', 'post-trashed'), so the scopes bind strings.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @template TModel of \Stallyons\PressBridge\Model\Comment
 *
 * @extends Builder<TModel>
 */
class CommentBuilder extends Builder
{
    /**
     * Approved comments (comment_approved = '1').
     *
     * @return $this
     */
    public function approved(): static
    {
        return $this->status('1');
    }

    /**
     * Comments waiting for moderation (comment_approved = '0').
     *
     * @return $this
     */
    public function pending(): static
    {
        return $this->status('0');
    }

    /**
     * Comments marked as spam (comment_approved = 'spam').
     *
     * @return $this
     */
    public function spam(): static
    {
        return $this->status('spam');
    }

    /**
     * Comments moved to the trash (comment_approved = 'trash'). Comments of a
     * trashed post ('post-trashed') are not included.
     *
     * @return $this
     */
    public function inTrash(): static
    {
        return $this->status('trash');
    }

    /**
     * Comments of the given comment_type, or of any type in a list
     * ('comment', 'pingback', 'trackback', or a custom type).
     *
     * @param  string|list<string>  $type
     * @return $this
     */
    public function ofType(string|array $type): static
    {
        $column = $this->getModel()->qualifyColumn('comment_type');

        return is_array($type)
            ? $this->whereIn($column, $type)
            : $this->where($column, $type);
    }

    /**
     * Comments that are not replies (comment_parent = 0).
     *
     * @return $this
     */
    public function topLevel(): static
    {
        return $this->where($this->getModel()->qualifyColumn('comment_parent'), 0);
    }

    /**
     * @return $this
     */
    private function status(string $status): static
    {
        return $this->where($this->getModel()->qualifyColumn('comment_approved'), $status);
    }
}
