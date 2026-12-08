<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model\Builder;

use Closure;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use RuntimeException;
use Stallyons\PressBridge\Casts\WordPressDate;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Support\LinkedTerms;
use Stallyons\PressBridge\Support\PostSlug;
use Stallyons\PressBridge\Support\SiteOptions;
use Stallyons\PressBridge\Support\TermCounter;
use Throwable;

/**
 * Writes a complete post the way WordPress would: every column filled, a
 * unique slug, the GUID, the status that matches the publish date, then
 * meta, the featured image and terms, all in one transaction. Created by
 * Post::compose().
 *
 * @template TPost of Post
 */
final class PostComposer
{
    /** Statuses whose publish date is not fixed yet. */
    private const DRAFT_STATUSES = ['draft', 'pending', 'auto-draft'];

    /** Text columns WordPress declares NOT NULL without a default: '' on insert. */
    private const EMPTY_TEXT_COLUMNS = [
        'post_title', 'post_content', 'post_excerpt', 'to_ping', 'pinged',
        'post_content_filtered', 'post_password', 'post_mime_type',
    ];

    /** Integer columns that are 0 on insert. */
    private const ZERO_COLUMNS = ['post_author', 'post_parent', 'menu_order', 'comment_count'];

    /** @var array<string, mixed> */
    private array $with = [];

    /** @var array<string, mixed> column => value, from the named setters */
    private array $columns = [];

    private ?string $status = null;

    private DateTimeInterface|string|null $publishAt = null;

    /** @var array<string, array{0: mixed, 1: bool}> taxonomy => [terms, create] */
    private array $terms = [];

    /** @var array<string, mixed> */
    private array $meta = [];

    private bool $setsImage = false;

    private ?int $image = null;

    /**
     * @param  TPost  $post
     *
     * @internal use Post::compose()
     */
    public function __construct(private Post $post, private ?string $fixedType = null) {}

    /**
     * The model this composer saves.
     *
     * @return TPost
     */
    public function model(): Post
    {
        /** @var TPost $post */
        $post = $this->post;

        return $post;
    }

    /** @return $this */
    public function title(string $title): static
    {
        return $this->column('post_title', $title);
    }

    /** @return $this */
    public function content(string $content): static
    {
        return $this->column('post_content', $content);
    }

    /** @return $this */
    public function excerpt(string $excerpt): static
    {
        return $this->column('post_excerpt', $excerpt);
    }

    /**
     * The slug, stored exactly as given: it is not made unique.
     *
     * @return $this
     */
    public function slug(string $slug): static
    {
        return $this->column('post_name', $slug);
    }

    /**
     * The author: a saved user model (its key is stored) or a user ID.
     *
     * @return $this
     *
     * @throws InvalidArgumentException for an unsaved model or a negative ID
     */
    public function author(Model|int $author): static
    {
        return $this->column('post_author', self::id($author, 'An author'));
    }

    /**
     * The status. With a publish date in the future, "publish" is saved as
     * "future"; "future" with a date that is not in the future is saved as
     * "publish".
     *
     * @return $this
     */
    public function status(string $status): static
    {
        $this->status = $status;

        return $this;
    }

    /**
     * The publish date (post_date), in the app timezone.
     *
     * @return $this
     */
    public function publishAt(DateTimeInterface|string $date): static
    {
        $this->publishAt = $date;

        return $this;
    }

    /**
     * The parent post: a saved post or an ID (0: none).
     *
     * @return $this
     *
     * @throws InvalidArgumentException for an unsaved post or a negative ID
     */
    public function parent(Post|int $parent): static
    {
        return $this->column('post_parent', self::id($parent, 'A parent'));
    }

    /** @return $this */
    public function menuOrder(int $order): static
    {
        return $this->column('menu_order', $order);
    }

    /** @return $this */
    public function password(string $password): static
    {
        return $this->column('post_password', $password);
    }

    /**
     * "open" or "closed".
     *
     * @return $this
     */
    public function commentStatus(string $status): static
    {
        return $this->column('comment_status', self::openOrClosed($status));
    }

