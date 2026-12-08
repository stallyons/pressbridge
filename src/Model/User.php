<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Concerns\HasRoles;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Concerns\OrderScopes;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\UserMeta;

/**
 * A row of the WordPress users table.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $ID
 * @property string $user_login
 * @property string $user_pass
 * @property string $user_nicename
 * @property string $user_email
 * @property string $user_url
 * @property string $user_registered
 * @property string $user_activation_key
 * @property int $user_status
 * @property string $display_name
 * @property string $login
 * @property string $email
 * @property string $slug
 * @property string $url
 * @property string $created_at
 * @property-read string|null $nickname
 * @property-read string|null $first_name
 * @property-read string|null $last_name
 * @property-read string|null $description
 * @property-read string $avatar
 * @property-read Collection<int, Post> $posts
 * @property-read Collection<int, Comment> $comments
 * @property-read MetaCollection<int, UserMeta> $meta
 * @property-read MetaCollection<int, UserMeta> $fields
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> role(string|array<int, string> $roles)
 */
class User extends Model
{
    use Aliases;
    use HasRoles;
    use MetaFields;
    use OrderScopes;

    public const CREATED_AT = 'user_registered';

    public const UPDATED_AT = null;

    protected $table = 'users';

    protected $primaryKey = 'ID';

    /** @var list<string> */
    protected $hidden = ['user_pass', 'user_activation_key'];

    /** @var list<string> */
    protected $appends = [
        'login',
        'email',
        'slug',
        'url',
        'nickname',
        'first_name',
        'last_name',
        'description',
        'avatar',
        'created_at',
    ];

    /** @var class-string<UserMeta> */
    protected string $metaClass = UserMeta::class;

    protected string $metaForeignKey = 'user_id';

    /** @var array<string, string> */
    protected static $aliases = [
        'login' => 'user_login',
        'email' => 'user_email',
        'slug' => 'user_nicename',
        'url' => 'user_url',
        'created_at' => 'user_registered',
    ];

    /**
     * The posts the user wrote (post_author), of any post type.
     *
     * @return HasMany<Post, $this>
     */
    public function posts(): HasMany
    {
        return $this->hasMany(Post::class, 'post_author');
    }

    /**
     * The comments the user wrote while logged in (user_id), of every status.
     *
     * @return HasMany<Comment, $this>
     */
    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class, 'user_id');
    }

    public function getNicknameAttribute(): ?string
    {
        return $this->stringMeta('nickname');
    }

    public function getFirstNameAttribute(): ?string
    {
        return $this->stringMeta('first_name');
    }

    public function getLastNameAttribute(): ?string
    {
        return $this->stringMeta('last_name');
    }

    public function getDescriptionAttribute(): ?string
    {
        return $this->stringMeta('description');
    }

    /**
     * The Gravatar URL for the user's email address.
     */
    public function getAvatarAttribute(): string
    {
        $email = (string) $this->getAttribute('user_email');

        return sprintf('https://secure.gravatar.com/avatar/%s?d=mm', md5(strtolower(trim($email))));
    }

    private function stringMeta(string $key): ?string
    {
        $value = $this->getMeta($key);

        return is_scalar($value) ? (string) $value : null;
    }
}
