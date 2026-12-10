<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Compat\Migration;

use Stallyons\PressBridge\Compat\CorcelAliases;
use Throwable;

/**
 * Finds the Corcel references in one file and rewrites the safe ones.
 *
 * PHP files are tokenized: class names in code, imports and doc comments
 * are rewritten through CorcelAliases::map(); strings and plain comments
 * are never changed. Blade views, composer.json and config/corcel.php are
 * only reported. The scanner never touches the filesystem.
 *
 * @internal
 */
final class CorcelReferenceScanner
{
    private const PROVIDER = 'corcel\\laravel\\corcelserviceprovider';

    private const PROVIDER_REASON = "delete this entry; PressBridge's provider is auto-discovered";

    /** A Corcel class name in free text (doc comments, Blade). */
    private const CLASS_NAME = '/(?<![A-Za-z0-9_\\\\])\\\\?Corcel(?:\\\\[A-Za-z_][A-Za-z0-9_]*)+/';

    /** A Corcel class name inside a PHP string, with single or doubled backslashes. */
    private const STRING_NAME = '/(?<![A-Za-z0-9_\\\\])(?:\\\\{1,2})?Corcel(?:\\\\{1,2}[A-Za-z_][A-Za-z0-9_]*)+/i';

    private const PACKAGES = ['jgrossi/corcel', 'corcel/acf', 'corcel/woocommerce'];

    /** @var array<int, int|string> */
    private array $ids = [];

    /** @var array<int, string> */
    private array $texts = [];

    /** @var array<int, int> */
    private array $lines = [];

    /** @var list<Finding> */
    private array $findings = [];

    private string $file = '';

    /**
     * Rewritten imports, so names that use them as a prefix can be checked:
     * lower-case alias => [Corcel name, PressBridge name].
     *
     * @var array<string, array{string, string}>
     */
    private array $imports = [];

    /**
     * Every class import in the file, so a rewrite that would import a name
     * twice can be held back.
     *
     * @var list<array{scope: int, alias: string, target: string, token: ?int, original: string, finding: ?int}>
     */
    private array $importRecords = [];

    /** The namespace block being read; imports are per block. */
    private int $scope = 0;

    /** Whether a non-Corcel import is aliased as Corcel in this block. */
    private bool $corcelShadowed = false;

    public function scan(string $contents, string $relativePath): FileScan
    {
        $path = str_replace('\\', '/', $relativePath);

        if ($path === 'config/corcel.php') {
            return new FileScan([new Finding(
                Finding::MANUAL,
                $relativePath,
                1,
                'config/corcel.php',
                null,
                'copy your values into config/pressbridge.php, then delete it',
            )]);
        }

        if ($path === 'composer.json') {
            return $this->scanComposer($contents, $relativePath);
        }

        if (substr($path, -10) === '.blade.php') {
            return $this->scanBlade($contents, $relativePath);
        }

        return $this->scanPhp($contents, $relativePath, $path === 'config/auth.php');
    }

    private function scanComposer(string $contents, string $file): FileScan
    {
        $json = json_decode($contents, true);

        if (! is_array($json)) {
            return new FileScan([], null, 'composer.json is not valid JSON');
        }

        $findings = [];

        foreach (['require', 'require-dev'] as $section) {
            if (! isset($json[$section]) || ! is_array($json[$section])) {
                continue;
            }

            foreach (array_keys($json[$section]) as $package) {
                $package = strtolower((string) $package);

                if (! in_array($package, self::PACKAGES, true)) {
                    continue;
                }

                $offset = stripos($contents, '"'.$package.'"');
                $line = $offset === false ? 1 : self::lineAt($contents, $offset);
                $findings[$line.' '.$package] = new Finding(Finding::MANUAL, $file, $line, $package, null, 'composer remove '.$package);
            }
        }

        ksort($findings, SORT_NATURAL);

        return new FileScan(array_values($findings));
    }

    private function scanBlade(string $contents, string $file): FileScan
    {
        preg_match_all(self::CLASS_NAME, $contents, $matches, PREG_OFFSET_CAPTURE);

        $findings = [];

        foreach ($matches[0] as [$found, $offset]) {
            $line = self::lineAt($contents, $offset);
            [$kind, $target, $reason] = $this->resolve(ltrim($found, '\\'));

            if ($kind === Finding::REWRITE) {
                $findings[] = new Finding(Finding::MANUAL, $file, $line, $found, self::keepSlash($found, (string) $target), 'Blade views are not rewritten; change it by hand');
            } else {
                $findings[] = new Finding(Finding::MANUAL, $file, $line, $found, null, $reason);
            }
        }

        return new FileScan($findings);
    }

