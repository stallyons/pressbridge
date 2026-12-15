---
title: Users and authentication
description: Read users, roles and capabilities, check WordPress passwords, log WordPress users in to Laravel and accept application passwords.
---

# Users and authentication

[Back to the docs index](../index.md)

Users, roles and capabilities, WordPress passwords, Laravel logins and application passwords.

## Users

```php
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;

$user = User::find(1);
$user->login;                                   // user_login (also: email, slug, url, created_at)
$user->first_name;                              // usermeta (also: nickname, last_name, description)
$user->avatar;                                  // https://secure.gravatar.com/avatar/<md5 of the email>?d=mm
$user->posts;                                   // every post the user wrote (post_author), of any post type
$user->meta;                                    // usermeta; saveMeta(), createMeta() and deleteMeta() work as on posts
Post::find(1)->author;                          // the post's User

User::withMeta()->get()->toArray();             // login, email, slug, url, nickname, first_name, last_name,
                                                // description, avatar and created_at are appended
```

- `user_pass` and `user_activation_key` are hidden from `toArray()` and JSON. They can still be read as attributes.
- The meta aliases (`nickname`, `first_name`, `last_name`, `description`) read `null` when the stored value is not a string or number.
- Meta is not eager-loaded on its own. Use `User::withMeta()` (or `with('meta')`) for lists, as for posts, so that the appended meta aliases don't run one query per user.

### Roles and capabilities

```php
$user->roles();                                 // ['editor', 'author'], in the order WordPress stored them
$user->hasRole('editor');                       // true
$user->hasRole('author', 'contributor');        // true when the user holds any of them
$user->hasCapability('edit_others_posts');      // true
$user->capabilities();                          // ['read' => true, 'edit_posts' => true, ..., 'editor' => true]
$user->roleDefinitions();                       // every role defined on the site, custom roles included

User::role('editor')->get();                    // users holding the role
User::role(['editor', 'author'])->count();      // users holding either

$user->assignRole('author');                    // returns the user
$user->removeRole('editor')->assignRole('contributor');
```

- These methods come from the `HasRoles` trait, which `User` uses; a model of your own on the users table can use it too.
- Roles come from the site's `<prefix>user_roles` option, and the user's roles and own capabilities from the `<prefix>capabilities` usermeta row, as WordPress stores them. Custom roles work the same way as the built-in ones.
- `capabilities()` merges, in this order: the capabilities of each role held (a later role overrides an earlier one), then the user's own entries, which override the roles. A role the user holds is a capability too, so `hasCapability('editor')` is true for an editor. An entry stored as `false` denies the capability even when a role grants it.
- `roles()` and `hasRole()` list only roles that are still defined. A role that was deleted from the site is left out, but its name still counts as one of the user's own entries in `capabilities()`.
- `assignRole()` adds the role after the entries already stored, and `removeRole()` takes it out. Both leave the user's other entries as they are, and both rewrite `<prefix>user_level` from the highest `level_N` capability the user is granted (`0` with none), so the rows match the ones WordPress writes. That counts the roles held and the user's own entries, merged as in `capabilities()`: an own `level_8` counts, and an own `level_9` stored as `false` cancels a role's `level_9`. Each call runs in one transaction on the user's connection and table prefix and locks the user's capabilities rows first. When a user has several capabilities rows, the one with the lowest `umeta_id` is read and written, as WordPress reads it. A user without one gets a new row when a role is assigned; a removal inserts none.
- Assigning a role the user already holds, or removing one they don't hold, leaves the capabilities row as it is. `user_level` is still rewritten from the roles held.
- `assignRole()` throws an `InvalidArgumentException` for a role that is not defined on the site. `removeRole()` also takes a role whose definition was deleted from the site, so stale roles can be cleaned up.
- Both throw a `LogicException` for a user that is not saved, and a `RuntimeException` when a meta row cannot be saved (an observer cancelled the save, for example). The transaction is then rolled back and nothing is written.

