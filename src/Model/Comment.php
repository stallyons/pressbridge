<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Stallyons\PressBridge\Casts\WordPressDate;
use Stallyons\PressBridge\Concerns\AdvancedCustomFields;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Builder\CommentBuilder;
use Stallyons\PressBridge\Model\Builder\CommentComposer;
use Stallyons\PressBridge\Model\Meta\CommentMeta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;

/**
 * A row of the WordPress comments table (comments, pingbacks, trackbacks
 * and custom comment types).
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $comment_ID
 * @property int $comment_post_ID
 * @property string $comment_author
 * @property string $comment_author_email
 * @property string $comment_author_url
 * @property string $comment_author_IP
 * @property Carbon|null $comment_date
 * @property Carbon|null $comment_date_gmt
 * @property string $comment_content
 * @property int $comment_karma
 * @property string $comment_approved
 * @property string $comment_agent
 * @property string $comment_type
 * @property int $comment_parent
 * @property int $user_id
 * @property-read Post|null $post
 * @property-read Comment|null $parent
 * @property-read Comment|null $original
 * @property-read Collection<int, Comment> $replies
 * @property-read User|null $user
 * @property-read MetaCollection<int, CommentMeta> $meta
 * @property-read MetaCollection<int, CommentMeta> $fields
 *
 * @method static CommentBuilder<static> query()
 * @method static CommentBuilder<static> approved()
 * @method static CommentBuilder<static> pending()
 * @method static CommentBuilder<static> spam()
 * @method static CommentBuilder<static> inTrash()
 * @method static CommentBuilder<static> ofType(string|list<string> $type)
 * @method static CommentBuilder<static> topLevel()
 */
class Comment extends Model
{
    use AdvancedCustomFields;
    use MetaFields;

    public const CREATED_AT = 'comment_date';

    public const UPDATED_AT = null;

    protected $table = 'comments';

    protected $primaryKey = 'comment_ID';

    /** @var array<string, string> */
    protected $casts = [
        'comment_date' => WordPressDate::class,
        'comment_date_gmt' => WordPressDate::class,
    ];

    /** @var class-string<CommentMeta> */
    protected string $metaClass = CommentMeta::class;

    protected string $metaForeignKey = 'comment_id';

    /**
     * Starts writing a new comment the way WordPress writes one: every
     * column filled, then meta, then the post's comment_count, in one
     * transaction. Nothing is written until save(). The status defaults to
     * pending.
     *
     * @return CommentComposer<static>
     */
    public static function compose(): CommentComposer
    {
        /** @var CommentComposer<static> $composer */
        $composer = new CommentComposer(static::query()->getModel());

        return $composer;
    }

    /**
     * The comments of a post (comment_post_ID), of every status and type.
     *
     * @return Collection<int, static>
     */
    public static function findByPostId(int $postId): Collection
    {
        return static::query()
            ->where('comment_post_ID', $postId)
            ->get();
    }

    /**
     * @param  Builder  $query
     * @return CommentBuilder<static>
     */
    public function newEloquentBuilder($query)
    {
        /** @var CommentBuilder<static> $builder */
        $builder = new CommentBuilder($query);

        return $builder;
    }

    /**
     * The post the comment belongs to (comment_post_ID), or null when that
     * post no longer exists.
     *
     * @return BelongsTo<Post, $this>
     */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class, 'comment_post_ID');
    }

    /**
     * The comment this one replies to (comment_parent), or null for a
     * top-level comment.
     *
     * @return BelongsTo<Comment, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->original();
    }

    /**
     * Another name for parent().
     *
     * @return BelongsTo<Comment, $this>
     */
    public function original(): BelongsTo
    {
        return $this->belongsTo(Comment::class, 'comment_parent');
    }

    /**
     * The direct replies to this comment, of every status.
     *
     * @return HasMany<Comment, $this>
     */
    public function replies(): HasMany
    {
        return $this->hasMany(Comment::class, 'comment_parent');
    }

    /**
     * The registered user who wrote the comment (user_id), or null for a
     * visitor (user_id 0) or a deleted user.
     *
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * Whether comment_approved is "1"; pending, spam and trashed comments
     * are not approved.
     */
    public function isApproved(): bool
    {
        return (string) $this->getAttribute('comment_approved') === '1';
    }

    /**
     * Whether the comment answers another comment (comment_parent is set).
     */
    public function isReply(): bool
    {
        return (int) $this->getAttribute('comment_parent') > 0;
    }

    /**
     * Whether any comment replies to this one, whatever its status. Loads
     * the replies relation when it is not loaded yet.
     */
    public function hasReplies(): bool
    {
        return $this->replies->count() > 0;
    }
}