    private function scanPhp(string $contents, string $file, bool $authConfig): FileScan
    {
        try {
            $tokens = token_get_all($contents, TOKEN_PARSE);
        } catch (Throwable $e) {
            return new FileScan([], null, 'does not parse: '.$e->getMessage().' on line '.$e->getLine());
        }

        $this->file = $file;
        $this->findings = [];
        $this->ids = [];
        $this->texts = [];
        $this->lines = [];
        $this->imports = [];
        $this->importRecords = [];
        $this->scope = 0;
        $this->corcelShadowed = false;

        $line = 1;
        foreach ($tokens as $token) {
            $text = is_array($token) ? $token[1] : $token;
            $this->ids[] = is_array($token) ? $token[0] : $token;
            $this->texts[] = $text;
            $this->lines[] = $line;
            $line += substr_count($text, "\n");
        }

        $classLike = [T_CLASS, T_INTERFACE, T_TRAIT];
        if (defined('T_ENUM')) {
            $classLike[] = constant('T_ENUM');
        }

        $namespace = '';
        /** @var list<string> $braces */
        $braces = [];
        $parens = 0;
        $pendingClass = null;
        $pendingNamespace = false;
        $prev = null;
        $prev2 = null;
        $count = count($this->ids);

        for ($i = 0; $i < $count; $i++) {
            $id = $this->ids[$i];

            if ($id === T_WHITESPACE || $id === T_COMMENT) {
                continue;
            }

            if ($id === T_DOC_COMMENT) {
                $this->docComment($i);

                continue;
            }

            if ($id === T_CONSTANT_ENCAPSED_STRING || $id === T_ENCAPSED_AND_WHITESPACE) {
                if ($authConfig && $this->isCorcelDriver($i, $prev, $prev2)) {
                    $quote = $this->texts[$i][0];
                    $this->texts[$i] = $quote.'pressbridge'.$quote;
                    $this->add(Finding::REWRITE, $i, 0, $quote.'corcel'.$quote, $this->texts[$i], 'auth driver renamed');
                } elseif ($authConfig && $this->isOtherCorcelWord($i, $prev, $prev2)) {
                    $quote = $this->texts[$i][0];
                    $this->add(Finding::MANUAL, $i, 0, $this->texts[$i], $quote.'pressbridge'.$quote, "if this is the auth driver, use 'pressbridge'; a value in .env is never read, so check it there too");
                } else {
                    $this->stringNotices($i);
                }
            } elseif ($id === T_NAMESPACE) {
                $next = $this->nextSignificant($i);
                $this->imports = [];
                $this->scope++;
                $this->corcelShadowed = false;

                if ($next < $count && ($this->ids[$next] === T_STRING || $this->ids[$next] === T_NAME_QUALIFIED)) {
                    $namespace = $this->texts[$next];
                    $i = $next;
                    $next = $this->nextSignificant($i);
                } elseif ($next < $count && $this->texts[$next] === '{') {
                    $namespace = '';
                }

                $pendingNamespace = $next < $count && $this->texts[$next] === '{';
            } elseif (in_array($id, $classLike, true)) {
                if ($prev === null || $this->ids[$prev] !== T_DOUBLE_COLON) {
                    $pendingClass = $parens;
                }
            } elseif ($id === '(') {
                $parens++;
            } elseif ($id === ')') {
                $parens--;
            } elseif ($id === '{' || $id === T_CURLY_OPEN || $id === T_DOLLAR_OPEN_CURLY_BRACES) {
                if ($pendingNamespace) {
                    $braces[] = 'namespace';
                    $pendingNamespace = false;
                } elseif ($pendingClass !== null && $pendingClass === $parens) {
                    $braces[] = 'class';
                    $pendingClass = null;
                } else {
                    $braces[] = 'other';
                }
            } elseif ($id === '}') {
                if (array_pop($braces) === 'namespace') {
                    $namespace = '';
                }
            } elseif ($id === T_USE) {
                $closure = $prev !== null && $this->texts[$prev] === ')';
                $top = $braces === [] ? 'namespace' : $braces[count($braces) - 1];

                // A trait use in a class body is an ordinary name and is
                // handled below, without an alias; a closure use has none.
                if (! $closure && $top === 'namespace') {
                    $i = $this->import($i);
                }
            } elseif ($id === T_NAME_FULLY_QUALIFIED || ($id === T_NAME_QUALIFIED && $namespace === '' && ! $this->corcelShadowed && self::isCorcel($this->texts[$i]))) {
                // With `use X as Corcel;`, Corcel\... is relative to X.
                $this->codeName($i);
            } elseif ($id === T_NAME_QUALIFIED) {
                // In a namespace, a qualified name such as Corcel\Model\Post
                // is relative to it, so it is not a Corcel class unless its
                // first segment is an imported Corcel name.
                $this->importedPrefix($i);
            }

            $prev2 = $prev;
            $prev = $i;
        }

        $this->holdBackDuplicateImports();

        $findings = $this->findings;
        $rewrites = array_filter($findings, static fn (Finding $f): bool => $f->kind() === Finding::REWRITE);

        if ($rewrites === []) {
            return new FileScan($findings);
        }

        $new = implode('', $this->texts);

        try {
            // Only parsing matters: it throws when the new content is not valid PHP.
            $tokens = token_get_all($new, TOKEN_PARSE);
        } catch (Throwable $e) {
            $findings = array_map(static fn (Finding $f): Finding => $f->kind() === Finding::REWRITE
                ? new Finding(Finding::MANUAL, $f->file(), $f->line(), $f->found(), $f->replacement(), 'the rewritten file would not parse; change it by hand')
                : $f, $findings);

            return new FileScan($findings, null, 'would not parse after the change: '.$e->getMessage());
        }

        return new FileScan($findings, $new);
    }

