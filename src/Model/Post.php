<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;
use OutOfBoundsException;
use RuntimeException;
use Stallyons\PressBridge\Casts\WordPressDate;
use Stallyons\PressBridge\Concerns\AdvancedCustomFields;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Concerns\OrderScopes;
use Stallyons\PressBridge\Concerns\Shortcodes;
use Stallyons\PressBridge\Content\Excerpt;
use Stallyons\PressBridge\Content\Pipeline;
use Stallyons\PressBridge\Exceptions\TermNotFound;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Builder\PostBuilder;
use Stallyons\PressBridge\Model\Builder\PostComposer;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Meta\ThumbnailMeta;
use Stallyons\PressBridge\Support\LinkedTerms;
use Stallyons\PressBridge\Support\SiteOptions;
use Stallyons\PressBridge\Support\TermCounter;
use Stallyons\PressBridge\Support\TermWriter;

/**
 * A row of the WordPress posts table (posts, pages, attachments, custom post types...).
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $ID
 * @property string $post_title
 * @property string $post_content
 * @property string $post_excerpt
 * @property string $post_name
 * @property string $post_status
 * @property string $post_type
 * @property string $post_mime_type
 * @property string $guid
 * @property int $post_author
 * @property int $post_parent
 * @property Carbon|null $post_date
 * @property Carbon|null $post_date_gmt
 * @property Carbon|null $post_modified
 * @property Carbon|null $post_modified_gmt
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property string $title
 * @property string|null $content Shortcodes processed; writes go to post_content
 * @property string $excerpt
 * @property string $slug
 * @property string $status
 * @property string $type
 * @property string $mime_type
 * @property string $url
 * @property int $author_id
 * @property int $parent_id
 * @property-read MetaCollection<int, PostMeta> $meta
 * @property-read MetaCollection<int, PostMeta> $fields
 * @property-read ThumbnailMeta|null $thumbnail
 * @property-read string|null $image
 * @property-read Collection<int, Comment> $comments
 * @property-read Collection<int, Taxonomy> $taxonomies
 * @property-read array<string, array<int|string, string>> $terms
 * @property-read list<string> $keywords
 * @property-read string $keywords_str
 * @property-read string $main_category
 *
 * @method static PostBuilder<static> query()
 * @method static PostBuilder<static> newest()
 * @method static PostBuilder<static> oldest()
 * @method static PostBuilder<static> published()
 * @method static PostBuilder<static> publishedIncludingOverdue()
 * @method static PostBuilder<static> status(string $status)
 * @method static PostBuilder<static> type(string $type)
 * @method static PostBuilder<static> typeIn(array<int, string> $types)
 * @method static PostBuilder<static> slug(string $slug)
 * @method static PostBuilder<static> taxonomy(string $taxonomy, string|array<int, string> $terms)
 * @method static PostBuilder<static> inCategories(int|string|array<int, int|string> $categories, bool $includeChildren = false)
 * @method static PostBuilder<static> notInCategories(int|string|array<int, int|string> $categories, bool $includeChildren = false)
 * @method static PostBuilder<static> byAuthors(int|array<int, int> $ids)
 * @method static PostBuilder<static> notByAuthors(int|array<int, int> $ids)
 * @method static PostBuilder<static> search(string|array<int, string>|bool|null $terms = null)
 * @method static PostBuilder<static> withThumbnail()
 */
class Post extends Model
{
    use AdvancedCustomFields;
    use Aliases;
    use MetaFields;
    use OrderScopes;
    use Shortcodes;

    public const CREATED_AT = 'post_date';

    public const UPDATED_AT = 'post_modified';

    /** What WordPress stores in a date column that has no date. */
    public const ZERO_DATE = WordPressDate::ZERO_DATE;

    /** Statuses whose GMT publish date stays unset until the post is published. */
    private const FLOATING_DATE_STATUSES = ['draft', 'pending', 'auto-draft'];

    /** Casts every Post has, even when a subclass declares its own $casts. */
    private const DATE_CASTS = [
        'post_date' => WordPressDate::class,
        'post_date_gmt' => WordPressDate::class,
        'post_modified' => WordPressDate::class,
        'post_modified_gmt' => WordPressDate::class,
    ];