    /**
     * "open" or "closed".
     *
     * @return $this
     */
    public function pingStatus(string $status): static
    {
        return $this->column('ping_status', self::openOrClosed($status));
    }

    /**
     * Any other columns or aliases. They are set before the named setters,
     * which win on the same column. A column given here is stored as given:
     * no default or status rule replaces it.
     *
     * @param  array<string, mixed>  $attributes
     * @return $this
     */
    public function with(array $attributes): static
    {
        $this->with = array_merge($this->with, $attributes);

        return $this;
    }

    /**
     * Makes these the post's only terms in the taxonomy (see
     * Post::syncTerms()). A second call for the same taxonomy replaces the
     * first.
     *
     * @return $this
     */
    public function terms(string $taxonomy, mixed $terms, bool $create = false): static
    {
        $this->terms[$taxonomy === 'tag' ? 'post_tag' : $taxonomy] = [$terms, $create];

        return $this;
    }

    /**
     * The featured image; null removes it.
     *
     * @return $this
     *
     * @throws InvalidArgumentException for an unsaved attachment or an ID below 1
     */
    public function featuredImage(Attachment|int|null $attachment): static
    {
        $id = $attachment instanceof Attachment
            ? ($attachment->exists && is_numeric($attachment->getKey()) ? (int) $attachment->getKey() : 0)
            : $attachment;

        if ($id !== null && $id < 1) {
            throw new InvalidArgumentException('A featured image must be a saved attachment or an ID above 0.');
        }

        $this->setsImage = true;
        $this->image = $id;

        return $this;
    }

    /**
     * Meta values to save (key => value), as Post::saveMeta() does.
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
     * Writes the post, its meta, featured image and terms in one
     * transaction. On any failure nothing is written and the model is left
     * as it was, so save() can be called again.
     *
     * @return TPost
     */
    public function save(): Post
    {
        $post = $this->post;
        $this->checkType();

        $attributes = $post->getAttributes();
        $original = $post->getRawOriginal();
        $exists = $post->exists;
        $recentlyCreated = $post->wasRecentlyCreated;

        try {
            $post->getConnection()->transaction(function (): void {
                $this->write();
            });
        } catch (Throwable $e) {
            $post->setRawAttributes($original, true);
            $post->setRawAttributes($attributes);
            $post->exists = $exists;
            $post->wasRecentlyCreated = $recentlyCreated;

            throw $e;
        }

        return $this->model();
    }