    private function codeName(int $i): void
    {
        $text = $this->texts[$i];
        $name = ltrim($text, '\\');

        if (! self::isCorcel($name)) {
            return;
        }

        [$kind, $target, $reason] = $this->resolve($name);

        if ($kind === Finding::REWRITE) {
            $this->texts[$i] = self::keepSlash($text, (string) $target);
            $this->add($kind, $i, 0, $text, $this->texts[$i], $reason);
        } else {
            $this->add($kind, $i, 0, $text, null, $reason);
        }
    }

    /**
     * Handles a top-level use statement and returns the index of its end.
     */
    private function import(int $use): int
    {
        $count = count($this->ids);
        $j = $this->nextSignificant($use);
        $classImport = true;

        if ($j < $count && ($this->ids[$j] === T_FUNCTION || $this->ids[$j] === T_CONST)) {
            $classImport = false;
            $j = $this->nextSignificant($j);
        }

        while ($j < $count && in_array($this->ids[$j], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)) {
            $name = $j;
            $k = $this->nextSignificant($name);

            if ($k < $count && $this->ids[$k] === T_NS_SEPARATOR) {
                [$members, $close] = $this->groupMembers($this->nextSignificant($k));
                $this->groupImport($name, $members, $close, $classImport);
                $k = $this->nextSignificant($close);
            } else {
                $alias = null;
                if ($k < $count && $this->ids[$k] === T_AS) {
                    $k = $this->nextSignificant($k);
                    $alias = $this->texts[$k] ?? null;
                    $k = $this->nextSignificant($k);
                }
                $this->singleImport($name, $alias, $classImport);
            }

            if ($k >= $count || $this->texts[$k] !== ',') {
                return $k;
            }

            $j = $this->nextSignificant($k);
        }

        return $j;
    }

    private function singleImport(int $i, ?string $alias, bool $classImport): void
    {
        $text = $this->texts[$i];
        $name = ltrim($text, '\\');
        $aliasKey = strtolower($alias ?? self::lastSegment($name));

        if (! self::isCorcel($name)) {
            if ($classImport) {
                $this->recordForeignImport($aliasKey, $name);
            }

            return;
        }

        if (! $classImport) {
            $this->add(Finding::MANUAL, $i, 0, $text, null, 'PressBridge has no function or constant with this name');

            return;
        }

        [$kind, $target, $reason] = strcasecmp($name, 'Corcel') === 0
            ? [Finding::MANUAL, null, self::namespaceReason()]
            : $this->resolve($name);

        if ($kind !== Finding::REWRITE) {
            $this->recordImport($aliasKey, $name);
            $this->add($kind, $i, 0, $text, null, $reason);

            return;
        }

        $target = (string) $target;
        $this->imports[$aliasKey] = [$name, $target];

        $new = self::keepSlash($text, $target);
        if ($alias === null && strcasecmp(self::lastSegment((string) $target), self::lastSegment($name)) !== 0) {
            $new .= ' as '.self::lastSegment($name);
        }

        $this->recordImport($aliasKey, $target, $i, $text);
        $this->texts[$i] = $new;
        $this->add(Finding::REWRITE, $i, 0, $text, $new, $reason);
    }