    /** The columns of the WordPress posts table (the same from WordPress 4.4 to 7.1). */
    private const COLUMNS = [
        'ID', 'post_author', 'post_date', 'post_date_gmt', 'post_content', 'post_title',
        'post_excerpt', 'post_status', 'comment_status', 'ping_status', 'post_password',
        'post_name', 'to_ping', 'pinged', 'post_modified', 'post_modified_gmt',
        'post_content_filtered', 'post_parent', 'guid', 'menu_order', 'post_type',
        'post_mime_type', 'comment_count',
    ];

    /**
     * Columns whose change alters the counts of the post's terms.
     *
     * @internal
     */
    public const RECOUNT_COLUMNS = ['post_status', 'post_type', 'post_parent'];

    /**
     * The first db_version from which comments of type "note" are left out
     * of comment_count. Taken from fixture evidence: the fixtures show
     * approved notes counted at db_version 60421 (WordPress 6.8) and left
     * out at 60717 (6.9), the first value at which they show the change.
     * A missing or non-numeric db_version is read as a current site.
     */
    public const NOTES_UNCOUNTED_FROM_DB_VERSION = 60717;

    /** The meta key of the featured image. */
    private const THUMBNAIL_KEY = '_thumbnail_id';

    /** Laravel's strict-mode check for a missing attribute (illuminate 9.35 and later). */
    private const MISSING_ATTRIBUTE_CHECK = 'throwMissingAttributeExceptionIfApplicable';

    protected $table = 'posts';

    protected $primaryKey = 'ID';

    /** @var list<string> */
    protected $fillable = [
        'post_content',
        'post_title',
        'post_excerpt',
        'post_type',
        'to_ping',
        'pinged',
        'post_content_filtered',
    ];

    /** @var list<string> */
    protected $appends = [
        'title',
        'slug',
        'content',
        'type',
        'mime_type',
        'url',
        'author_id',
        'parent_id',
        'created_at',
        'updated_at',
        'excerpt',
        'status',
    ];

    /** @var class-string<PostMeta> */
    protected string $metaClass = PostMeta::class;

    protected string $metaForeignKey = 'post_id';

    /**
     * The post type every instance of this class has (null: any type).
     * Untyped, so subclasses can declare it as Corcel subclasses do.
     *
     * @var string|null
     */
    protected $postType = null;

    /** @var array<string, class-string<Post>> */
    protected static array $postTypes = [];

    /**
     * The post type every instance of this class has, or null for a class
     * that reads any type (Post itself).
     *
     * @internal
     */
    public function fixedPostType(): ?string
    {
        return $this->postType === null ? null : (string) $this->postType;
    }

    /**
     * Off only while PostComposer saves an edit: it locks the linked terms
     * before the row update and recounts them itself.
     */
    private bool $recountsOnUpdate = true;

    /** @var array<string, string> */
    protected static $aliases = [
        'title' => 'post_title',
        'content' => 'post_content',
        'excerpt' => 'post_excerpt',
        'slug' => 'post_name',
        'type' => 'post_type',
        'mime_type' => 'post_mime_type',
        'url' => 'guid',
        'author_id' => 'post_author',
        'parent_id' => 'post_parent',
        'created_at' => 'post_date',
        'updated_at' => 'post_modified',
        'status' => 'post_status',
    ];

    /**
     * Unknown attributes fall back to meta ($post->subtitle), when the key
     * is not a column, alias, method, relation or property of the post. A
     * meta alias, or an alias whose target is a meta key, reads that key;
     * meta casts apply.
     *
     * @param  string  $key
     * @return mixed
     */
    public function __get($key)
    {
        if (! $this->readsMetaFor($key)) {
            return parent::__get($key);
        }

        $key = (string) $key;

        if ($this->skipsAttributeRead($key)) {
            $meta = $this->getMeta($key);

            // Strict mode (preventAccessingMissingAttributes, illuminate 9.35+)
            // treats a missing value as it does for any other meta key.
            if ($meta === null && self::eloquentHas(self::MISSING_ATTRIBUTE_CHECK)) {
                return $this->{self::MISSING_ATTRIBUTE_CHECK}($key);
            }

            return $meta;
        }

        $missing = null;

        try {
            $value = parent::__get($key);
        } catch (OutOfBoundsException $e) {
            // Strict mode (preventAccessingMissingAttributes) still reads meta.
            $value = null;
            $missing = $e;
        }

        if ($value !== null) {
            return $value;
        }

        $meta = $this->getMeta($key);

        if ($meta === null && $missing !== null) {
            throw $missing;
        }

        return $meta;
    }