    private function write(): void
    {
        $post = $this->post;
        $inserting = ! $post->exists;
        $storedStatus = (string) $post->getOriginal('post_status');
        $storedName = (string) $post->getRawOriginal('post_name');
        $storedGmt = (string) $post->getRawOriginal('post_date_gmt');

        $explicit = $this->applyGiven();

        if ($inserting && ! isset($explicit['post_type']) && (string) $post->getAttribute('post_type') === '') {
            $post->setAttribute('post_type', $this->fixedType ?? 'post');
        }

        if (! isset($explicit['post_status'])) {
            $this->resolveStatus($inserting, $storedStatus, $storedGmt, $explicit);
        }

        $status = (string) $post->getAttribute('post_status');
        $nameById = false;

        if ($inserting) {
            $this->applyDefaults($explicit);
            $nameById = ! isset($explicit['post_name']) && $this->resolveName($status);
        } elseif (! isset($explicit['post_name'])
            && $storedName === ''
            && in_array($storedStatus, self::DRAFT_STATUSES, true)
            && ! in_array($status, self::DRAFT_STATUSES, true)) {
            $nameById = $this->resolveName($status);
        }

        // An edit that changes what the post's terms count for locks those
        // terms, and the existing terms that terms() targets, in one sorted
        // pass before the row; it recounts them after the term links are
        // written. The locks then follow one order: term_taxonomy rows, then
        // the post row.
        $recountIds = null;
        $locked = [];

        if (! $inserting && $post->isDirty(Post::RECOUNT_COLUMNS)) {
            $recountIds = LinkedTerms::ids($post);
            $locked = $recountIds;

            foreach ($this->terms as $taxonomy => [$terms]) {
                $locked = array_merge($locked, LinkedTerms::targetIds($post, $taxonomy, $terms));
            }

            LinkedTerms::lock($post, $locked);
        }

        $saved = $recountIds === null ? $post->save() : self::saveWithoutRecount($post);

        if (! $saved) {
            throw new RuntimeException('The post was not saved: a model event cancelled the save.');
        }

        $recount = $recountIds !== null && $post->wasChanged(Post::RECOUNT_COLUMNS);

        if ($recount) {
            // The first read was a plain one: a link another transaction
            // committed since then is only seen by a locking read.
            $late = array_values(array_diff(LinkedTerms::ids($post, true), $locked));
            LinkedTerms::lock($post, $late);
            $recountIds = array_values(array_unique(array_merge((array) $recountIds, $late)));
            sort($recountIds);
        }

        $after = [];

        if ($inserting && ! isset($explicit['guid'])) {
            $after['guid'] = PostSlug::guid($post, $this->home());
        }

        if ($nameById) {
            $after['post_name'] = PostSlug::unique($post, (string) $post->getKey());
        }

        if ($after !== []) {
            // A plain update: the row was just written in this transaction,
            // so no model events fire twice and post_modified stays put.
            $post->newQueryWithoutScopes()->getQuery()
                ->where($post->getKeyName(), $post->getKey())
                ->update($after);

            foreach ($after as $column => $value) {
                $post->setAttribute($column, $value);
            }

            $post->syncOriginalAttributes(array_keys($after));
        }

        if ($this->meta !== [] && ! $post->saveMeta($this->meta)) {
            throw new RuntimeException('The post meta was not saved: a model event cancelled it.');
        }

        if ($this->setsImage) {
            $this->image === null ? $post->removeThumbnail() : $post->setThumbnail($this->image);
        }

        foreach ($this->terms as $taxonomy => [$terms, $create]) {
            $post->syncTerms($taxonomy, $terms, $create);
        }

        if ($recount) {
            TermCounter::recount($post, $recountIds);
        }
    }

    /**
     * Saves the post with Post's own recount on update turned off.
     */
    private static function saveWithoutRecount(Post $post): bool
    {
        $toggle = Closure::bind(static function (Post $post, bool $on): void {
            $post->recountsOnUpdate = $on;
        }, null, Post::class);

        $toggle($post, false);

        try {
            return $post->save();
        } finally {
            $toggle($post, true);
        }
    }

    /**
     * Sets the with() values, then the named setters and the publish date.
     * Returns the columns they set.
     *
     * @return array<string, true>
     */
    private function applyGiven(): array
    {
        $post = $this->post;
        $explicit = [];

        foreach ($this->with as $key => $value) {
            $before = $post->getAttributes();
            $post->setAttribute($key, $value);

            foreach ($post->getAttributes() as $column => $stored) {
                if (! array_key_exists($column, $before) || $before[$column] !== $stored) {
                    $explicit[$column] = true;
                }
            }

            $aliases = $post::getAliases();
            $explicit[$aliases[$key] ?? $key] = true;
        }

        foreach ($this->columns as $column => $value) {
            $post->setAttribute($column, $value);
            $explicit[$column] = true;
        }

        if ($this->publishAt !== null) {
            $post->setAttribute('post_date', $this->publishAt);
            $explicit['post_date'] = true;
        }

        if ($this->status !== null) {
            // status() wins over a with() status: the rules resolve it.
            unset($explicit['post_status']);
        }

        return $explicit;
    }

    /**
     * WordPress's publishing rules, applied to the status and date given in
     * this call; a post edited without either keeps its status.
     *
     * @param  array<string, true>  $explicit
     */
    private function resolveStatus(bool $inserting, string $storedStatus, string $storedGmt, array $explicit): void
    {
        $post = $this->post;

        if ($inserting) {
            $status = $this->status;
        } elseif ($this->status !== null || $this->publishAt !== null) {
            $status = $this->status ?? $storedStatus;

            if (! isset($explicit['post_date'])
                && in_array($storedStatus, self::DRAFT_STATUSES, true)
                && ! in_array($status, self::DRAFT_STATUSES, true)
                && ! ($status === 'future' && $this->dateInFuture())
                && ($storedGmt === '' || $storedGmt === WordPressDate::ZERO_DATE)) {
                // A draft never had a fixed date: publishing it takes the current time.
                $post->setAttribute('post_date', Carbon::now());
            }
        } else {
            return;
        }

        $inFuture = $this->dateInFuture();

        if ($inFuture && ($status === null || $status === 'publish')) {
            $status = 'future';
        } elseif ($status === 'future' && ! $inFuture) {
            $status = 'publish';
        }

        $post->setAttribute('post_status', $status ?? 'draft');
    }

