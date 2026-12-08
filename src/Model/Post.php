<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Concerns\OrderScopes;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Builder\PostBuilder;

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
 * @property string $title
 * @property string $content
 * @property string $excerpt
 * @property string $slug
 * @property string $status
 * @property string $type
 * @property string $mime_type
 * @property string $url
 * @property int $author_id
 * @property int $parent_id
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
 * @method static PostBuilder<static> search(string|array<int, string>|bool|null $terms = null)
 */
class Post extends Model
{
    use Aliases;
    use OrderScopes;

    public const CREATED_AT = 'post_date';

    public const UPDATED_AT = 'post_modified';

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

    /**
     * The post type every instance of this class has (null: any type).
     */
    protected ?string $postType = null;

    /** @var array<string, class-string<Post>> */
    protected static array $postTypes = [];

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
     * Load rows of this post type as the given class.
     *
     * @param  class-string  $class
     */
    public static function registerPostType(string $type, string $class): void
    {
        static::$postTypes[$type] = self::checkPostClass($class);
    }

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
     * Every row whose post_parent is this post, of any post type.
     *
     * @return HasMany<Post, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(Post::class, 'post_parent');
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

        return parent::performInsert($query);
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
}
