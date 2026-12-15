<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Docs;

use PHPUnit\Framework\Attributes\Group;
use ReflectionClass;
use ReflectionMethod;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The public API is documented: every class and interface outside the
 * internal ones has a docblock, so has every public method it declares, and
 * the class is named in the user docs.
 */
class DocCoverageTest extends TestCase
{
    /**
     * Public classes that need no mention in the docs. Each entry says why.
     *
     * @var list<class-string>
     */
    private const ALLOWLIST = [];

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_every_src_file_declares_its_psr4_class(): void
    {
        $unmapped = [];
        foreach (self::srcFiles() as $relative => $name) {
            if (! self::declared($name)) {
                $unmapped[] = 'src/'.$relative;
            }
        }

        $this->assertSame([], $unmapped, "Files under src/ without a class, interface or trait of their PSR-4 name:\n".implode("\n", $unmapped));
    }

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_every_public_class_has_a_docblock(): void
    {
        $missing = [];
        foreach (self::publicClasses() as $class) {
            if (trim((string) $class->getDocComment()) === '') {
                $missing[] = $class->getName();
            }
        }

        $this->assertSame([], $missing, "Classes without a docblock:\n".implode("\n", $missing));
    }

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_every_public_method_declared_in_a_public_class_has_a_docblock(): void
    {
        $missing = [];
        foreach (self::publicClasses() as $class) {
            foreach ($class->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                if (! self::declaredIn($method, $class) || self::skippedMagic($method)) {
                    continue;
                }

                if (trim((string) $method->getDocComment()) === '') {
                    $missing[] = $class->getName().'::'.$method->getName().'()';
                }
            }
        }

        $this->assertSame([], $missing, count($missing)." public methods without a docblock:\n".implode("\n", $missing));
    }

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_every_public_class_is_named_in_the_docs(): void
    {
        $docs = '';
        foreach (self::docFiles() as $file) {
            $docs .= (string) file_get_contents($file)."\n";
        }

        $missing = [];
        foreach (self::publicClasses() as $class) {
            if (in_array($class->getName(), self::ALLOWLIST, true)) {
                continue;
            }

            $named = strpos($docs, '`'.$class->getShortName().'`') !== false
                || strpos($docs, $class->getName()) !== false;

            if (! $named) {
                $missing[] = $class->getName();
            }
        }

        $this->assertSame([], $missing, count($missing)." classes not named in the docs:\n".implode("\n", $missing));
    }

    /**
     * @group TC-116
     */
    #[Group('TC-116')]
    public function test_the_scanned_doc_files_are_the_tracked_public_set(): void
    {
        $root = self::root();
        $relative = array_map(static function (string $file) use ($root): string {
            return str_replace('\\', '/', substr($file, strlen($root) + 1));
        }, self::docFiles());

        $this->assertContains('README.md', $relative);
        $this->assertContains('docs/moving-from-corcel.md', $relative);

        foreach ($relative as $file) {
            $this->assertMatchesRegularExpression('~^(README\.md|docs/(index|moving-from-corcel|upgrading|troubleshooting)\.md|docs/(getting-started|guides|reference|concepts)/[^/]+\.md)$~', $file);
        }
    }

    /**
     * The files the mention check reads: the landing README and the pages
     * published on the documentation site. Folders are listed by name, so
     * other files under docs/ (the decision records included) are not read.
     *
     * @return list<string>
     */
    public static function docFiles(): array
    {
        $root = self::root();
        $files = [$root.'/README.md'];

        foreach (['index', 'moving-from-corcel', 'upgrading', 'troubleshooting'] as $page) {
            if (is_file($root.'/docs/'.$page.'.md')) {
                $files[] = $root.'/docs/'.$page.'.md';
            }
        }

        foreach (['getting-started', 'guides', 'reference', 'concepts'] as $folder) {
            $files = array_merge($files, glob($root.'/docs/'.$folder.'/*.md') ?: []);
        }

        return $files;
    }

    /**
     * Every class, interface and trait under src/ whose docblock does not
     * carry @internal.
     *
     * @return list<ReflectionClass<object>>
     */
    private static function publicClasses(): array
    {
        $classes = [];
        foreach (self::srcFiles() as $name) {
            if (! self::declared($name)) {
                continue; // reported by test_every_src_file_declares_its_psr4_class
            }

            /** @var class-string $name */
            $class = new ReflectionClass($name);
            if (preg_match('/^\s*\*\s*@internal\b/m', (string) $class->getDocComment()) === 1) {
                continue;
            }

            $classes[$name] = $class;
        }

        ksort($classes);

        return array_values($classes);
    }

    /**
     * Every PHP file under src/, keyed by its path relative to src/, with
     * the class name PSR-4 maps it to.
     *
     * @return array<string, string>
     */
    private static function srcFiles(): array
    {
        $src = str_replace('\\', '/', self::root().'/src');
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));

        $names = [];
        foreach ($files as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen($src) + 1);
            $names[$relative] = 'Stallyons\\PressBridge\\'.str_replace('/', '\\', substr($relative, 0, -4));
        }

        ksort($names);

        return $names;
    }

    /**
     * Whether a class, interface or trait of this name exists. Each name is
     * autoloaded once per run: Composer includes the file again on every
     * miss, which would redeclare whatever a misnamed file holds.
     */
    private static function declared(string $name): bool
    {
        static $seen = [];

        return $seen[$name] ??= class_exists($name) || interface_exists($name, false) || trait_exists($name, false);
    }

    /**
     * Whether the method is written in this class's own file, not inherited
     * or pulled in from a trait.
     *
     * @param  ReflectionClass<object>  $class
     */
    private static function declaredIn(ReflectionMethod $method, ReflectionClass $class): bool
    {
        return $method->getDeclaringClass()->getName() === $class->getName()
            && $method->getFileName() === $class->getFileName();
    }

    /**
     * Magic methods describe themselves, except a constructor that takes
     * arguments.
     */
    private static function skippedMagic(ReflectionMethod $method): bool
    {
        if (strpos($method->getName(), '__') !== 0) {
            return false;
        }

        return ! ($method->getName() === '__construct' && $method->getNumberOfParameters() > 0);
    }

    private static function root(): string
    {
        return dirname(__DIR__, 3);
    }
}
