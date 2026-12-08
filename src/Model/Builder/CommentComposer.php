<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Builder;

use DateTimeInterface;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;
use RuntimeException;
use Stallyons\PressBridge\Casts\WordPressDate;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Support\SiteOptions;
use Throwable;

/**
 * Writes a new comment the way WordPress writes one: every column filled,
 * both dates, then meta, then the post's comment_count, all in one
 * transaction on the post's connection and table prefix. Created by
 * Comment::compose().
 *
 * Content is stored exactly as given: it is not sanitized.
 *
 * @template TComment of Comment
 */
final class CommentComposer
{
    /**
     * The first db_version at which a plain comment is stored with type
     * "comment"; below it the type is "". Taken from fixture evidence: the
     * fixtures show "" up to db_version 43764 (WordPress 5.0) and "comment"
     * from 49752 (5.6); 48121 lies in that bracket. A missing or non-numeric
     * db_version is read as a current site.
     */
    public const COMMENT_TYPE_FROM_DB_VERSION = 48121;

    /** The values status() accepts: approved, pending, spam, trash. */
    private const STATUSES = ['1', '0', 'spam', 'trash'];

    /** Text columns that are '' unless given. */
    private const EMPTY_TEXT_COLUMNS = [
        'comment_author', 'comment_author_email', 'comment_author_url',
        'comment_author_IP', 'comment_agent',
    ];

    /** Integer columns that are 0 unless given. */
    private const ZERO_COLUMNS = ['comment_karma', 'comment_parent', 'user_id'];

    /** Comment columns filled from the user by by(), when they are empty. */
    private const USER_FIELDS = [
        'comment_author' => 'display_name',
        'comment_author_email' => 'user_email',
        'comment_author_url' => 'user_url',
    ];

    private Post|int|null $post = null;

    private User|int|null $user = null;

    private Comment|int|null $parent = null;

    private ?string $status = null;

    private DateTimeInterface|string|null $date = null;

    /** @var array<string, mixed> */
    private array $with = [];

    /** @var array<string, mixed> column => value, from the named setters */
    private array $columns = [];

    /** @var array<string, mixed> */
    private array $meta = [];

    /**
     * @param  TComment  $comment
     *
     * @internal use Comment::compose()
     */
    public function __construct(private Comment $comment) {}

    /**
     * The post the comment is on: a saved post or a post ID. Required.
     *
     * @return $this
     *
     * @throws InvalidArgumentException for an unsaved post or an ID below 1
     */
    public function on(Post|int $post): static
    {
        if ($post instanceof Post ? (! $post->exists || ! is_numeric($post->getKey())) : $post < 1) {
            throw new InvalidArgumentException('A comment must be on a saved post or a post ID above 0.');
        }

        $this->post = $post;

        return $this;
    }

    /**
     * The author's name, email and URL, as a visitor's comment form sends them.
     *
     * @return $this
     */
    public function author(string $name, string $email = '', string $url = ''): static
    {
        $this->columns['comment_author'] = $name;
        $this->columns['comment_author_email'] = $email;
        $this->columns['comment_author_url'] = $url;

        return $this;
    }

    /**
     * The registered user who writes the comment (user_id). An empty author
     * name, email or URL is filled from the user's display_name, user_email
     * and user_url, as a logged-in commenter's form sends them. 0 means a
     * visitor.
     *
     * @return $this
     *
     * @throws InvalidArgumentException for an unsaved user or a negative ID
     */
    public function by(User|int $user): static
    {
        if ($user instanceof User ? (! $user->exists || ! is_numeric($user->getKey())) : $user < 0) {
            throw new InvalidArgumentException('A comment author must be a saved user or a user ID of 0 or more.');
        }

        $this->user = $user;

        return $this;
    }

    /**
     * The comment text, stored as given. Sanitize or escape untrusted input
     * first.
     *
     * @return $this
     */
    public function content(string $html): static
    {
        $this->columns['comment_content'] = $html;

        return $this;
    }

    /**
     * The comment this one replies to: a saved comment on the same post, or
     * its ID (0: none).
     *
     * @return $this
     *
     * @throws InvalidArgumentException for an unsaved comment or a negative ID
     */
    public function replyTo(Comment|int $parent): static
    {
        if ($parent instanceof Comment ? (! $parent->exists || ! is_numeric($parent->getKey())) : $parent < 0) {
            throw new InvalidArgumentException('A parent comment must be saved, or an ID of 0 or more.');
        }

        $this->parent = $parent;

        return $this;
    }

    /** @return $this */
    public function approved(): static
    {
        return $this->status('1');
    }

    /** @return $this */
    public function pending(): static
    {
        return $this->status('0');
    }