    /**
     * @return array{list<array{string, bool, ?string}>, int} the members (name,
     *                                                        whether a function or const import, alias) and the index of the closing brace
     */
    private function groupMembers(int $open): array
    {
        $count = count($this->ids);
        $members = [];
        $m = $this->nextSignificant($open);

        while ($m < $count && $this->texts[$m] !== '}') {
            $keyword = $this->ids[$m] === T_FUNCTION || $this->ids[$m] === T_CONST;
            if ($keyword) {
                $m = $this->nextSignificant($m);
            }

            $member = $this->texts[$m] ?? '';
            $alias = null;
            $m = $this->nextSignificant($m);

            if ($m < $count && $this->ids[$m] === T_AS) {
                $m = $this->nextSignificant($m);
                $alias = $this->texts[$m] ?? null;
                $m = $this->nextSignificant($m);
            }

            $members[] = [$member, $keyword, $alias];

            if ($m < $count && $this->texts[$m] === ',') {
                $m = $this->nextSignificant($m);
            }
        }

        return [$members, $m];
    }

    /**
     * @param  list<array{string, bool, ?string}>  $members
     */
    private function groupImport(int $i, array $members, int $close, bool $classImport): void
    {
        $text = $this->texts[$i];
        $prefix = ltrim($text, '\\');

        if (! self::isCorcel($prefix)) {
            foreach ($members as [$member, $keyword, $alias]) {
                if ($classImport && ! $keyword) {
                    $this->recordForeignImport(strtolower($alias ?? self::lastSegment($member)), $prefix.'\\'.$member);
                }
            }

            return;
        }

        $found = implode('', array_slice($this->texts, $i, $close - $i + 1));
        $newPrefix = null;
        $failure = null;
        $imports = [];

        foreach ($members as [$member, $keyword, $alias]) {
            $full = $prefix.'\\'.$member;

            if ($keyword || ! $classImport) {
                $failure = [$full, 'PressBridge has no function or constant with this name'];

                break;
            }

            [$kind, $target, $reason] = $this->resolve($full);

            if ($kind !== Finding::REWRITE) {
                $failure = [$full, $reason];

                break;
            }

            $target = (string) $target;
            $suffix = '\\'.$member;

            if (strlen($target) <= strlen($suffix) || strcasecmp(substr($target, -strlen($suffix)), $suffix) !== 0) {
                $failure = [$full, 'its PressBridge name is '.$target];

                break;
            }

            $candidate = substr($target, 0, -strlen($suffix));

            if ($newPrefix !== null && strcasecmp($candidate, $newPrefix) !== 0) {
                $failure = [$full, 'it moves to another namespace ('.$target.')'];

                break;
            }

            $newPrefix = $candidate;
            $imports[strtolower($alias ?? self::lastSegment($member))] = [$full, $target];
        }

        if ($failure !== null || $newPrefix === null) {
            $reason = $failure === null
                ? 'an empty group import'
                : 'split this group import and change it by hand; '.$failure[0].': '.$failure[1];
            $this->add(Finding::MANUAL, $i, 0, $found, null, $reason);

            foreach ($members as [$member, $keyword, $alias]) {
                if (! $keyword && $classImport) {
                    $this->recordImport(strtolower($alias ?? self::lastSegment($member)), $prefix.'\\'.$member);
                }
            }

            return;
        }

        $this->imports = array_merge($this->imports, $imports);
        foreach ($imports as $aliasKey => [, $target]) {
            $this->recordImport((string) $aliasKey, $target, $i, $text);
        }
        $this->texts[$i] = self::keepSlash($text, $newPrefix);
        $replacement = implode('', array_slice($this->texts, $i, $close - $i + 1));
        $this->add(Finding::REWRITE, $i, 0, $found, $replacement, 'maps to the PressBridge classes');
    }