    /**
     * Whether the installed Eloquent has the method (some arrived in later 9.x releases).
     */
    private static function eloquentHas(string $method): bool
    {
        return method_exists(Eloquent::class, $method);
    }

    /**
     * isset() and empty() agree with __get(), meta fallback included.
     *
     * @param  string  $key
     * @return bool
     */
    public function __isset($key)
    {
        if (! $this->readsMetaFor($key)) {
            return parent::__isset($key);
        }

        $key = (string) $key;

        if ($this->skipsAttributeRead($key)) {
            return $this->getMeta($key) !== null;
        }

        return parent::__isset($key) || $this->getMeta($key) !== null;
    }

    /**
     * The meta fallback guards, plus: an alias reads meta only when its
     * target is a meta key. The meta aliases are checked first, so a bad
     * one throws on the first read.
     */
    private function readsMetaFor(mixed $key): bool
    {
        $this->metaAliases();

        if (! $this->usesMetaFallback($key)) {
            return false;
        }

        return ! array_key_exists((string) $key, static::getAliases())
            || $this->aliasedMetaKey((string) $key) !== null;
    }

    /**
     * Aliases and $casts keys that read meta skip Laravel's attribute read,
     * which would cast a missing attribute (and run a class cast) first.
     */
    private function skipsAttributeRead(string $key): bool
    {
        return array_key_exists($key, static::getAliases()) || array_key_exists($key, $this->getCasts());
    }

    protected function isTableColumn(string $key): bool
    {
        return in_array($key, self::COLUMNS, true);
    }

    /**
     * @return array<string, string>
     */
    protected function attributeAliases(): array
    {
        return static::getAliases();
    }

    /**
     * @param  Builder  $query
     * @return PostBuilder<static>
     */
    public function newEloquentBuilder($query)
    {
        /** @var PostBuilder<static> $builder */
        $builder = new PostBuilder($query);

        return $builder;
    }

    /**
     * Starts writing a complete post: a new one of this class's post type,
     * or the given saved post. Nothing is written until save().
     *
     * @return PostComposer<static>
     *
     * @throws InvalidArgumentException for an unsaved post or one of another class
     */
    public static function compose(?Post $post = null): PostComposer
    {
        if ($post !== null && (! $post->exists || ! $post instanceof static)) {
            throw new InvalidArgumentException(sprintf(
                '%s::compose() takes a saved %s.',
                static::class,
                static::class
            ));
        }

        $model = $post ?? static::query()->getModel();

        /** @var PostComposer<static> $composer */
        $composer = new PostComposer($model, $model->postType);

        return $composer;
    }

    /**
     * Load rows of this post type as the given class.
     *
     * @param  class-string  $class
     */
    public static function registerPostType(string $type, string $class): void
    {
        static::$postTypes[$type] = self::checkPostClass($class);
    }

    /**
     * Forgets every post type class registered with registerPostType().
     * Types listed under post_types in the config still load as their
     * classes.
     */
    public static function clearRegisteredPostTypes(): void
    {
        static::$postTypes = [];
    }

    /**
     * @return array<string, class-string<Post>>
     */
    public static function getRegisteredPostTypes(): array
    {
        return static::$postTypes;
    }

    /**
     * Create a model for a database row, as the class mapped to its post type.
     *
     * @param  array<string, mixed>|object  $attributes
     * @param  string|null  $connection
     * @return static
     */
    public function newFromBuilder($attributes = [], $connection = null)
    {
        $attributes = (array) $attributes;
        $class = $this->classForPostType($attributes['post_type'] ?? null);

        /** @var static $model */
        $model = $class === static::class ? $this->newInstance([], true) : (new $class)->newInstance([], true);

        if ($class !== static::class) {
            $model->mergeCasts($this->getCasts());
        }

        $model->setTablePrefix($this->tablePrefix);
        $model->setRawAttributes($attributes, true);
        $model->setConnection($connection ?: $this->getConnectionName());
        $model->fireModelEvent('retrieved', false);

        return $model;
    }

