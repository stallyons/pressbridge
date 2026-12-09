<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Security;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use ReflectionMethod;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Laravel\Auth\AuthUserProvider;
use Stallyons\PressBridge\Laravel\Auth\ResetsPasswords;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Throwable;

/**
 * Secrets (passwords, hashes, tokens) are compared only in constant time and
 * never end up in an exception message.
 *
 * @group TC-079
 */
#[Group('TC-079')]
class AuthSecretsTest extends TestCase
{
    private const SENTINEL = 'S3cr3t-sentinel-value';

    /** Words that mark an operand as possibly holding a password, hash or token. */
    private const SECRET_WORDS = '/token|hash|pass/i';

    /**
     * Operands that can never hold a secret, so comparing against them is not
     * a timing leak.
     */
    private const NON_SECRET_OPERANDS = [
        // Null and booleans: presence checks.
        '/^(null|true|false)$/i',
        // The empty string: emptiness checks on a token or hash.
        "/^(''|\"\")$/",
        // Integer literals: positions, lengths and preg_match results.
        '/^-?\d+$/',
        // Class constants: fixed in the source (format names, prefixes, lengths).
        '/^(self|static|[A-Z]\w*)::[A-Z][A-Z0-9_]*$/',
    ];

    /** String literals that name a hash format or its marker prefix. */
    private const FORMAT_LITERALS = [
        'auto', 'wp-bcrypt', 'bcrypt', 'phpass', 'argon2i', 'argon2id', 'md5',
        '$P$', '$H$', '$wp$', '$wp$2y$',
    ];

    /**
     * Comparisons that mention a secret word but compare no secret, written
     * without whitespace, by file, each with the reason.
     */
    private const ALLOWED_COMPARISONS = [
        // The algorithm name PHP reports for a hash, against a loop variable over format names.
        'WordPressHasher.php' => ["password_get_info(\$hashedValue)['algoName']===\$argon"],
    ];

    /** The User methods that handle passwords, hashes or remember tokens. */
    private const USER_AUTH_METHODS = [
        'passwordHasher', 'passwordNeedsRehash', 'checkPassword', 'setPasswordAttribute', 'getPasswordAttribute',
        'setUserPassAttribute', 'getAuthIdentifierName', 'getAuthIdentifier', 'getAuthPasswordName', 'getAuthPassword',
        'getRememberTokenName', 'getRememberToken', 'setRememberToken', 'getRememberTokenAttribute',
        'setRememberTokenAttribute', 'getEmailForPasswordReset', 'sendPasswordResetNotification', 'isRefusedLogin',
        'finishSave', 'writeRememberToken',
    ];

    private ?Capsule $capsule = null;