    /**
     * A qualified name whose first segment is a rewritten Corcel import
     * (Model\Post after use Corcel\Model) still works only when the rest
     * of its path is the same in PressBridge.
     */
    private function importedPrefix(int $i): void
    {
        $text = $this->texts[$i];
        $first = strstr($text, '\\', true);

        if ($first === false || ! isset($this->imports[strtolower($first)])) {
            return;
        }

        [$corcel, $pressBridge] = $this->imports[strtolower($first)];
        $rest = substr($text, strlen($first));
        [$kind, $target, $reason] = $this->resolve($corcel.$rest);

        if ($kind === Finding::REWRITE && strcasecmp((string) $target, $pressBridge.$rest) === 0) {
            return;
        }

        if ($kind === Finding::REWRITE) {
            $this->add(Finding::MANUAL, $i, 0, $text, '\\'.$target, 'the PressBridge class is at another path; use its full name');
        } else {
            $this->add(Finding::MANUAL, $i, 0, $text, null, $reason);
        }
    }

    private function docComment(int $i): void
    {
        $this->texts[$i] = (string) preg_replace_callback(self::CLASS_NAME, function (array $match) use ($i): string {
            [$found, $offset] = $match[0];

            // Relative to a non-Corcel import aliased as Corcel.
            if ($this->corcelShadowed && $found[0] !== '\\') {
                return $found;
            }

            [$kind, $target, $reason] = $this->resolve(ltrim($found, '\\'));

            if ($kind === Finding::REWRITE) {
                $new = self::keepSlash($found, (string) $target);
                $this->add(Finding::REWRITE, $i, $offset, $found, $new, $reason);

                return $new;
            }

            if ($reason === self::PROVIDER_REASON) {
                $this->add(Finding::MANUAL, $i, $offset, $found, null, $reason);
            }

            return $found;
        }, $this->texts[$i], -1, $count, PREG_OFFSET_CAPTURE);
    }

    /**
     * A string naming a Corcel class is a notice only as an array key (a
     * morph-map key, which must keep matching stored rows); anywhere else,
     * such as a config value or a class_exists() argument, it stops working
     * once Corcel is removed, so it is changed by hand.
     */
    private function stringNotices(int $i): void
    {
        preg_match_all(self::STRING_NAME, $this->texts[$i], $matches, PREG_OFFSET_CAPTURE);

        $next = $this->nextSignificant($i);
        $key = $this->ids[$i] === T_CONSTANT_ENCAPSED_STRING
            && $next < count($this->ids) && $this->ids[$next] === T_DOUBLE_ARROW;

        foreach ($matches[0] as [$found, $offset]) {
            $name = (string) preg_replace('/\\\\+/', '\\', ltrim($found, '\\'));

            if (strtolower($name) === self::PROVIDER) {
                $this->add(Finding::MANUAL, $i, $offset, $found, null, self::PROVIDER_REASON);

                continue;
            }

            $target = CorcelAliases::map($name);

            if ($key) {
                $this->add(Finding::NOTICE, $i, $offset, $found, $target, 'a string, left as it is; if rows store this class name (a morph type), map it with Relation::morphMap()');

                continue;
            }

            $reason = $target === null
                ? self::unmappedReason($name).'; keep the string only if database rows store it'
                : 'use \\'.$target.'::class; keep the string only if database rows store it';

            $this->add(Finding::MANUAL, $i, $offset, $found, $target, $reason);
        }
    }

    /**
     * A 'corcel' string in config/auth.php other than 'driver' => 'corcel'
     * (for example env('AUTH_DRIVER', 'corcel')), leaving out array keys and
     * the values of other keys ('connection' => 'corcel').
     */
    private function isOtherCorcelWord(int $i, ?int $prev, ?int $prev2): bool
    {
        if (strtolower(trim($this->texts[$i], '\'"')) !== 'corcel' || $this->ids[$i] !== T_CONSTANT_ENCAPSED_STRING) {
            return false;
        }

        $next = $this->nextSignificant($i);
        if ($next < count($this->ids) && $this->ids[$next] === T_DOUBLE_ARROW) {
            return false;
        }

        return ! ($prev !== null && $this->ids[$prev] === T_DOUBLE_ARROW
            && $prev2 !== null && $this->ids[$prev2] === T_CONSTANT_ENCAPSED_STRING);
    }

    /**
     * Records a class import that is not a Corcel name; one aliased as
     * Corcel makes later Corcel\... names relative to it.
     */
    private function recordForeignImport(string $aliasKey, string $name): void
    {
        if ($aliasKey === 'corcel') {
            $this->corcelShadowed = true;
        }

        $this->recordImport($aliasKey, $name);
    }

    /**
     * @param  ?int  $token  the rewritten name token, for a rewritten import
     */
    private function recordImport(string $aliasKey, string $target, ?int $token = null, string $original = ''): void
    {
        $this->importRecords[] = [
            'scope' => $this->scope,
            'alias' => $aliasKey,
            'target' => strtolower(ltrim($target, '\\')),
            'token' => $token,
            'original' => $original,
            'finding' => $token === null ? null : count($this->findings),
        ];
    }