    /**
     * The parent post (post_parent), or null for a top-level row.
     *
     * @return BelongsTo<Post, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'post_parent');
    }

    /**
     * The user who wrote the post (post_author).
     *
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'post_author');
    }

    /**
     * Every row whose post_parent is this post, of any post type.
     *
     * @return HasMany<Post, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Post::class, 'post_parent');
    }

    /**
     * The comments on this post (comment_post_ID), of every status and type.
     * Chain a scope to narrow them: $post->comments()->approved().
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'comment_post_ID');
    }

    /**
     * Recomputes comment_count the way WordPress stores it, writes it and
     * returns it: the post's approved comments (comment_approved '1') of
     * every type, replies included, except notes on WordPress 6.9 and later
     * (see NOTES_UNCOUNTED_FROM_DB_VERSION).
     *
     * One UPDATE with a COUNT(*) subquery, so the count is never computed
     * from a stale read. Call it after deleting a comment or changing its
     * comment_approved, comment_post_ID or comment_type outside
     * Comment::compose().
     *
     * @throws LogicException for a post that is not saved
     */
    public function recountComments(): int
    {
        if (! $this->exists || ! is_numeric($this->getKey())) {
            throw new LogicException('Save the post before recounting its comments.');
        }

        $id = (int) $this->getKey();
        $version = SiteOptions::dbVersion($this);

        $count = $this->newQueryWithoutScopes()->getQuery()->newQuery()
            ->from('comments')
            ->selectRaw('count(*)')
            ->where('comment_post_ID', $id)
            ->where('comment_approved', '1');

        if ($version === null || $version >= self::NOTES_UNCOUNTED_FROM_DB_VERSION) {
            $count->where('comment_type', '!=', 'note');
        }

        $post = $this->newQueryWithoutScopes()->getQuery()->newQuery()
            ->from($this->getTable())
            ->where($this->getKeyName(), $id);

        // Built by hand rather than with update(['comment_count' => $count]):
        // a query as an update value needs illuminate 10 or later. Every name
        // is quoted by the grammar and every value is a binding.
        $connection = $post->getConnection();
        $grammar = $post->getGrammar();
        $sql = 'update '.$grammar->wrapTable($this->getTable())
            .' set '.$grammar->wrap('comment_count').' = ('.$count->toSql().')'
            .' where '.$grammar->wrap($this->getKeyName()).' = ?';

        $stored = $connection->transaction(static function () use ($connection, $sql, $count, $post): int {
            // The post row first, as Comment::compose() locks it: writers on
            // one post then queue instead of deadlocking on its comment rows.
            (clone $post)->lockForUpdate()->value('comment_count');
            $connection->update($sql, array_merge($count->getBindings(), $post->getBindings()));

            return (int) (clone $post)->value('comment_count');
        });

        $this->setAttribute('comment_count', $stored);
        $this->syncOriginalAttribute('comment_count');

        return $stored;
    }

    /**
     * Attachments of this post.
     *
     * @return HasMany<Attachment, $this>
     */
    public function attachment(): HasMany
    {
        return $this->hasMany(Attachment::class, 'post_parent');
    }

    /**
     * The featured image row (meta _thumbnail_id), or null when the post has none.
     *
     * @return HasOne<ThumbnailMeta, $this>
     */
    public function thumbnail(): HasOne
    {
        return $this->hasOne(ThumbnailMeta::class, 'post_id')->where('meta_key', self::THUMBNAIL_KEY);
    }

    /**
     * The post content with its shortcodes processed. Wins over the
     * "content" alias for reads. Read post_content for the raw text.
     */
    public function getContentAttribute(): ?string
    {
        $content = $this->getAttribute('post_content');

        return $content === null ? null : $this->stripShortcodes((string) $content);
    }

    /**
     * The post content as HTML ready to display: post_content run through
     * the content pipeline (by default blocks, shortcodes, then paragraphs
     * for classic content). Null when post_content is null. Not in $appends,
     * so serializing posts never renders them.
     *
     * @throws InvalidArgumentException when a pipeline step or renderer is misconfigured
     */
    public function getRenderedContentAttribute(): ?string
    {
        $content = $this->getAttribute('post_content');

        return $content === null ? null : Pipeline::run((string) $content, $this);
    }

