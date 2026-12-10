<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Container\Container;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use RuntimeException;
use Stallyons\PressBridge\Concerns\AdvancedCustomFields;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Concerns\HasRoles;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Concerns\OrderScopes;
use Stallyons\PressBridge\Hashing\FastHash;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\Phpass;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Meta\Meta;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\UserMeta;
use Stallyons\PressBridge\Support\ContainerConfig;
use Stallyons\PressBridge\Support\Serialization;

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
 *
 * @phpstan-type ApplicationPasswordItem array{uuid: scalar|null, app_id: scalar|null, name: scalar|null, created: scalar|null, last_used: scalar|null, last_ip: scalar|null}
 */
class User extends Model implements Authenticatable, CanResetPassword
{
    use AdvancedCustomFields;
    use Aliases;
    use HasRoles;
    use MetaFields;
    use OrderScopes;

    /** Hash formats every supported WordPress version can verify. */
    private const PORTABLE_HASH_ALGOS = ['bcrypt', 'phpass'];

    /** Hash formats only WordPress 6.8 and later can verify. */
    private const NEW_HASH_ALGOS = ['wp-bcrypt', 'argon2i', 'argon2id'];

    /** The usermeta key that holds the remember-me token. */
    public const REMEMBER_TOKEN_KEY = 'pressbridge_remember_token';

    /** Hex characters kept of the remember token's password fingerprint. */
    private const REMEMBER_FINGERPRINT_LENGTH = 32;

    /** The usermeta key that holds the application passwords. */
    public const APPLICATION_PASSWORDS_KEY = '_application_passwords';

    /**
     * The longest application password checked, counted after stripping.
     * WordPress makes them 24 characters; anything longer is refused before
     * any hash runs.
     */
    public const APPLICATION_PASSWORD_MAX_LENGTH = 64;

    /** The setting that turns on recording of application password use. */
    private const RECORD_USE_KEY = 'pressbridge.auth.application_passwords.update_last_used';

    /** Seconds between two recordings of an application password's use. */
    private const RECORD_USE_INTERVAL = 86400;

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

    /**
     * The "nickname" usermeta value as a string, or null when it is missing or
     * holds an array or object.
     */
    public function getNicknameAttribute(): ?string
    {
        return $this->stringMeta('nickname');
    }

    /**
     * The "first_name" usermeta value as a string, or null when it is missing or
     * holds an array or object.
     */
    public function getFirstNameAttribute(): ?string
    {
        return $this->stringMeta('first_name');
    }

    /**
     * The "last_name" usermeta value as a string, or null when it is missing or
     * holds an array or object.
     */
    public function getLastNameAttribute(): ?string
    {
        return $this->stringMeta('last_name');
    }