    /**
     * A rewritten import whose name another import in the same block
     * already uses is put back as it was and left to change by hand.
     */
    private function holdBackDuplicateImports(): void
    {
        $groups = [];
        $findings = $this->findings;
        foreach ($this->importRecords as $n => $record) {
            $groups[$record['scope'].' '.$record['alias']][] = $n;
        }

        foreach ($groups as $members) {
            if (count($members) < 2) {
                continue;
            }

            foreach ($members as $n) {
                $record = $this->importRecords[$n];

                if ($record['token'] === null || $record['finding'] === null) {
                    continue;
                }

                $same = false;
                foreach ($members as $other) {
                    $same = $same || ($other !== $n && $this->importRecords[$other]['target'] === $record['target']);
                }

                $this->texts[$record['token']] = $record['original'];
                $finding = $findings[$record['finding']];
                $findings[$record['finding']] = new Finding(
                    Finding::MANUAL,
                    $finding->file(),
                    $finding->line(),
                    $finding->found(),
                    null,
                    $same ? 'already imported; delete this line' : 'another import already uses the name '.$record['alias'].'; change it by hand',
                );
            }
        }

        $this->findings = array_values($findings);
    }

    private function isCorcelDriver(int $i, ?int $prev, ?int $prev2): bool
    {
        return in_array($this->texts[$i], ["'corcel'", '"corcel"'], true)
            && $prev !== null && $this->ids[$prev] === T_DOUBLE_ARROW
            && $prev2 !== null && in_array($this->texts[$prev2], ["'driver'", '"driver"'], true);
    }

    /**
     * @return array{string, ?string, string} the kind, the PressBridge class and the reason
     */
    private function resolve(string $name): array
    {
        if (strtolower($name) === self::PROVIDER) {
            return [Finding::MANUAL, null, self::PROVIDER_REASON];
        }

        $target = CorcelAliases::map($name);

        if ($target === null) {
            return [Finding::MANUAL, null, self::unmappedReason($name)];
        }

        return [Finding::REWRITE, $target, 'maps to the PressBridge class'];
    }

    private static function unmappedReason(string $name): string
    {
        $lower = strtolower($name);

        if (strncmp($lower, 'corcel\\acf\\', 11) === 0) {
            return 'PressBridge has no per-type ACF field classes; read values with $post->acf->... (custom types: Acf::registerType())';
        }

        if ($lower === 'corcel\\concerns\\customtimestamps' || $lower === 'corcel\\traits\\timestampstrait') {
            return 'PressBridge has no CustomTimestamps trait yet';
        }

        if ($lower === 'corcel\\woocommerce\\traits\\addressestrait' || $lower === 'corcel\\woocommerce\\traits\\hasrelationsthroughmeta') {
            return 'PressBridge has no '.self::lastSegment($name).' trait yet';
        }

        if (is_dir(dirname(__DIR__, 2).'/'.str_replace('\\', '/', substr($name, strlen('Corcel\\'))))) {
            return self::namespaceReason();
        }

        return 'PressBridge has no class with this name';
    }

    private static function namespaceReason(): string
    {
        return 'imports a namespace; import each class by its PressBridge name instead';
    }

    private function add(string $kind, int $token, int $offset, string $found, ?string $replacement, string $reason): void
    {
        $line = $this->lines[$token] + substr_count(substr($this->texts[$token], 0, $offset), "\n");
        $this->findings[] = new Finding($kind, $this->file, $line, $found, $replacement, $reason);
    }

    private function nextSignificant(int $i): int
    {
        $count = count($this->ids);

        for ($i++; $i < $count; $i++) {
            if (! in_array($this->ids[$i], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
                return $i;
            }
        }

        return $count;
    }

    private static function isCorcel(string $name): bool
    {
        return strncasecmp($name, 'Corcel\\', 7) === 0 || strcasecmp($name, 'Corcel') === 0;
    }

    private static function keepSlash(string $original, string $name): string
    {
        return ($original !== '' && $original[0] === '\\' ? '\\' : '').$name;
    }

    private static function lastSegment(string $name): string
    {
        $pos = strrpos($name, '\\');

        return $pos === false ? $name : substr($name, $pos + 1);
    }

    private static function lineAt(string $contents, int $offset): int
    {
        return substr_count(substr($contents, 0, $offset), "\n") + 1;
    }
}