    protected function tearDown(): void
    {
        $container = Container::getInstance();

        if ($container->bound('config')) {
            $container->forgetInstance('config');
            unset($container['config']);
        }

        User::flushEventListeners();
        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    public function test_the_scan_catches_a_plain_comparison_of_secrets(): void
    {
        $code = '<?php if ($token === $stored) {} if (strcmp($hash, $other) === 0) {} if ($stored == $passwordInput) {}';

        $this->assertCount(3, $this->findings('Example.php', $code));
    }

    public function test_the_scan_allows_comparisons_against_non_secret_operands(): void
    {
        $code = '<?php if ($token === null || $token === \'\' || strpos($hash, \'$P$\') === 0 || $hash !== self::WP_PREFIX) {}'
            .' $ok = hash_equals($stored, $token); if ($format === \'wp-bcrypt\') {} if (strlen($hash) !== 34) {}';

        $this->assertSame([], $this->findings('Example.php', $code));
    }

    public function test_no_secret_is_compared_with_an_operator_or_strcmp(): void
    {
        $root = dirname(__DIR__, 3);
        $files = array_merge(glob($root.'/src/Laravel/Auth/*.php') ?: [], glob($root.'/src/Hashing/*.php') ?: []);

        $this->assertContains($root.'/src/Laravel/Auth/AuthUserProvider.php', $files);
        $this->assertContains($root.'/src/Laravel/Auth/ResetsPasswords.php', $files);

        $findings = [];

        foreach ($files as $file) {
            $findings = array_merge($findings, $this->findings(basename($file), (string) file_get_contents($file)));
        }

        foreach (self::USER_AUTH_METHODS as $method) {
            $findings = array_merge($findings, $this->findings('User.php', '<?php '.$this->methodSource(User::class, $method)));
        }

        $this->assertSame([], $findings);
    }

    public function test_an_unknown_credential_key_does_not_reveal_its_value(): void
    {
        $this->connect();

        $this->assertNoSentinel(static function (): void {
            (new AuthUserProvider)->retrieveByCredentials(['email' => 'a@example.com', 'active' => self::SENTINEL, 'password' => self::SENTINEL]);
        });
    }

    public function test_a_non_scalar_lookup_value_is_not_revealed(): void
    {
        $this->connect();

        $this->assertNoSentinel(static function (): void {
            (new AuthUserProvider)->retrieveByCredentials(['email' => [self::SENTINEL], 'password' => self::SENTINEL]);
        });
    }

    public function test_a_model_that_is_not_a_user_is_not_revealed(): void
    {
        $this->assertNoSentinel(static function (): void {
            new AuthUserProvider(['model' => self::SENTINEL]);
        });
    }

    public function test_an_argon_hash_on_a_phpass_site_is_not_revealed(): void
    {
        $this->connect();
        $hash = '$argon2id$v=19$m=65536,t=4,p=1$S3cr3tSentinelSalt$S3cr3tSentinelDigestValue';
        $this->assertSame('argon2id', (new WordPressHasher)->info($hash)['algo']);

        $this->assertNoSentinel(static function () use ($hash): void {
            $user = new User;
            $user->password = $hash;
        }, ['S3cr3tSentinelSalt', 'S3cr3tSentinelDigestValue']);
    }

    public function test_a_reset_for_a_foreign_user_object_does_not_reveal_the_password(): void
    {
        $controller = new class
        {
            use ResetsPasswords;

            public function reset(mixed $user, string $password): void
            {
                $this->resetPassword($user, $password);
            }
        };

        $this->assertNoSentinel(static function () use ($controller): void {
            $controller->reset(new \stdClass, self::SENTINEL);
        });
    }

    public function test_a_failed_rehash_reveals_neither_the_password_nor_the_new_hash(): void
    {
        $capsule = $this->connect();
        $pdo = $capsule->getConnection('wordpress')->getPdo();
        $capsule->getConnection('wordpress')->table('users')->insert([
            'ID' => 1, 'user_login' => 'ada', 'user_pass' => (new WordPressHasher)->make(self::SENTINEL),
        ]);
        $pdo->exec("CREATE TRIGGER refuse_update BEFORE UPDATE ON wp_users BEGIN SELECT RAISE(ABORT, 'refused'); END");
        Container::getInstance()->instance('config', new Repository(['pressbridge' => ['auth' => ['wordpress_version' => '6.8']]]));

        $this->assertNoSentinel(static function (): void {
            (new AuthUserProvider)->rehashPasswordIfRequired(User::findOrFail(1), ['password' => self::SENTINEL], true);
        }, ['$wp$2y$', '$2y$']);
    }

    public function test_odd_credentials_never_throw_from_validate(): void
    {
        $this->connect()->getConnection('wordpress')->table('users')->insert([
            'ID' => 1, 'user_login' => 'ada', 'user_pass' => (new WordPressHasher)->make('right'),
        ]);
        $provider = new AuthUserProvider;
        $user = User::findOrFail(1);

        foreach ([null, [], ['x'], new \stdClass, 1.5, true, false, str_repeat('a', 5000), "\0", ''] as $password) {
            $this->assertFalse($provider->validateCredentials($user, ['password' => $password]));
        }

        $this->assertFalse($provider->validateCredentials($user, []));
        $this->assertFalse($provider->validateCredentials(new User, ['password' => 'right']));
    }

    private function connect(): Capsule
    {
        HashFormat::flush();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());

        return $this->capsule;
    }

    /**
     * @param  list<string>  $alsoSecret
     */
    private function assertNoSentinel(callable $action, array $alsoSecret = []): void
    {
        $thrown = null;

        try {
            $action();
        } catch (Throwable $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'The action was expected to throw.');

        for ($e = $thrown; $e !== null; $e = $e->getPrevious()) {
            foreach (array_merge([self::SENTINEL], $alsoSecret) as $secret) {
                $this->assertStringNotContainsString($secret, $e->getMessage(), get_class($e).' reveals a secret.');
            }
        }
    }