    /**
     * The excerpt WordPress would show: '' for a password-protected post
     * (see hasPassword(); WordPress shows a translated placeholder
     * sentence), post_excerpt unchanged when it is set; otherwise the text
     * of post_content (its first page only, before any <!--more--> tag)
     * cut to $words words, with $more appended only when words were cut.
     * Shortcodes with a handler, and WordPress's own (gallery, caption...),
     * are removed with the text they enclose; other shortcodes stay. Only
     * the blocks WordPress keeps in excerpts (paragraphs, headings, quotes,
     * tables...) give text. Content that is not valid UTF-8 is scrubbed
     * first. Runs no content pipeline step, shortcode handler or block
     * renderer. The $post->excerpt property still reads post_excerpt.
     *
     * @throws InvalidArgumentException when $words is below 1
     * @throws LogicException for a saved post loaded without post_password
     */
    public function excerpt(int $words = 55, string $more = ' [&hellip;]'): string
    {
        if ($words < 1) {
            throw new InvalidArgumentException(sprintf('An excerpt needs at least one word; got %d.', $words));
        }

        // A protected post shows no text: '' where WordPress shows its
        // translated placeholder sentence.
        if ($this->hasPassword()) {
            return '';
        }

        $manual = (string) $this->getAttribute('post_excerpt');

        if ($manual !== '') {
            return $manual;
        }

        $content = (string) $this->getAttribute('post_content');

        // Bytes that are not valid UTF-8 would make the shortcode parser
        // fail: they become mbstring's substitute character.
        if (! mb_check_encoding($content, 'UTF-8')) {
            $content = mb_scrub($content, 'UTF-8');
        }

        return Excerpt::make(
            $content,
            $words,
            $more,
            fn (string $content): string => $this->removeShortcodes($content, Excerpt::BUILT_IN_SHORTCODES)
        );
    }

    /**
     * Whether the post is password-protected, as WordPress decides it:
     * post_password is a string other than "" and "0" (WordPress treats a
     * stored "0" as no password).
     *
     * @throws LogicException for a saved post loaded without post_password
     */
    public function hasPassword(): bool
    {
        $stored = $this->storedPassword();

        return is_string($stored) && $stored !== '' && $stored !== '0';
    }