**Limits.** PressBridge reads the database and never runs WordPress, so:
- Only primitive capabilities are answered (`edit_posts`, `manage_options`, ...). Meta capabilities that WordPress works out for one object, such as `edit_post` for post 12, are not.
- Plugin filters that change capabilities at run time are not applied; only what is stored counts.
- `do_not_allow` is always denied. Capabilities that WordPress grants only when its own configuration allows them (`wp-config.php` constants such as `DISALLOW_FILE_EDIT`, `DISALLOW_FILE_MODS` and `DISALLOW_UNFILTERED_HTML`, and server checks) are denied too, even when a role grants them: `unfiltered_upload`, `unfiltered_html`, `edit_files`, `edit_plugins`, `edit_themes`, `install_plugins`, `install_themes`, `update_plugins`, `update_themes`, `delete_plugins`, `delete_themes`, `update_core`, `install_languages` and `update_languages`. If your site allows some of them, list them in `config/pressbridge.php` under `capabilities.allow` (for example `['unfiltered_html']`); a listed capability then follows the stored grants. Without Laravel's config the list is empty.
- On a multisite database (one where the network's `<base prefix>blogs` table exists, the base prefix being the site prefix without its trailing `<number>_`), `edit_users`, `delete_users`, `create_users`, `unfiltered_html`, `install_plugins`, `delete_plugins`, `edit_plugins`, `install_themes`, `delete_themes`, `edit_themes`, `update_plugins`, `update_themes` and `update_core` are denied, even when listed in `capabilities.allow`: WordPress keeps them for network super admins.
- Super admins of a multisite network are not recognised as such: they get only the capabilities stored for them.
- The capabilities key and the `user_roles` option use the model's table prefix, which is right for a single site. On a multisite network the users tables use the network's base prefix while capabilities use each site's prefix.
- The `role()` scope is case-sensitive, as WordPress role names are: `role('Editor')` does not match `editor`.
- A stored entry that is a non-empty string or a non-zero number (such as `"1"`) counts as a grant; arrays, objects and `null` deny. On any doubt, such as a missing or malformed option or row, the answer is "no".
- With a missing or malformed `user_roles` option no roles are defined: role capabilities are denied, only the user's own entries count, and `assignRole()` throws.

## Passwords

`WordPressHasher::check()` verifies every format a WordPress database can hold: WordPress 6.8+ `$wp$2y$` bcrypt, plain bcrypt, Argon2, phpass (`$P$`, `$H$`) and MD5.

```php
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Services\PasswordService;

$hasher = new WordPressHasher();                                    // writes phpass: every WordPress version accepts it
$hasher = new WordPressHasher(WordPressHasher::FORMAT_WP_BCRYPT);   // writes `$wp$2y$`, for sites on WordPress 6.8+

$hash = $hasher->make('secret');
$hasher->check('secret', $hash);   // true
$hasher->needsRehash($hash);       // true when the hash is not in the format this hasher writes

$service = new PasswordService();  // the Corcel-style helper; without a hasher, makeHash() follows `auto`
$hash = $service->makeHash('secret');
$service->check('secret', $hash);
```

Which format a `User` writes is chosen for you (`pressbridge.auth.hash_format`, default `auto`). A `$wp$2y$` hash locks users out of WordPress before 6.8, so `auto` picks it only when the site is known to run 6.8 or later. In order:

1. `hash_format` set to `phpass` or `wp-bcrypt`: that format.
2. `wordpress_version` (a string such as `'6.8'`, never a number: `6.10` would read as `6.1`) of 6.8 or later: `wp-bcrypt`; an earlier version: `phpass`.
3. Any `$wp$` hash in the users table: `wp-bcrypt`.
4. Otherwise `phpass`.

Step 3 is remembered, in the PHP process and in your app's cache store when one is bound (the default `Cache` store in Laravel), so the users table isn't scanned on every request, PHP-FPM included. A site found holding a `$wp$` hash stays `wp-bcrypt` (for a day in the cache store, for the worker's life in the process). A site found without one is checked again after 5 minutes at the latest. If the cache store fails, PressBridge carries on with what the process remembers. After upgrading a site to 6.8, set `wordpress_version` to have the change apply at once, or call `HashFormat::forget(new User)` (`Stallyons\PressBridge\Hashing\HashFormat`) to clear the remembered answer.

```php
// config/pressbridge.php
'auth' => [
    'hash_format' => 'auto',           // 'auto', 'wp-bcrypt' or 'phpass'
    'wordpress_version' => '6.8',      // optional, as a string
],
```

```php
$user = User::create(['user_login' => 'jane', 'user_email' => 'jane@example.com', 'password' => 'secret']); // hashed
$user->password = 'new-secret';           // plaintext is hashed; a hash WordPress can read is kept
$user->user_pass = $existingHash;         // for imports: a hash this site's WordPress can read is kept as it is
$user->checkPassword('secret');           // true or false, any WordPress format
$user->passwordNeedsRehash();             // true when the stored hash is not in this site's format
```

Pass user input through `password`, which hashes plaintext and keeps a hash WordPress can read (bcrypt and phpass always; `$wp$2y$` and Argon2 only on WordPress 6.8+ sites, otherwise an `InvalidArgumentException`); `user_pass` is not mass assignable and is meant for importing existing hashes. It follows the same rule: bcrypt and phpass hashes are always kept, but importing `$wp$2y$` or Argon2 hashes needs `pressbridge.auth.wordpress_version` set to `'6.8'` or later, or a site already detected as 6.8+ (a `$wp$` hash in its users table); otherwise the assignment throws an `InvalidArgumentException`, so a hash an older WordPress can't read never reaches its users table. An invalid `hash_format` throws an `InvalidArgumentException`. A site downgraded below 6.8, or restored from an older backup, keeps `$wp$` rows that hold `auto` on wp-bcrypt: set `wordpress_version` or `hash_format` to `phpass` there.

WordPress 6.8 and later upgrade phpass hashes to `$wp$2y$` at the user's next login.

- `make()` trims surrounding whitespace, as WordPress does. `check()` does not, so pass what the user typed after trimming it yourself if you want the same behaviour.
- Passwords are limited to 4,096 bytes: `make()` throws an `InvalidArgumentException`, and `check()` returns `false` for a longer value in every format.
- The `$options` argument of `make()` is ignored. The bcrypt cost is PHP's default, as in WordPress.
- Two formats are also available on their own, in `Stallyons\PressBridge\Hashing`, each with static `hash()` and `check()` methods: `Phpass` for portable phpass (`$P$`, `$H$`), and `FastHash` for the `$generic$` hash WordPress 6.8+ uses for application passwords (meant for long random secrets, never for passwords people choose; it needs sodium, see below).

## Laravel Hash driver

In Laravel, the service provider adds a `wordpress` driver to the `Hash` facade. It is a `WordPressHasher`: it checks every WordPress format, and `make()` writes the format a `User` writes, chosen by `pressbridge.auth.hash_format` as described in [Passwords](#passwords):

```php
use Illuminate\Support\Facades\Hash;

$hash = Hash::driver('wordpress')->make('secret');      // $wp$2y$ or phpass, as for a User
Hash::driver('wordpress')->check('secret', $wpHash);    // any WordPress format
Hash::driver('wordpress')->needsRehash($wpHash);        // see below
Hash::driver('wordpress')->info($wpHash);               // ['algo' => 'wp-bcrypt', ...]
```

- `needsRehash()` depends on the format the driver writes. Writing `$wp$2y$`, it is true for any hash that is not `$wp$2y$` at the current bcrypt cost. Writing phpass, it is false for every format WordPress 6.8 reads (phpass, `$wp$2y$`, bcrypt, Argon2) and true only for MD5 and unrecognised values, so it never downgrades a stronger hash.
- With `auto`, the format is chosen the first time the driver is used in a PHP process and kept for the rest of it, as Laravel keeps each driver. If the users table can't be read at that moment, the driver writes phpass, which every WordPress version reads, and logs a warning naming the exception class and code (not its message); `check()` never needs the table. An invalid `hash_format` throws an `InvalidArgumentException`.
- Your app's default driver (`hashing.driver`) is not changed, so `Hash::make()` keeps hashing your Laravel users with bcrypt or Argon2. Outside Laravel, use `WordPressHasher` directly as shown above.
- Don't make `wordpress` your app's default driver if your models use the `hashed` cast. That cast asks the default driver whether a value is already a hash (`Hash::isHashed()`, which reads `info()`), and `wordpress` reads any 32-character hexadecimal string as an MD5 hash, so such a plaintext password would be stored unhashed. Call `Hash::driver('wordpress')` where you need it instead.

## Logging in Laravel users

Point an auth provider at the PressBridge driver (`corcel` is accepted too when `pressbridge.compat.corcel_aliases` is on):

```php
// config/auth.php
'providers' => [
    'users' => [
        'driver' => 'pressbridge',
        'model'  => Stallyons\PressBridge\Model\User::class,   // or a subclass
    ],
],
```

```php
Auth::attempt(['email' => 'jane@example.com', 'password' => 'secret']);        // any WordPress hash format
Auth::attempt(['username' => 'jane', 'password' => 'secret'], $remember);      // login name, or the email as a fallback
```

- The `pressbridge` driver is `AuthUserProvider` (`Stallyons\PressBridge\Laravel\Auth\AuthUserProvider`). It takes the provider's config array, so `new AuthUserProvider(['model' => User::class])` works outside `config/auth.php` too.
- Credential keys: `email` / `user_email`, `username` / `login` / `user_login`, `ID` / `id`, and a closure. Any other key throws an `InvalidArgumentException` (it is not silently dropped, so an `'active' => 1` constraint can't go missing).
- Remember-me tokens are stored in the usermeta row `pressbridge_remember_token`, because the WordPress users table has no `remember_token` column. The users row is never touched.
- Each remember-me token is bound to the user's password hash. When the password changes, in Laravel or in WordPress, the token stops working and the user logs in again, as after a Laravel password reset. Two consequences:
  - With `rehash_on_login` on, the login that upgrades a user's hash also signs that user out of remember-me on their other devices (once per upgrade).
  - Set `password` before `remember_token` in one `forceFill()` (Breeze's reset callback already does). The other way round, the token is bound to the old hash and doesn't work until the next login.
- A user loaded without `user_pass` (a partial `select()`) has no usable token: reading it gives `null`, and setting one throws a `RuntimeException`.
- Users that a multisite network marked as spam or deleted are refused, as WordPress refuses them, including on later requests.
- Set `pressbridge.auth.rehash_on_login` to `true` to move a user's old hash to the site's format after a successful login. It works on every Laravel version and only this switch matters (Laravel's `hashing.rehash_on_login` is not needed); it defaults to `false` because the users table belongs to WordPress.
- On a WordPress 6.8+ site whose users still hold older hashes, a failed login can take a different time for "no such user" than for "wrong password" for those users. Turning on `rehash_on_login` moves them to the new format as they log in.
- A failed login for an unknown user never scans the users table. It checks the password against a fixed dummy hash: `$wp$2y$` when the site is known to run 6.8+ (from `wordpress_version`, `hash_format` or a remembered answer), phpass otherwise. On a 6.8+ site, set `wordpress_version` so that every miss costs what a wrong password does.

**Password resets.** Laravel's password broker, Breeze and Fortify work as they are. `Hash::make()` output is kept when WordPress can read it (bcrypt on every version; Argon2 only when the site is known to run WordPress 6.8+: a `$wp$` hash exists in the users table, or `wordpress_version` is set, otherwise an `InvalidArgumentException`), and a pending WordPress reset key is cleared. The broker still finds spam and deleted users, so they can receive reset links and a Breeze-style callback can reset their password, but they still can't log in. To use PressBridge's own `resetPassword()` in a Laravel reset controller, which stores the password in the site's format, use the trait next to Laravel's:

```php
use Illuminate\Foundation\Auth\ResetsPasswords;
use Stallyons\PressBridge\Laravel\Auth\ResetsPasswords as PressBridgeResetsPasswords;

class ResetPasswordController extends Controller
{
    use ResetsPasswords, PressBridgeResetsPasswords {
        PressBridgeResetsPasswords::resetPassword insteadof ResetsPasswords;
    }
}
```

The trait does not define `guard()`, so it does not collide with Laravel's. It refuses users marked as spam or deleted.

## API access with application passwords

WordPress (5.6+) lets each user create application passwords for API clients (Users → Profile → Application Passwords). The `pressbridge-app-password` guard accepts the same credentials over HTTP Basic, so one key works for the WordPress REST API and for your Laravel API. It is stateless: no session and no cookie, every request sends its credentials.

```php
// config/auth.php
'guards' => [
    'api' => [
        'driver'   => 'pressbridge-app-password',
        'provider' => 'users',              // a provider with the 'pressbridge' driver (see above)
    ],
],
```

```php
// routes/api.php
Route::middleware('auth:api')->get('/me', function (Request $request) {
    return [
        'user' => $request->user()->user_login,
        'app'  => Auth::guard('api')->applicationPassword()['name'],   // the item used, never its hash
    ];
});
```

```bash
curl -u editor1:'abcd efgh ijkl mnop qrst uvwx' -H 'Accept: application/json' https://example.com/api/me
```

- `Auth::guard('api')` returns an `ApplicationPasswordGuard` (`Stallyons\PressBridge\Laravel\Auth\ApplicationPasswordGuard`).
- The user name is the login name, or the email address.
- Paste the password as WordPress shows it: the spaces (and any other character outside A-Z, a-z and 0-9) are ignored.
- Only application passwords are accepted. The user's account password is refused, as WordPress's REST API refuses it.
- Users that a multisite network marked as spam or deleted are refused.
- `applicationPassword()` returns the matched item (`uuid`, `app_id`, `name`, `created`, `last_used`, `last_ip`); `$user->applicationPasswords()` lists all of a user's items, also without hashes. Outside Laravel, `$user->checkApplicationPassword($plain)` does the same check.
- WordPress 6.8 and later store application passwords as `$generic$` hashes, which need `ext-sodium` or `paragonie/sodium_compat` (`composer require paragonie/sodium_compat`). Without either, those passwords are refused; the phpass hashes of older sites work regardless.
- Failed requests get a 401 from Laravel's `auth` middleware when the client asks for JSON (`Accept: application/json`). Without that header Laravel redirects guests to the `login` route, or fails with "Route [login] not defined" when the app has none; the setup below answers those clients with a 401 too.
- `validate(['username' => ..., 'password' => ...])` checks credentials without logging anyone in. It takes the credentials as given, not from the request, so `require_https` (below) doesn't apply to it: check `$request->isSecure()` yourself if you pass it request input.
- Plain HTTP requests are refused: Basic credentials travel in the clear, so the guard finds no user unless the request is HTTPS. WordPress makes the same exception for local sites only, and so does the guard: it accepts HTTP when the app environment is `local`, or when `pressbridge.auth.application_passwords.require_https` is `false`. Behind a proxy or load balancer that ends TLS, configure Laravel's `TrustProxies` middleware (trusted proxies and the `X-Forwarded-Proto` header) so `$request->isSecure()` reports HTTPS correctly. Otherwise every request is refused.
  - Trust only your own proxies. Trusting every proxy (`'*'`) on an app that clients can also reach directly lets any client send `X-Forwarded-Proto: https` over plain HTTP and pass the check.
  - `APP_ENV=local` turns the check off. Never run production with it.
- A password longer than 64 characters, counted after every character outside A-Z, a-z and 0-9 is removed, is refused before the user lookup and before any stored application password is checked. The guard still does the work of an unknown user (one usermeta read and one fast dummy hash), so the refusal takes about as long as a miss. WordPress's are 24 characters.

To record when and from where each password was last used, as WordPress shows it on the profile screen, turn on recording. It writes `last_used` and `last_ip` at most once a day per password, and never overwrites an item WordPress added or revoked in the meantime:

```php
// config/pressbridge.php
'auth' => [
    'application_passwords' => [
        'update_last_used' => true,   // default false: it writes to the WordPress usermeta table
        'require_https' => true,      // default true: plain HTTP is refused outside the local environment
    ],
],
```

**401 responses for every client.** On Laravel 11 and later, tell `bootstrap/app.php` that API routes have no login page to redirect to and always answer in JSON. The `render` callback adds the `WWW-Authenticate` header that clients waiting for an HTTP Basic challenge need:

```php
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

->withMiddleware(function (Middleware $middleware) {
    $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('login'));
})
->withExceptions(function (Exceptions $exceptions) {
    $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

    $exceptions->render(function (AuthenticationException $e, Request $request) {
        if (in_array('api', $e->guards(), true)) {
            return response()->json(['message' => $e->getMessage()], 401, ['WWW-Authenticate' => 'Basic realm="API"']);
        }
    });
})
```

On Laravel 9 and 10, return `null` for `api/*` requests from `redirectTo()` in `App\Http\Middleware\Authenticate`, and register the same callback with `$this->renderable(...)` in `App\Exceptions\Handler::register()`.

**Timing and throttling.** For an unknown user name the guard does work similar to a wrong password for a real user: a user lookup, an application password read and one fast hash. Small differences remain. For example, checking the phpass application passwords of sites before WordPress 6.8 takes longer, and a user with several application passwords takes longer than one with a single password. WordPress login names are often public anyway (author archives, the REST API's users endpoint), so limit failed attempts with Laravel's `throttle` middleware:

```php
Route::middleware(['throttle:60,1', 'auth:api'])->group(function () { /* ... */ });
```
