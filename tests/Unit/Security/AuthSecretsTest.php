<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Security;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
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

    /** Words that mark an operand as possibly holding a password, hash, token or other secret. */
    private const SECRET_WORDS = '/token|hash|pass|secret|digest|stored|remember|nonce|key|given|plain/i';

    /** String literals that name a hash format or its marker prefix: public, never secret. */
    private const FORMAT_LITERALS = [
        'auto', 'wp-bcrypt', 'bcrypt', 'phpass', 'argon2i', 'argon2id', 'md5',
        '$P$', '$H$', '$wp$', '$wp$2y$', '$argon2i$', '$argon2id$',
    ];

    /**
     * Class constants fixed in the source that hold format names, format
     * prefixes or credential field names: public, never secret.
     */
    private const PUBLIC_CONSTANTS = [
        // WordPressHasher: the "$wp$2y$" marker and the two format names.
        'self::WP_PREFIX', 'self::FORMAT_WP_BCRYPT', 'self::FORMAT_PHPASS',
        'WordPressHasher::FORMAT_WP_BCRYPT', 'WordPressHasher::FORMAT_PHPASS',
        // Phpass: the fixed length of a phpass hash.
        'self::HASH_LENGTH',
        // User: lists of hash format names.
        'self::PORTABLE_HASH_ALGOS', 'self::NEW_HASH_ALGOS', 'self::KEPT_HASH_ALGOS',
        // AuthUserProvider: lists of credential field names (email, username, ID).
        'self::EMAIL_KEYS', 'self::LOGIN_KEYS', 'self::ID_KEYS',
    ];

    /**
     * Findings that mention a secret word but compare no secret, by file,
     * written as "kind expression" without whitespace, each with its reason.
     */
    private const ALLOWED = [
        'WordPressHasher.php' => [
            // The algorithm name PHP reports for a hash, against a loop variable over two format names.
            "compare password_get_info(\$hashedValue)['algoName']===\$argon",
            // Prefix check: the needle is built from a loop variable over two format names.
            "prefix strpos(\$hashedValue,'\$'.\$argon.'\$')===0",
            // Prefix check: the needle is a loop variable over a literal list of format prefixes.
            'prefix strpos($hashedValue,$prefix)===0',
        ],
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

    /**
     * @return array<string, array{string}>
     */
    public static function leakyCode(): array
    {
        return [
            'identical' => ['$token === $stored'],
            'equal' => ['$stored == $given'],
            'not equal' => ['$plain != $other'],
            'integer outside strlen' => ['$key === 5'],
            'strcmp' => ['strcmp($hash, $other)'],
            'in_array' => ['in_array($token, $tokens, true)'],
            'array_search' => ['array_search($plain, $list)'],
            'str_starts_with' => ['str_starts_with($secret, $prefix)'],
            'strpos prefix' => ['strpos($hash, $needle) === 0'],
            'switch' => ['switch ($token) { default: }'],
            'match' => ['match ($digest) { default => 1 }'],
        ];
    }

    /**
     * @dataProvider leakyCode
     */
    #[DataProvider('leakyCode')]
    public function test_the_scan_catches_a_secret_comparison(string $code): void
    {
        $this->assertNotSame([], $this->findings('Example.php', '<?php '.$code.';'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function safeCode(): array
    {
        return [
            'null' => ['$token === null'],
            'empty string' => ["\$token === ''"],
            'format literal' => ["\$format === 'wp-bcrypt'"],
            'public constant' => ['$hash !== self::WP_PREFIX'],
            'strlen' => ['strlen($hash) !== 34'],
            'strpos with a literal prefix' => ["strpos(\$hash, '\$P\$') === 0"],
            'str_starts_with with a literal prefix' => ["str_starts_with(\$hash, '\$wp\$')"],
            'in_array over format names' => ['in_array($algo, self::KEPT_HASH_ALGOS, true)'],
            'hash_equals' => ['hash_equals($stored, $token)'],
            'no secret word' => ['$format === $other'],
        ];
    }

    /**
     * @dataProvider safeCode
     */
    #[DataProvider('safeCode')]
    public function test_the_scan_allows_comparisons_against_public_operands(string $code): void
    {
        $this->assertSame([], $this->findings('Example.php', '<?php '.$code.';'));
    }

    public function test_no_secret_is_compared_outside_constant_time(): void
    {
        $root = dirname(__DIR__, 3);
        $files = array_merge(
            glob($root.'/src/Laravel/Auth/*.php') ?: [],
            glob($root.'/src/Hashing/*.php') ?: [],
            [$root.'/src/Model/User.php']
        );

        $this->assertContains($root.'/src/Laravel/Auth/AuthUserProvider.php', $files);
        $this->assertContains($root.'/src/Laravel/Auth/ResetsPasswords.php', $files);
        $this->assertContains($root.'/src/Hashing/WordPressHasher.php', $files);

        $findings = [];

        foreach ($files as $file) {
            $findings = array_merge($findings, $this->findings(basename($file), (string) file_get_contents($file)));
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
     * Where a secret may be compared outside constant time: comparison
     * operators, prefix and membership checks, the strcmp family, switch and
     * match, unless the other side is public (see the lists above).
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

        $found = [];
        $operators = [T_IS_EQUAL, T_IS_NOT_EQUAL, T_IS_IDENTICAL, T_IS_NOT_IDENTICAL, T_SPACESHIP];
        $orderings = ['strcmp', 'strcasecmp', 'strncmp', 'strncasecmp', 'substr_compare', 'strnatcmp', 'strnatcasecmp'];
        $line = 0;

        foreach ($tokens as $i => [$type, $text, $tokenLine]) {
            $line = $tokenLine > 0 ? $tokenLine : $line;
            $finding = null;

            if (in_array($type, $operators, true)) {
                $finding = $this->comparisonFinding($tokens, $i);
            } elseif (in_array($type, [T_SWITCH, T_MATCH], true) && ($tokens[$i + 1][1] ?? null) === '(') {
                $subject = $this->operand($tokens, $i + 1, 1);
                $finding = $this->mentionsSecret($subject) ? strtolower($text).' '.$subject : null;
            } elseif ($this->isFunctionCall($tokens, $i)) {
                $name = strtolower(ltrim($text, '\\'));
                $arguments = $this->arguments($tokens, $i + 1);

                if (in_array($name, $orderings, true)) {
                    $finding = $this->mentionsSecret(implode(',', $arguments)) ? $name.' '.implode(',', $arguments) : null;
                } elseif (in_array($name, ['in_array', 'array_search'], true)) {
                    $finding = $this->checkFinding($name, $arguments[0] ?? '', $arguments[1] ?? '', $this->isPublicList($arguments[1] ?? ''));
                } elseif (in_array($name, ['str_starts_with', 'str_ends_with'], true)) {
                    $finding = $this->checkFinding($name, $arguments[0] ?? '', $arguments[1] ?? '', $this->isPublic($arguments[1] ?? ''));
                }
            }

            if ($finding !== null && ! in_array($finding, self::ALLOWED[$file] ?? [], true)) {
                $found[] = sprintf('%s:%d %s', $file, $line, $finding);
            }
        }

        return $found;
    }

    /**
     * @param  list<array{int|null, string, int}>  $tokens
     */
    private function comparisonFinding(array $tokens, int $at): ?string
    {
        $left = $this->operand($tokens, $at, -1);
        $right = $this->operand($tokens, $at, 1);
        $expression = $left.$tokens[$at][1].$right;

        if (! $this->mentionsSecret($left) && ! $this->mentionsSecret($right)) {
            return null;
        }

        if ($this->isPublic($left) || $this->isPublic($right)) {
            return null;
        }

        foreach ([[$left, $right], [$right, $left]] as [$call, $other]) {
            if (preg_match('/^-?\d+$/', $other) !== 1) {
                continue;
            }

            // A length is not the secret: strlen($hash) === 34.
            if (str_starts_with($call, 'strlen(')) {
                return null;
            }

            // A match count is not the subject: preg_match(self::SHAPE, $hash) === 1.
            if (str_starts_with($call, 'preg_match(')) {
                return null;
            }

            // A prefix check is public when its needle is: strpos($hash, '$P$') === 0.
            if (preg_match('/^strpos\((.*)\)$/s', $call, $match) === 1) {
                $parts = $this->splitArguments($match[1]);

                return $this->isPublic($parts[1] ?? '') ? null : 'prefix '.$expression;
            }
        }

        return 'compare '.$expression;
    }

    private function checkFinding(string $name, string $first, string $second, bool $public): ?string
    {
        if ($public || (! $this->mentionsSecret($first) && ! $this->mentionsSecret($second))) {
            return null;
        }

        return $name.' '.$first.','.$second;
    }

    /**
     * @param  list<array{int|null, string, int}>  $tokens
     */
    private function isFunctionCall(array $tokens, int $at): bool
    {
        if (! in_array($tokens[$at][0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) || ($tokens[$at + 1][1] ?? null) !== '(') {
            return false;
        }

        return ! in_array($tokens[$at - 1][0] ?? null, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true);
    }

    /**
     * The arguments of the call whose "(" is at $open, split at top-level commas.
     *
     * @param  list<array{int|null, string, int}>  $tokens
     * @return list<string>
     */
    private function arguments(array $tokens, int $open): array
    {
        $depth = 0;
        $parts = [];

        for ($i = $open + 1; isset($tokens[$i]); $i++) {
            $text = $tokens[$i][1];

            if (in_array($text, ['(', '['], true)) {
                $depth++;
            } elseif (in_array($text, [')', ']'], true)) {
                if ($depth === 0) {
                    break;
                }

                $depth--;
            }

            $parts[] = $text;
        }

        return $this->splitArguments(implode('', $parts));
    }

    /**
     * @return list<string>
     */
    private function splitArguments(string $list): array
    {
        $parts = [];
        $depth = 0;
        $current = '';

        foreach (token_get_all('<?php '.$list) as $token) {
            $text = is_array($token) ? $token[1] : $token;

            if (is_array($token) && in_array($token[0], [T_OPEN_TAG, T_WHITESPACE], true)) {
                continue;
            }

            if (in_array($text, ['(', '['], true)) {
                $depth++;
            } elseif (in_array($text, [')', ']'], true)) {
                $depth--;
            } elseif ($text === ',' && $depth === 0) {
                $parts[] = $current;
                $current = '';

                continue;
            }

            $current .= $text;
        }

        $parts[] = $current;

        return $parts;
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

    /**
     * Null, booleans, the empty string, a format literal or a public constant.
     */
    private function isPublic(string $operand): bool
    {
        if (preg_match('/^(null|true|false)$/i', $operand) === 1 || in_array($operand, self::PUBLIC_CONSTANTS, true)) {
            return true;
        }

        if (preg_match('/^([\'"])(.*)\1$/s', $operand, $match) === 1) {
            return $match[2] === '' || in_array($match[2], self::FORMAT_LITERALS, true);
        }

        return false;
    }

    /**
     * A public constant, or a literal array of public items.
     */
    private function isPublicList(string $operand): bool
    {
        if ($this->isPublic($operand)) {
            return true;
        }

        if (preg_match('/^\[(.*)\]$/s', $operand, $match) !== 1) {
            return false;
        }

        foreach ($this->splitArguments($match[1]) as $item) {
            if ($item !== '' && ! $this->isPublic($item)) {
                return false;
            }
        }

        return true;
    }
}