    /**
     * Whether $plain is the post's password, compared in constant time with
     * the plain-text post_password column. Always false for a post without
     * a password. The wp-postpass_ cookie is not read or written.
     *
     * @throws LogicException for a saved post loaded without post_password
     */
    public function checkPassword(#[\SensitiveParameter] string $plain): bool
    {
        if (! $this->hasPassword()) {
            return false;
        }

        return hash_equals((string) $this->storedPassword(), $plain);
    }

    /**
     * The post_password attribute. A saved post without it (loaded by a
     * select() that left it out, or saved without setting it) throws instead
     * of passing as unprotected.
     *
     * @throws LogicException
     */
    private function storedPassword(): mixed
    {
        if ($this->exists && ! array_key_exists('post_password', $this->getAttributes())) {
            throw new LogicException(sprintf(
                'Post %s has no post_password attribute (select it, or refresh the model).',
                (string) $this->getKey()
            ));
        }

        return $this->getAttribute('post_password');
    }

    /**
     * Writing $post->content sets the raw post_content column.
     *
     * @param  mixed  $value
     */
    public function setContentAttribute($value): void
    {
        $this->setAttribute('post_content', $value);
    }

    /**
     * The full URL of the featured image, or null. Not in $appends, so
     * serializing posts never queries thumbnails.
     */
    public function getImageAttribute(): ?string
    {
        $thumbnail = $this->getRelationValue('thumbnail');

        return $thumbnail instanceof ThumbnailMeta ? $thumbnail->url() : null;
    }

    /**
     * Eager-loads the featured image and its media meta, so image URLs,
     * sizes, srcsets and alt text of the whole result need no further
     * queries.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return \Illuminate\Database\Eloquent\Builder<static>
     */
    public function scopeWithThumbnail(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return $query->with(['thumbnail.attachment' => static function (BelongsTo $relation): void {
            $relation->getModel()->scopeWithMedia($relation->getQuery());
        }]);
    }

    /**
     * Makes the attachment the featured image (meta _thumbnail_id). The ID
     * is stored as given: it is not checked against existing attachments.
     *
     * @throws InvalidArgumentException for an ID below 1 or an unsaved attachment
     * @throws RuntimeException when a model event cancels the meta write
     */
    public function setThumbnail(Attachment|int $attachment): void
    {
        $id = $attachment instanceof Attachment
            ? ($attachment->exists ? $attachment->getKey() : null)
            : $attachment;

        if (! is_numeric($id) || (int) $id < 1) {
            throw new InvalidArgumentException('A featured image must be a saved attachment or an ID above 0.');
        }

        if (! $this->saveMeta(self::THUMBNAIL_KEY, (string) (int) $id)) {
            throw new RuntimeException('The featured image was not saved: a model event cancelled it.');
        }

        $this->unsetRelation('thumbnail');
    }

    /**
     * Removes the featured image.
     */
    public function removeThumbnail(): void
    {
        $this->deleteMeta(self::THUMBNAIL_KEY);
        $this->unsetRelation('thumbnail');
    }

    /**
     * The taxonomy rows (categories, tags, custom taxonomies...) the post is
     * filed under. The pivot carries term_order.
     *
     * @return BelongsToMany<Taxonomy, $this>
     */
    public function taxonomies(): BelongsToMany
    {
        return $this->belongsToMany(Taxonomy::class, 'term_relationships', 'object_id', 'term_taxonomy_id')
            ->withPivot('term_order');
    }

    /**
     * The post's terms grouped by taxonomy, then slug => name:
     * ['category' => ['news' => 'News'], 'tag' => ['php' => 'PHP']].
     * post_tag is keyed as "tag". Rows without a term are skipped. Not in
     * $appends, so serializing posts never loads taxonomies.
     *
     * An integer-like slug such as "2024" is an int key.
     *
     * @return array<string, array<int|string, string>>
     */
    public function getTermsAttribute(): array
    {
        $terms = [];

        foreach ($this->loadedTaxonomies() as $taxonomy) {
            $term = $taxonomy->getRelationValue('term');

            if (! $term instanceof Term) {
                continue;
            }

            $name = self::termGroup((string) $taxonomy->getAttribute('taxonomy'));
            $terms[$name][(string) $term->getAttribute('slug')] = (string) $term->getAttribute('name');
        }

        return $terms;
    }

    /**
     * Whether the post has the term with this slug in the taxonomy
     * ("post_tag" and "tag" both name tags).
     */
    public function hasTerm(string $taxonomy, int|string $slug): bool
    {
        return isset($this->getTermsAttribute()[self::termGroup($taxonomy)][$slug]);
    }

    /**
     * Links the post to terms of the taxonomy ("tag" means post_tag) and
     * updates their counts. A term is a term_id (int), a slug or name
     * (string), or a Term or Taxonomy model; give one or a list. With
     * $create, missing names become new terms; otherwise a missing term
     * throws TermNotFound and nothing is written.
     *
     * @return $this
     *
     * @throws TermNotFound
     * @throws LogicException for a post that is not saved
     */
    public function attachTerms(string $taxonomy, mixed $terms, bool $create = false): static
    {
        TermWriter::attach($this, $taxonomy, $terms, $create);
        $this->unsetRelation('taxonomies');

        return $this;
    }

    /**
     * Unlinks the given terms of the taxonomy, or all of them (null), and
     * updates their counts.
     *
     * @return $this
     *
     * @throws TermNotFound
     * @throws LogicException for a post that is not saved
     */
    public function detachTerms(string $taxonomy, mixed $terms = null): static
    {
        TermWriter::detach($this, $taxonomy, $terms);
        $this->unsetRelation('taxonomies');

        return $this;
    }

    /**
     * Makes the given terms the post's only terms in the taxonomy (an empty
     * list removes them all) and updates the counts. Other taxonomies are
     * left alone.
     *
     * @return $this
     *
     * @throws TermNotFound
     * @throws LogicException for a post that is not saved
     */
    public function syncTerms(string $taxonomy, mixed $terms, bool $create = false): static
    {
        TermWriter::sync($this, $taxonomy, $terms, $create);
        $this->unsetRelation('taxonomies');

        return $this;
    }

    /**
     * The names of all the post's terms.
     *
     * @return list<string>
     */
    public function getKeywordsAttribute(): array
    {
        $keywords = [];

        foreach ($this->getTermsAttribute() as $terms) {
            foreach ($terms as $name) {
                $keywords[] = $name;
            }
        }

        return $keywords;
    }

    /**
     * The names of all the post's terms, joined by commas.
     */
    public function getKeywordsStrAttribute(): string
    {
        return implode(',', $this->getKeywordsAttribute());
    }

    /**
     * The name of the post's first category: the lowest term_order, then the
     * lowest term_taxonomy_id. Tags and other taxonomies are never used. A
     * post without a category gives "Uncategorized", as Corcel does. Uses the
     * taxonomies relation, loading it on first use.
     */
    public function getMainCategoryAttribute(): string
    {
        $main = null;
        $mainOrder = [PHP_INT_MAX, PHP_INT_MAX];

        foreach ($this->loadedTaxonomies() as $taxonomy) {
            $term = $taxonomy->getRelationValue('term');

            if ($taxonomy->getAttribute('taxonomy') !== 'category' || ! $term instanceof Term) {
                continue;
            }

            $pivot = $taxonomy->relationLoaded('pivot') ? $taxonomy->getRelation('pivot') : null;
            $order = [
                $pivot instanceof Eloquent ? (int) $pivot->getAttribute('term_order') : 0,
                (int) $taxonomy->getKey(),
            ];

            if ($order < $mainOrder) {
                $main = (string) $term->getAttribute('name');
                $mainOrder = $order;
            }
        }

        return $main ?? 'Uncategorized';
    }

    /**
     * The taxonomies relation, loading it on first use.
     *
     * @return list<Taxonomy>
     */
    private function loadedTaxonomies(): array
    {
        $taxonomies = $this->getRelationValue('taxonomies');

        if (! $taxonomies instanceof Collection) {
            return [];
        }

        return array_values(array_filter(
            $taxonomies->all(),
            static fn (mixed $taxonomy): bool => $taxonomy instanceof Taxonomy
        ));
    }

    /**
     * The key a taxonomy's terms are grouped under in $post->terms.
     */
    private static function termGroup(string $taxonomy): string
    {
        return $taxonomy === 'post_tag' ? 'tag' : $taxonomy;
    }

    /**
     * Revisions of this post.
     *
     * @return HasMany<Post, $this>
     */
    public function revision(): HasMany
    {
        return $this->hasMany(Post::class, 'post_parent')->where('post_type', 'revision');
    }

    /**
     * Classes with a fixed post type only query rows of that type.
     *
     * @return PostBuilder<static>
     */
    public function newQuery()
    {
        /** @var PostBuilder<static> $query */
        $query = parent::newQuery();

        return $this->postType === null ? $query : $query->type($this->postType);
    }

    /**
     * Classes with a fixed post type write it on insert when none was set.
     * Done here rather than in a model event, so it also works without an
     * event dispatcher (plain PHP through Database::connect()).
     *
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return bool
     */
    protected function performInsert(\Illuminate\Database\Eloquent\Builder $query)
    {
        if ($this->postType !== null && (string) $this->getAttribute('post_type') === '') {
            $this->setAttribute('post_type', $this->postType);
        }

        if (! $this->usesTimestamps()) {
            $this->syncGmtDates();
        }

        return parent::performInsert($query);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder<static>  $query
     * @return bool
     */
    protected function performUpdate(\Illuminate\Database\Eloquent\Builder $query)
    {
        if (! $this->usesTimestamps()) {
            $this->syncGmtDates();
        }

        $updated = parent::performUpdate($query);

        // wasChanged() rather than isDirty() taken before the update: it also
        // sees a status that an "updating" observer set.
        if ($updated && $this->recountsOnUpdate && $this->wasChanged(self::RECOUNT_COLUMNS)) {
            $this->recountLinkedTerms();
        }

        return $updated;
    }

    /**
     * Recounts every term linked to this post and to its attachment children,
     * after a change of status, type or parent. The rows are locked in
     * term_taxonomy_id order, as term writes lock them.
     */
    private function recountLinkedTerms(): void
    {
        $this->getConnection()->transaction(function (): void {
            $ids = LinkedTerms::ids($this);
            LinkedTerms::lock($this, $ids);
            TermCounter::recount($this, $ids);
        });
    }

    /**
     * Eloquent calls this inside performInsert() and performUpdate(), after
     * the creating/updating events, so the GMT columns follow the final
     * post_date and post_modified values.
     *
     * @return $this
     */
    public function updateTimestamps()
    {
        parent::updateTimestamps();
        $this->syncGmtDates();

        return $this;
    }

    /**
     * The WordPress date casts, under the class's own $casts: a subclass that
     * declares $casts keeps them, and can still replace one by naming its key.
     *
     * @return array<string, string>
     */
    public function getCasts()
    {
        return array_merge(self::DATE_CASTS, parent::getCasts());
    }

    /**
     * Date attributes are WordPress local times: a DateTime in another
     * timezone is converted to the app timezone before it is formatted.
     * Post always stores WordPress's 'Y-m-d H:i:s' format, whatever
     * $dateFormat says, and stores '' or null as the zero date.
     *
     * @param  mixed  $value
     * @return string|null
     */
    public function fromDateTime($value)
    {
        return $value === null ? null : WordPressDate::toStorage($value);
    }

    /**
     * Dates with a class cast (all four WordPress date columns) are left to
     * the cast, so a zero date serializes as null instead of year -1.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function addDateAttributesToArray(array $attributes)
    {
        $own = array_intersect_key($attributes, array_filter(
            $this->getCasts(),
            fn (string $cast, string $key): bool => $this->isClassCastable($key),
            ARRAY_FILTER_USE_BOTH
        ));

        return array_merge(parent::addDateAttributesToArray(array_diff_key($attributes, $own)), $own);
    }

    /**
     * Write a synced raw date and drop the cast's cached Carbon, which
     * Eloquent would otherwise merge back over it before saving.
     */
    private function setSyncedDate(string $key, string $value): void
    {
        $this->attributes[$key] = $value;
        unset($this->classCastCache[$key]);
    }

    /**
     * Keep post_date_gmt and post_modified_gmt matching their local columns,
     * as WordPress does, unless the caller set the GMT value. Drafts keep a
     * zero post_date_gmt until they are published.
     */
    protected function syncGmtDates(): void
    {
        // Fold in-place changes to cached Carbons (post_date->addDay()) into
        // the raw attributes read below, whatever ran before this call.
        $this->mergeAttributesFromClassCasts();

        $inserting = ! $this->exists;
        $status = (string) ($this->attributes['post_status'] ?? '');
        $floating = in_array($status, self::FLOATING_DATE_STATUSES, true);

        if (! $this->isDirty('post_date_gmt')) {
            $gmt = (string) ($this->attributes['post_date_gmt'] ?? '');
            $leftDraft = ! $inserting
                && $this->isDirty('post_status')
                && in_array((string) $this->getOriginal('post_status'), self::FLOATING_DATE_STATUSES, true)
                && ($gmt === '' || $gmt === self::ZERO_DATE);

            if ($floating) {
                if ($inserting) {
                    $this->setSyncedDate('post_date_gmt', self::ZERO_DATE);
                }
            } elseif ($inserting || $this->isDirty('post_date') || $leftDraft) {
                $this->setSyncedDate('post_date_gmt', WordPressDate::toGmt($this->attributes['post_date'] ?? null));
            }
        }

        if (($inserting || $this->isDirty('post_modified')) && ! $this->isDirty('post_modified_gmt')) {
            $this->setSyncedDate('post_modified_gmt', WordPressDate::toGmt($this->attributes['post_modified'] ?? null));
        }
    }

    /**
     * @return class-string<Post>
     */
    private function classForPostType(mixed $type): string
    {
        if (! is_string($type) || $type === '') {
            return static::class;
        }

        if (isset(static::$postTypes[$type])) {
            return static::$postTypes[$type];
        }

        $configured = static::config()?->get('pressbridge.post_types');

        if (is_array($configured) && isset($configured[$type])) {
            if (! is_string($configured[$type])) {
                throw new InvalidArgumentException(sprintf(
                    'PressBridge config post_types.%s must be a class name.',
                    $type
                ));
            }

            return self::checkPostClass($configured[$type]);
        }

        return static::class;
    }

    /**
     * @return class-string<Post>
     */
    private static function checkPostClass(string $class): string
    {
        if (! is_a($class, Post::class, true)) {
            throw new InvalidArgumentException(sprintf(
                'PressBridge post type class [%s] must exist and extend %s.',
                $class,
                Post::class
            ));
        }

        return $class;
    }

    /**
     * The post format slug ("video", "gallery"...), or false when the post has none.
     */
    public function getFormat(): string|false
    {
        $slug = $this->newQuery()->getQuery()->newQuery()
            ->from('term_relationships')
            ->join('term_taxonomy', 'term_taxonomy.term_taxonomy_id', '=', 'term_relationships.term_taxonomy_id')
            ->join('terms', 'terms.term_id', '=', 'term_taxonomy.term_id')
            ->where('term_relationships.object_id', $this->getKey())
            ->where('term_taxonomy.taxonomy', 'post_format')
            ->value('terms.slug');

        if (! is_string($slug) || $slug === '') {
            return false;
        }

        return str_starts_with($slug, 'post-format-') ? substr($slug, strlen('post-format-')) : $slug;
    }
}
