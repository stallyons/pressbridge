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
            $this->assertNotContains($file, ['docs/srs.md', 'docs/functional-specification.md', 'docs/launch-plan.md']);
            $this->assertStringStartsNotWith('docs/research/', $file);
            $this->assertMatchesRegularExpression('~^(README\.md|docs/moving-from-corcel\.md|docs/guide/[^/]+\.md)$~', $file);
        }
    }

    /**
     * The files the mention check reads: the landing README, the migration
     * guide and the guide pages. Never the local planning documents.
     *
     * @return list<string>
     */
    public static function docFiles(): array
    {
        $root = self::root();

        return array_values(array_merge(
            [$root.'/README.md', $root.'/docs/moving-from-corcel.md'],
            glob($root.'/docs/guide/*.md') ?: []
        ));
    }

    /**
     * Every class, interface and trait under src/ whose docblock does not
     * carry @internal.
     *
     * @return list<ReflectionClass<object>>
     */
    private static function publicClasses(): array
    {
        $src = self::root().'/src';
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($src, \FilesystemIterator::SKIP_DOTS));

        $classes = [];
        foreach ($files as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'php') {
                continue;
            }

            $relative = substr(str_replace('\\', '/', $file->getPathname()), strlen(str_replace('\\', '/', $src)) + 1);
            $name = 'Stallyons\\PressBridge\\'.str_replace('/', '\\', substr($relative, 0, -4));

            if (! class_exists($name) && ! interface_exists($name) && ! trait_exists($name)) {
                continue;
            }

            /** @var class-string $name */
            $class = new ReflectionClass($name);
            if (strpos((string) $class->getDocComment(), '@internal') !== false) {
                continue;
            }

            $classes[$name] = $class;
        }

        ksort($classes);

        return array_values($classes);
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
