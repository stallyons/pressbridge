<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use RuntimeException;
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
 * @property string|null $remember_token
 *
 * @method static \Illuminate\Database\Eloquent\Builder<static> role(string|array<int, string> $roles)
 */
class User extends Model implements Authenticatable, CanResetPassword
{
    use Aliases;
    use HasRoles;
    use MetaFields;
    use OrderScopes;

    /** Hash formats that are stored as given. */
    private const KEPT_HASH_ALGOS = ['wp-bcrypt', 'bcrypt', 'argon2i', 'argon2id', 'phpass'];

    /** Hash formats every supported WordPress version can verify. */
    private const PORTABLE_HASH_ALGOS = ['bcrypt', 'phpass'];

    /** Hash formats only WordPress 6.8 and later can verify. */
    private const NEW_HASH_ALGOS = ['wp-bcrypt', 'argon2i', 'argon2id'];

    /** The usermeta key that holds the remember-me token. */
    public const REMEMBER_TOKEN_KEY = 'pressbridge_remember_token';

    public const CREATED_AT = 'user_registered';

    public const UPDATED_AT = null;

    protected $table = 'users';

    protected $primaryKey = 'ID';

    /** @var list<string> */
    protected $fillable = [
        'user_login', 'user_nicename', 'user_email', 'user_url', 'display_name', 'password',
        'login', 'email', 'slug', 'url',
    ];

    /** @var list<string> */
    protected $hidden = ['user_pass', 'user_activation_key', 'remember_token'];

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

    /**
     * A remember token set before the user's first save, written to usermeta
     * once the save succeeds. Not an attribute, so replicate() leaves it.
     */
    private ?string $heldRememberToken = null;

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