    /**
     * @param  class-string  $class
     */
    private function methodSource(string $class, string $method): string
    {
        $reflection = new ReflectionMethod($class, $method);
        $lines = file((string) $reflection->getFileName());
        $this->assertIsArray($lines);

        return implode('', array_slice($lines, (int) $reflection->getStartLine() - 1, (int) $reflection->getEndLine() - (int) $reflection->getStartLine() + 1));
    }

    /**
     * Comparisons (==, ===, !=, !==, <>, <=>, strcmp and friends) where a side
     * mentions a secret word and neither side is a non-secret operand.
     *
     * @return list<string>
     */
    private function findings(string $file, string $code): array
    {
        $tokens = [];

        foreach (token_get_all($code) as $token) {
            if (is_array($token) && in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG], true)) {
                continue;
            }

            $tokens[] = is_array($token) ? [$token[0], $token[1], $token[2]] : [null, $token, 0];
        }

        $findings = [];
        $operators = [T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_SPACESHIP];
        $functions = ['strcmp', 'strcasecmp', 'strncmp', 'strncasecmp', 'substr_compare', 'strnatcmp', 'strnatcasecmp'];

        foreach ($tokens as $i => [$type, $text, $line]) {
            if (in_array($type, $operators, true)) {
                $left = $this->operand($tokens, $i, -1);
                $right = $this->operand($tokens, $i, 1);

                if (! $this->mentionsSecret($left) && ! $this->mentionsSecret($right)) {
                    continue;
                }

                if ($this->isNonSecret($left) || $this->isNonSecret($right)) {
                    continue;
                }

                $expression = $left.$text.$right;

                if (in_array($expression, self::ALLOWED_COMPARISONS[$file] ?? [], true)) {
                    continue;
                }

                $findings[] = sprintf('%s:%d %s', $file, $line, $expression);
            } elseif ($type === T_STRING && in_array(strtolower($text), $functions, true)
                && ($tokens[$i + 1][1] ?? null) === '(' && ! in_array($tokens[$i - 1][0] ?? null, [T_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true)) {
                $arguments = $this->operand($tokens, $i + 1, 1);

                if ($this->mentionsSecret($arguments)) {
                    $findings[] = sprintf('%s:%d %s(%s', $file, $line, $text, $arguments);
                }
            }
        }

        return $findings;
    }

    /**
     * The operand next to the token at $at, going left ($step -1) or right
     * ($step 1), up to the nearest delimiter at the same bracket depth.
     *
     * @param  list<array{int|null, string, int}>  $tokens
     */
    private function operand(array $tokens, int $at, int $step): string
    {
        $stops = [';', ',', '{', '}', '=', '?', ':', '&&', '||', '??'];
        $stopTypes = [
            T_BOOLEAN_AND, T_BOOLEAN_OR, T_LOGICAL_AND, T_LOGICAL_OR, T_LOGICAL_XOR, T_RETURN, T_DOUBLE_ARROW, T_COALESCE,
            T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_SPACESHIP, T_ECHO, T_PLUS_EQUAL,
            T_MINUS_EQUAL, T_CONCAT_EQUAL, T_COALESCE_EQUAL,
        ];
        $open = $step < 0 ? [')', ']'] : ['(', '['];
        $close = $step < 0 ? ['(', '['] : [')', ']'];
        $depth = 0;
        $parts = [];

        for ($i = $at + $step; isset($tokens[$i]); $i += $step) {
            [$type, $text] = $tokens[$i];

            if (in_array($text, $open, true)) {
                $depth++;
            } elseif (in_array($text, $close, true)) {
                if ($depth === 0) {
                    break;
                }

                $depth--;
            } elseif ($depth === 0 && (in_array($text, $stops, true) || in_array($type, $stopTypes, true))) {
                break;
            }

            $parts[] = $text;
        }

        if ($step < 0) {
            $parts = array_reverse($parts);
        }

        return implode('', $parts);
    }

    private function mentionsSecret(string $operand): bool
    {
        return preg_match(self::SECRET_WORDS, $operand) === 1;
    }

    private function isNonSecret(string $operand): bool
    {
        foreach (self::NON_SECRET_OPERANDS as $pattern) {
            if (preg_match($pattern, $operand) === 1) {
                return true;
            }
        }

        if (preg_match('/^([\'"])(.*)\1$/s', $operand, $match) === 1) {
            return in_array($match[2], self::FORMAT_LITERALS, true);
        }

        return false;
    }
}
