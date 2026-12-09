<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Concerns\HasRoles;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Concerns\OrderScopes;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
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

    /** Hash formats that are stored as given. */
    private const KEPT_HASH_ALGOS = ['wp-bcrypt', 'bcrypt', 'argon2i', 'argon2id', 'phpass'];

    public const CREATED_AT = 'user_registered';

    public const UPDATED_AT = null;

    protected $table = 'users';

    protected $primaryKey = 'ID';

    /** @var list<string> */
    protected $fillable = [
        'user_login', 'user_pass', 'user_nicename', 'user_email', 'user_url', 'user_registered',
        'user_activation_key', 'user_status', 'display_name', 'password',
        'login', 'email', 'slug', 'url', 'created_at',
    ];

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

    /**
     * The hasher that writes in the format this site's WordPress can read.
     */
    public function passwordHasher(): WordPressHasher
    {
        return HashFormat::hasherFor($this);
    }

    /**
     * Whether the stored hash should be replaced by one in the site's format.
     */
    public function passwordNeedsRehash(): bool
    {
        $hash = $this->getAttribute('user_pass');

        return $this->passwordHasher()->needsRehash(is_string($hash) ? $hash : '');
    }

    /**
     * Whether a plain password matches the stored hash.
     *
     * @param  mixed  $plain
     */
    public function checkPassword(#[\SensitiveParameter] $plain): bool
    {
        $hash = $this->getAttribute('user_pass');

        if (! is_string($hash) || $hash === '') {
            return false;
        }

        return $this->passwordHasher()->check($plain, $hash);
    }

    /**
     * Write-only: hashes the plain password into user_pass.
     *
     * @param  mixed  $plain
     */
    public function setPasswordAttribute(#[\SensitiveParameter] $plain): void
    {
        $this->attributes['user_pass'] = $this->passwordHasher()->make($plain);
    }

    /**
     * The plain password is never stored, so there is nothing to read back.
     */
    public function getPasswordAttribute(): ?string
    {
        return null;
    }

    /**
     * Keeps an existing hash as given (an import or copy) and hashes any
     * other value, an MD5-looking one included.
     *
     * @param  mixed  $value
     */
    public function setUserPassAttribute(#[\SensitiveParameter] $value): void
    {
        $hasher = $this->passwordHasher();

        if (is_string($value) && in_array($hasher->info($value)['algo'], self::KEPT_HASH_ALGOS, true)) {
            $this->attributes['user_pass'] = $value;

            return;
        }

        $this->attributes['user_pass'] = $hasher->make($value);
    }

    private function stringMeta(string $key): ?string
    {
        $value = $this->getMeta($key);

        return is_scalar($value) ? (string) $value : null;
    }
}