        return (new WordPressHasher)->check($plain, $hash);
    }

    /**
     * Write-only. A whole hash in a format every WordPress reads (bcrypt,
     * phpass) is kept, as Laravel's hashed cast does, so a reset callback's
     * Hash::make() value is not hashed twice. A 6.8+ hash ($wp$2y$, Argon2)
     * is kept only on a site that writes wp-bcrypt, and refused elsewhere.
     * Anything else is a plain password and is hashed in the site's format.
     * A pending WordPress reset link stops working.
     *
     * @param  mixed  $value
     */
    public function setPasswordAttribute(#[\SensitiveParameter] $value): void
    {
        $algo = is_string($value) ? (new WordPressHasher)->info($value)['algo'] : null;

        if (in_array($algo, self::PORTABLE_HASH_ALGOS, true)) {
            $this->attributes['user_pass'] = $value;
        } elseif (is_string($algo) && in_array($algo, self::NEW_HASH_ALGOS, true)) {
            if (HashFormat::for($this) !== WordPressHasher::FORMAT_WP_BCRYPT) {
                throw new InvalidArgumentException(sprintf(
                    'This WordPress version can\'t read %s hashes; use the bcrypt hashing driver or set pressbridge.auth.wordpress_version.',
                    $algo
                ));
            }

            $this->attributes['user_pass'] = $value;
        } else {
            $this->attributes['user_pass'] = $this->passwordHasher()->make($value);
        }

        $this->attributes['user_activation_key'] = '';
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
     * other value, an MD5-looking one included. A pending WordPress reset
     * link stops working.
     *
     * @param  mixed  $value
     */
    public function setUserPassAttribute(#[\SensitiveParameter] $value): void
    {
        if (is_string($value) && in_array((new WordPressHasher)->info($value)['algo'], self::KEPT_HASH_ALGOS, true)) {
            $this->attributes['user_pass'] = $value;
        } else {
            $this->attributes['user_pass'] = $this->passwordHasher()->make($value);
        }

        $this->attributes['user_activation_key'] = '';
    }

    public function getAuthIdentifierName(): string
    {
        return 'ID';
    }

    /**
     * @return mixed
     */
    public function getAuthIdentifier()
    {
        return $this->getAttribute($this->getAuthIdentifierName());
    }

    public function getAuthPasswordName(): string
    {
        return 'user_pass';
    }

    /**
     * The stored hash (the password attribute itself always reads null).
     */
    public function getAuthPassword(): string
    {
        $hash = $this->attributes['user_pass'] ?? null;

        return is_string($hash) ? $hash : '';
    }

    public function getRememberTokenName(): string
    {
        return self::REMEMBER_TOKEN_KEY;
    }

    /**
     * The token from usermeta (read through the loaded meta), or the token
     * held for an unsaved user.
     */
    public function getRememberToken(): ?string
    {
        if (! $this->exists) {
            return $this->heldRememberToken;
        }

        $value = $this->getRawMeta(self::REMEMBER_TOKEN_KEY);

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /**
     * Writes the token to usermeta now, or after the first successful save
     * of an unsaved user. Null deletes it. Throws RuntimeException when a
     * meta model event cancels the write on a saved user.
     *
     * @param  string|null  $value
     */
    public function setRememberToken(#[\SensitiveParameter] $value): void
    {
        $value = $value === null || $value === '' ? null : (string) $value;

        if (! $this->exists) {
            $this->heldRememberToken = $value;

            return;
        }

        $this->heldRememberToken = null;

        if (! $this->writeRememberToken($value)) {
            throw new RuntimeException(sprintf(
                'The meta row "%s" was not saved: a model event cancelled it.',
                self::REMEMBER_TOKEN_KEY
            ));
        }
    }

    /**
     * $user->remember_token reads the token; nothing reaches the users table.
     */
    public function getRememberTokenAttribute(): ?string
    {
        return $this->getRememberToken();
    }

    /**
     * $user->remember_token = ... (or forceFill) stores the token in usermeta.
     *
     * @param  mixed  $value
     */
    public function setRememberTokenAttribute(#[\SensitiveParameter] $value): void
    {
        $this->setRememberToken(is_scalar($value) ? (string) $value : null);
    }

    public function getEmailForPasswordReset(): string
    {
        $email = $this->getAttribute('user_email');

        return is_string($email) ? $email : '';
    }

    /**
     * Sends Laravel's reset-password notification when Laravel's auth and
     * notifications are installed and bound; otherwise does nothing.
     *
     * @param  string  $token
     */
    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        // The dispatcher first: with illuminate/auth but not illuminate/notifications
        // installed, autoloading the notification is fatal (its parent class is missing).
        $container = Container::getInstance();

        if (! $container->bound(Dispatcher::class)) {
            return;
        }

        $notification = 'Illuminate\\Auth\\Notifications\\ResetPassword';

        if (! class_exists($notification)) {
            return;
        }

        $container->make(Dispatcher::class)->send($this, new $notification($token));
    }

    /**
     * The address for a notification channel: the user email for mail.
     *
     * @param  mixed  $notification
     */
    public function routeNotificationFor(string $driver, $notification = null): ?string
    {
        return $driver === 'mail' ? $this->getEmailForPasswordReset() : null;
    }

    /**
     * Whether a multisite network marked the user as spam or deleted.
     */
    public function isRefusedLogin(): bool
    {
        foreach (['spam', 'deleted'] as $flag) {
            if (! empty($this->attributes[$flag])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Writes a token held before the first save, once the save succeeded.
     *
     * @param  array<string, mixed>  $options
     */
    protected function finishSave(array $options)
    {
        parent::finishSave($options);

        if ($this->heldRememberToken !== null && $this->exists) {
            if ($this->writeRememberToken($this->heldRememberToken)) {
                $this->heldRememberToken = null;
            }
        }
    }

    /**
     * Saves or deletes the usermeta row and keeps a loaded meta relation in
     * step with it. False when a meta model event cancelled the write.
     */
    private function writeRememberToken(#[\SensitiveParameter] ?string $value): bool
    {
        $wasLoaded = $this->relationLoaded('meta');

        if ($value === null) {
            $this->deleteMeta(self::REMEMBER_TOKEN_KEY);
            $written = true;
        } else {
            $written = $this->saveMeta(self::REMEMBER_TOKEN_KEY, $value);
        }

        if ($wasLoaded) {
            $this->load('meta');
        }

        return $written;
    }

    private function stringMeta(string $key): ?string
    {
        $value = $this->getMeta($key);

        return is_scalar($value) ? (string) $value : null;
    }
}