    /** @return $this */
    public function spam(): static
    {
        return $this->status('spam');
    }

    /**
     * The comment_approved value: "1" (approved), "0" (pending, the
     * default), "spam" or "trash".
     *
     * @return $this
     *
     * @throws InvalidArgumentException for any other value
     */
    public function status(string $status): static
    {
        if (! in_array($status, self::STATUSES, true)) {
            throw new InvalidArgumentException(sprintf(
                'A comment status must be "1", "0", "spam" or "trash", not [%s].',
                $status
            ));
        }

        $this->status = $status;

        return $this;
    }

    /**
     * The comment date (comment_date), in the app timezone; the default is
     * now. comment_date_gmt is set to match.
     *
     * @return $this
     */
    public function at(DateTimeInterface|string $date): static
    {
        $this->date = $date;

        return $this;
    }

    /** @return $this */
    public function ip(string $ip): static
    {
        $this->columns['comment_author_IP'] = $ip;

        return $this;
    }

    /** @return $this */
    public function agent(string $agent): static
    {
        $this->columns['comment_agent'] = $agent;

        return $this;
    }

    /**
     * The comment type. The default follows the site's db_version (see
     * COMMENT_TYPE_FROM_DB_VERSION).
     *
     * @return $this
     */
    public function type(string $type): static
    {
        $this->columns['comment_type'] = $type;

        return $this;
    }

    /**
     * Meta values to add (key => value), serialized as WordPress does.
     *
     * @param  array<string, mixed>  $meta
     * @return $this
     */
    public function meta(array $meta): static
    {
        $this->meta = array_merge($this->meta, $meta);

        return $this;
    }

    /**
     * Any other columns. They are set before the named setters, which win on
     * the same column. A column given here is stored as given: no default
     * replaces it.
     *
     * @param  array<string, mixed>  $columns
     * @return $this
     */
    public function with(array $columns): static
    {
        $this->with = array_merge($this->with, $columns);

        return $this;
    }

    /**
     * Inserts the comment and its meta and recounts the post's
     * comment_count, in one transaction. On any failure nothing is written
     * and the model is left as it was, so save() can be called again.
     *
     * @return TComment
     *
     * @throws InvalidArgumentException when the post, parent comment or user
     *                                  does not exist, the parent is on
     *                                  another post, or the content is empty
     * @throws RuntimeException when a model event cancels a write
     * @throws LogicException when this composer's comment is saved already
     */
    public function save(): Comment
    {
        $comment = $this->comment;

        if ($comment->exists) {
            throw new LogicException('This comment is saved already: start another with Comment::compose().');
        }

        $content = $this->columns['comment_content'] ?? $this->with['comment_content'] ?? '';

        if (! is_string($content) || trim($content) === '') {
            throw new InvalidArgumentException('A comment needs content.');
        }

        $post = $this->resolvePost();

        $attributes = $comment->getAttributes();
        $original = $comment->getRawOriginal();
        $connection = $comment->getConnectionName();
        $prefix = $comment->getTablePrefix();

        try {
            $comment->setConnection($post->getConnectionName());
            $comment->setTablePrefix($post->getTablePrefix());

            $post->getConnection()->transaction(function () use ($post): void {
                $this->write($post);
            });
        } catch (Throwable $e) {
            $comment->setRawAttributes($original, true);
            $comment->setRawAttributes($attributes);
            $comment->exists = false;
            $comment->wasRecentlyCreated = false;
            $comment->setConnection($connection);
            $comment->setTablePrefix($prefix);

            throw $e;
        }

        /** @var TComment $saved */
        $saved = $comment;

        return $saved;
    }

    private function write(Post $post): void
    {
        $this->lockPost($post);

        $comment = $this->comment;
        $explicit = [];

        foreach ($this->with as $column => $value) {
            $comment->setAttribute($column, $value);
            $explicit[$column] = true;
        }

        foreach ($this->columns as $column => $value) {
            $comment->setAttribute($column, $value);
            $explicit[$column] = true;
        }

        $comment->setAttribute('comment_post_ID', (int) $post->getKey());

        if ($this->status !== null || ! isset($explicit['comment_approved'])) {
            $comment->setAttribute('comment_approved', $this->status ?? '0');
        }

        foreach (self::EMPTY_TEXT_COLUMNS as $column) {
            if (! isset($explicit[$column])) {
                $comment->setAttribute($column, '');
            }
        }

        foreach (self::ZERO_COLUMNS as $column) {
            if (! isset($explicit[$column])) {
                $comment->setAttribute($column, 0);
            }
        }

        if (! isset($explicit['comment_type'])) {
            $version = SiteOptions::dbVersion($post);
            $comment->setAttribute(
                'comment_type',
                $version === null || $version >= self::COMMENT_TYPE_FROM_DB_VERSION ? 'comment' : ''
            );
        }

        $this->applyDates($explicit);

        if ($this->user !== null) {
            $this->applyUser();
        }

        if ($this->parent !== null) {
            $comment->setAttribute('comment_parent', $this->parentId($post));
        }

        if (! $comment->save()) {
            throw new RuntimeException('The comment was not saved: a model event cancelled the save.');
        }

        if ($this->meta !== []) {
            $created = $comment->createMeta($this->meta);

            foreach ($created instanceof Meta ? [$created] : $created as $row) {
                if (! $row->exists) {
                    throw new RuntimeException('The comment meta was not saved: a model event cancelled the save.');
                }
            }
        }

        $post->recountComments();
    }