    /**
     * Whether post_date (now, when unset) is later than the current time,
     * compared in GMT.
     */
    private function dateInFuture(): bool
    {
        $date = $this->post->getAttributes()['post_date'] ?? null;

        if ($date === null || $date === '' || $date === WordPressDate::ZERO_DATE) {
            return false;
        }

        return WordPressDate::toGmt($date) > Carbon::now()->setTimezone('UTC')->format(WordPressDate::FORMAT);
    }

    /**
     * @param  array<string, true>  $explicit
     */
    private function applyDefaults(array $explicit): void
    {
        $post = $this->post;

        foreach (self::EMPTY_TEXT_COLUMNS as $column) {
            if (! isset($explicit[$column])) {
                $post->setAttribute($column, '');
            }
        }

        foreach (self::ZERO_COLUMNS as $column) {
            if (! isset($explicit[$column])) {
                $post->setAttribute($column, 0);
            }
        }

        if (! isset($explicit['post_date'])
            && in_array($post->getAttributes()['post_date'] ?? null, [null, '', WordPressDate::ZERO_DATE], true)) {
            $post->setAttribute('post_date', Carbon::now());
        }

        $isPost = (string) $post->getAttribute('post_type') === 'post';

        foreach (['comment_status' => 'default_comment_status', 'ping_status' => 'default_ping_status'] as $column => $option) {
            if (! isset($explicit[$column])) {
                $post->setAttribute($column, $isPost ? (SiteOptions::get($post, $option) ?? 'open') : 'closed');
            }
        }
    }

    /**
     * Sets post_name from the title. Returns true when the post is to be
     * named by its ID after the insert (no title, not a draft).
     */
    private function resolveName(string $status): bool
    {
        $post = $this->post;
        $slug = PostSlug::fromTitle((string) $post->getAttribute('post_title'));

        if ($slug !== '') {
            $post->setAttribute('post_name', PostSlug::unique($post, $slug));

            return false;
        }

        $post->setAttribute('post_name', '');

        return ! in_array($status, self::DRAFT_STATUSES, true);
    }

    private function home(): string
    {
        return SiteOptions::get($this->post, 'home') ?? SiteOptions::get($this->post, 'siteurl') ?? '';
    }

    private function checkType(): void
    {
        if ($this->fixedType === null) {
            return;
        }

        $type = $this->post->exists ? (string) $this->post->getAttribute('post_type') : $this->fixedType;

        foreach ($this->with as $key => $value) {
            if (($key === 'post_type' || ($this->post::getAliases()[$key] ?? null) === 'post_type') && $value !== $type) {
                throw new InvalidArgumentException(sprintf(
                    '%s writes posts of type [%s], not [%s].',
                    $this->post::class,
                    $this->fixedType,
                    is_scalar($value) ? (string) $value : get_debug_type($value)
                ));
            }
        }
    }

    /**
     * @return $this
     */
    private function column(string $column, mixed $value): static
    {
        $this->columns[$column] = $value;

        return $this;
    }

    private static function id(Model|int $value, string $what): int
    {
        if ($value instanceof Model) {
            if (! $value->exists || ! is_numeric($value->getKey())) {
                throw new InvalidArgumentException($what.' model must be saved.');
            }

            return (int) $value->getKey();
        }

        if ($value < 0) {
            throw new InvalidArgumentException($what.' ID cannot be negative.');
        }

        return $value;
    }

    private static function openOrClosed(string $status): string
    {
        if ($status !== 'open' && $status !== 'closed') {
            throw new InvalidArgumentException(sprintf('A discussion status must be "open" or "closed", not [%s].', $status));
        }

        return $status;
    }
}