    /**
     * The "description" usermeta value as a string, or null when it is missing or
     * holds an array or object.
     */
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
        $this->storePassword($value);
    }

    /**
     * The plain password is never stored, so there is nothing to read back.
     */
    public function getPasswordAttribute(): ?string
    {
        return null;
    }

    /**
     * The same rule as the password attribute: a bcrypt or phpass hash is
     * kept as given (an import or copy), a 6.8+ hash only on a site that
     * writes wp-bcrypt, and any other value, an MD5-looking one included, is
     * hashed. A pending WordPress reset link stops working.
     *
     * @param  mixed  $value
     */
    public function setUserPassAttribute(#[\SensitiveParameter] $value): void
    {
        $this->storePassword($value);
    }

    /**
     * Writes user_pass from a hash or a plain password and clears
     * user_activation_key. Throws InvalidArgumentException, without the
     * hash, for a 6.8+ hash the site's WordPress can't read.
     *
     * @param  mixed  $value
     */
    private function storePassword(#[\SensitiveParameter] $value): void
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
     * Laravel auth identifies users by the users table's "ID" column.
     */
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

    /**
     * The column that holds the password hash: "user_pass".
     */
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

    /**
     * The usermeta key that holds the remember-me token
     * ("pressbridge_remember_token"); the users table has no such column.
     */
    public function getRememberTokenName(): string
    {
        return self::REMEMBER_TOKEN_KEY;
    }

    /**
     * The token from usermeta (read through the loaded meta), or the token
     * held for an unsaved user. The stored value carries a fingerprint of
     * the password hash it was written with; once the password changes,
     * here or in WordPress, the token reads null. A stored value without a
     * fingerprint, or a user loaded without user_pass, reads null too.
     */
    public function getRememberToken(): ?string
    {
        if (! $this->exists) {
            return $this->heldRememberToken;
        }

        $value = $this->getRawMeta(self::REMEMBER_TOKEN_KEY);

        if (! is_scalar($value)) {
            return null;
        }

        $value = (string) $value;
        $cut = strrpos($value, '|');

        // Without the password hash loaded (a partial select) the token can't be checked.
        if ($cut === false || $cut === 0 || ! $this->passwordLoaded()) {
            return null;
        }

        $token = substr($value, 0, $cut);

        return hash_equals($this->rememberFingerprint($token), substr($value, $cut + 1)) ? $token : null;
    }

    /**
     * Writes the token to usermeta now, or after the first successful save
     * of an unsaved user, with a fingerprint of the password hash it is
     * valid for. Null deletes it. Throws RuntimeException when a meta model
     * event cancels the write on a saved user, or when the user was loaded
     * without user_pass, so the token can't be bound to the password.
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

    /**
     * The user_email column, or an empty string when it is not set.
     */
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
     * The user's application passwords (usermeta "_application_passwords",
     * the lowest row), each with uuid, app_id, name, created, last_used and
     * last_ip. The hashes are never included. A malformed value reads as an
     * empty list.
     *
     * @return list<ApplicationPasswordItem>
     */
    public function applicationPasswords(): array
    {
        $listed = [];

        foreach ($this->readApplicationPasswords()[1] as $item) {
            if (is_array($item)) {
                $listed[] = $this->publicApplicationPassword($item);
            }
        }

        return $listed;
    }

    /**
     * Checks an application password against every stored item. Characters
     * outside A-Z, a-z and 0-9 are removed first, so the grouped form
     * WordPress shows ("abcd efgh ...") matches; one longer than 64
     * characters after that is refused unchecked. Returns the matched item
     * without its hash, or null. Never throws for bad input or bad meta.
     *
     * With pressbridge.auth.application_passwords.update_last_used on and an
     * $ip given, the matched item's last_used and last_ip are written, at
     * most once a day, and only if the stored value has not changed since
     * it was read.
     *
     * @return ApplicationPasswordItem|null
     */
    public function checkApplicationPassword(#[\SensitiveParameter] string $plain, ?string $ip = null): ?array
    {
        $plain = (string) preg_replace('/[^A-Za-z0-9]/', '', $plain);

        if ($plain === '' || strlen($plain) > self::APPLICATION_PASSWORD_MAX_LENGTH) {
            return null;
        }

        [$row, $items] = $this->readApplicationPasswords();
        $matchedIndex = null;

        // Every item is checked, so the time taken does not depend on where the match is.
        foreach ($items as $index => $item) {
            if (is_array($item) && $this->applicationPasswordMatches($plain, $item['password'] ?? null)) {
                $matchedIndex ??= $index;
            }
        }

        if ($matchedIndex === null) {
            return null;
        }

        /** @var array<array-key, mixed> $matched */
        $matched = $items[$matchedIndex];

        if ($row !== null && $ip !== null && $ip !== '' && $this->recordsApplicationPasswordUse()) {
            $this->recordApplicationPasswordUse($row, $items, $matchedIndex, $ip);
        }

        return $this->publicApplicationPassword($matched);
    }

    /**
     * Called just before the last-used write. Does nothing; a seam for tests.
     */
    protected function beforeApplicationPasswordWrite(): void {}

    /**
     * The lowest "_application_passwords" row and its decoded items (an
     * empty list when the row is missing or its value is not a list).
     *
     * @return array{0: UserMeta|null, 1: array<array-key, mixed>}
     */
    private function readApplicationPasswords(): array
    {
        if (! $this->exists || $this->getKey() === null) {
            return [null, []];
        }

        $row = $this->meta()->where('meta_key', self::APPLICATION_PASSWORDS_KEY)->first();

        if (! $row instanceof UserMeta) {
            return [null, []];
        }

        $stored = $row->getRawOriginal('meta_value');
        $items = is_string($stored) ? Serialization::maybeUnserialize($stored) : null;

        return [$row, is_array($items) ? $items : []];
    }

    /**
     * Whether a stripped application password matches one stored hash.
     * Called once for every item; protected so tests can count the calls.
     *
     * @param  mixed  $stored  the item's hash, as read
     */
    protected function applicationPasswordMatches(#[\SensitiveParameter] string $plain, #[\SensitiveParameter] $stored): bool
    {
        if (! is_string($stored) || $stored === '') {
            return false;
        }

        if (str_starts_with($stored, '$P$') || str_starts_with($stored, '$H$')) {
            return Phpass::check($plain, $stored);
        }

        // Anything that is not a "$generic$" hash fails this check.
        return FastHash::check($plain, $stored);
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @return ApplicationPasswordItem
     */
    private function publicApplicationPassword(array $item): array
    {
        $field = static fn (string $name): bool|float|int|string|null => is_scalar($item[$name] ?? null) ? $item[$name] : null;

        return [
            'uuid' => $field('uuid'),
            'app_id' => $field('app_id'),
            'name' => $field('name'),
            'created' => $field('created'),
            'last_used' => $field('last_used'),
            'last_ip' => $field('last_ip'),
        ];
    }

    private function recordsApplicationPasswordUse(): bool
    {
        $config = ContainerConfig::repository();
        $value = $config === null ? null : $config->get(self::RECORD_USE_KEY);

        return filter_var($value, FILTER_VALIDATE_BOOLEAN);
    }

    /**
     * Writes last_used and last_ip on the matched item when last_used is
     * empty or a day old. The update only applies while the row still holds
     * the bytes that were read, so an item WordPress added or revoked in the
     * meantime is never lost. A failed write is skipped silently: the next
     * use tries again.
     *
     * @param  array<array-key, mixed>  $items
     */
    private function recordApplicationPasswordUse(UserMeta $row, array $items, int|string $index, string $ip): void
    {
        /** @var array<array-key, mixed> $item */
        $item = $items[$index];
        $lastUsed = $item['last_used'] ?? null;
        $now = time();

        // A value that is not a number counts as old.
        if (is_numeric($lastUsed) && $now - (float) $lastUsed < self::RECORD_USE_INTERVAL) {
            return;
        }

        $item['last_used'] = $now;
        $item['last_ip'] = $ip;
        $items[$index] = $item;
        $old = $row->getRawOriginal('meta_value');

        if (! is_string($old)) {
            return;
        }

        try {
            $this->beforeApplicationPasswordWrite();

            $written = $this->applicationPasswordWriteQuery($row, $old)
                ->update(['meta_value' => serialize($items)]);
        } catch (\Throwable $e) {
            // Best effort: the query error carries stored values, so it is not passed on.
            return;
        }

        if ($written > 0) {
            $this->forgetLoadedMeta();
        }
    }

    /**
     * The compare-and-set query for the last-used write: the row, only while
     * it holds exactly the bytes that were read. MySQL and MariaDB compare
     * meta_value under a case- and accent-insensitive collation, so there
     * the comparison is made on the bytes.
     *
     * @return Builder<Meta>
     */
    protected function applicationPasswordWriteQuery(UserMeta $row, string $old): Builder
    {
        $query = $this->meta()->getQuery()->where($row->getKeyName(), $row->getKey());
        $connection = $query->getConnection();
        $driver = $connection instanceof Connection ? $connection->getDriverName() : '';

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            return $query->whereRaw('BINARY meta_value = ?', [$old]);
        }

        return $query->where('meta_value', $old);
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
            // Created without a password: bind the token to the hash the row now holds.
            if (! $this->passwordLoaded()) {
                $stored = $this->newQueryWithoutScopes()->whereKey($this->getKey())->value('user_pass');
                $this->attributes['user_pass'] = is_string($stored) ? $stored : '';
                $this->syncOriginalAttribute('user_pass');
            }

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
            $written = $this->saveMeta(self::REMEMBER_TOKEN_KEY, $value.'|'.$this->rememberFingerprint($value));
        }

        if ($wasLoaded) {
            $this->load('meta');
        }

        return $written;
    }

    /**
     * Binds a remember token to the current password hash: an HMAC of the
     * hash keyed by the token, cut short, so the stored value reveals
     * nothing usable about the hash.
     */
    private function rememberFingerprint(#[\SensitiveParameter] string $token): string
    {
        if (! $this->passwordLoaded()) {
            throw new RuntimeException(sprintf(
                'The remember token of user %s was not saved: the user was loaded without user_pass.',
                (string) $this->getKey()
            ));
        }

        return substr(hash_hmac('sha256', $this->getAuthPassword(), $token), 0, self::REMEMBER_FINGERPRINT_LENGTH);
    }

    /**
     * Whether the user_pass column was loaded (a partial select leaves it out).
     */
    private function passwordLoaded(): bool
    {
        return is_string($this->attributes['user_pass'] ?? null);
    }

    private function stringMeta(string $key): ?string
    {
        $value = $this->getMeta($key);

        return is_scalar($value) ? (string) $value : null;
    }
}