    /**
     * Locks the post row before anything else is written. Composes on one
     * post then queue: without it, two of them each insert a comment and
     * then wait on the other's row in the recount's COUNT(*), a deadlock on
     * InnoDB. The locking read also checks that the post still exists.
     *
     * @throws InvalidArgumentException when the post row is gone
     */
    private function lockPost(Post $post): void
    {
        $found = $post->newQueryWithoutScopes()->getQuery()->newQuery()
            ->from($post->getTable())
            ->where($post->getKeyName(), (int) $post->getKey())
            ->lockForUpdate()
            ->value($post->getKeyName());

        if ($found === null) {
            throw new InvalidArgumentException(sprintf('The post [%d] does not exist.', (int) $post->getKey()));
        }
    }

    /**
     * Sets comment_date (given, else now) and comment_date_gmt to match,
     * unless with() set them.
     *
     * @param  array<string, true>  $explicit
     */
    private function applyDates(array $explicit): void
    {
        $comment = $this->comment;

        if ($this->date !== null) {
            $local = WordPressDate::toStorage($this->date);
        } elseif (isset($explicit['comment_date'])) {
            $local = (string) $comment->getAttributes()['comment_date'];
        } else {
            $local = WordPressDate::toStorage(Carbon::now());
        }

        $comment->setAttribute('comment_date', $local);

        if ($this->date !== null || ! isset($explicit['comment_date_gmt'])) {
            $comment->setAttribute('comment_date_gmt', WordPressDate::toGmt($local));
        }
    }

    /**
     * Sets user_id and fills the empty author fields from the user.
     *
     * @throws InvalidArgumentException when the user ID does not exist
     */
    private function applyUser(): void
    {
        $comment = $this->comment;
        $user = $this->user;

        if (is_int($user)) {
            if ($user === 0) {
                $comment->setAttribute('user_id', 0);

                return;
            }

            $found = $comment->user()->getRelated()->newQuery()->find($user);

            if (! $found instanceof User) {
                throw new InvalidArgumentException(sprintf('The user [%d] does not exist.', $user));
            }

            $user = $found;
        }

        if ($user === null) {
            return;
        }

        $comment->setAttribute('user_id', (int) $user->getKey());

        foreach (self::USER_FIELDS as $column => $field) {
            if ((string) $comment->getAttribute($column) === '') {
                $comment->setAttribute($column, (string) $user->getAttribute($field));
            }
        }
    }

    /**
     * The parent comment's ID, checked to be a comment on the same post.
     *
     * @throws InvalidArgumentException when it does not exist or is on another post
     */
    private function parentId(Post $post): int
    {
        $parent = $this->parent;

        if ($parent === 0 || $parent === null) {
            return 0;
        }

        if (is_int($parent)) {
            $found = $this->comment->newQueryWithoutScopes()->find($parent);

            if (! $found instanceof Comment) {
                throw new InvalidArgumentException(sprintf('The parent comment [%d] does not exist.', $parent));
            }

            $parent = $found;
        }

        if ((int) $parent->getAttribute('comment_post_ID') !== (int) $post->getKey()) {
            throw new InvalidArgumentException(sprintf(
                'The parent comment [%d] is on another post.',
                (int) $parent->getKey()
            ));
        }

        return (int) $parent->getKey();
    }

    /**
     * The post given to on(), loaded when it was an ID.
     *
     * @throws InvalidArgumentException when on() was not called or the post does not exist
     */
    private function resolvePost(): Post
    {
        if ($this->post === null) {
            throw new InvalidArgumentException('A comment needs a post: call on() first.');
        }

        if ($this->post instanceof Post) {
            return $this->post;
        }

        $post = $this->comment->post()->getRelated()->newQueryWithoutScopes()->find($this->post);

        if (! $post instanceof Post) {
            throw new InvalidArgumentException(sprintf('The post [%d] does not exist.', $this->post));
        }

        return $post;
    }
}
