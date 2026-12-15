<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;
use Stallyons\PressBridge\Tests\Support\Acf\GetFieldShape;

/**
 * Base for tests on the acf-pro fixture (WordPress 7.1 with ACF Pro
 * 6.8.13). The manifest's "acf_pro" key holds what get_field() returned in
 * the build, for every seeded field.
 */
abstract class AcfProTestCase extends IntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $acfPro = [];

    protected function setUp(): void
    {
        parent::setUp();
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor(null);

        $fixture = $this->fixture('acf-pro');
        $acfPro = $fixture->manifest()['acf_pro'] ?? null;
        $this->assertIsArray($acfPro, 'the acf-pro manifest has an "acf_pro" key');
        /** @var array<string, mixed> $acfPro */
        $this->acfPro = $acfPro;

        Database::reset();
        Database::connect($this->connectionParams($fixture));
    }

    protected function tearDown(): void
    {
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    /**
     * The manifest's "acf_pro" key.
     *
     * @return array<string, mixed>
     */
    protected function manifest(): array
    {
        return $this->acfPro;
    }

    /**
     * A seeded post by its slug.
     */
    protected function post(string $slug): Post
    {
        $post = Post::query()->where('post_name', $slug)->first();
        $this->assertInstanceOf(Post::class, $post, "post {$slug}");

        return $post;
    }

    /**
     * What get_field() returned (formatted) for a field of a seeded object.
     *
     * @param  string  $kind  "posts", "terms", "users", "comments" or "options"
     * @param  string  $object  the slug, login, "first", or the options post_id
     */
    protected function expected(string $kind, string $object, string $field): mixed
    {
        $fields = $this->acfPro[$kind][$object]['fields'] ?? null;
        $this->assertIsArray($fields, "manifest {$kind}.{$object} has fields");
        $this->assertIsArray($fields[$field] ?? null, "manifest {$kind}.{$object}.fields.{$field}");
        $this->assertArrayHasKey('formatted', $fields[$field]);

        return $fields[$field]['formatted'];
    }

    /**
     * Asserts that a PressBridge value has the content get_field() returned:
     * GetFieldShape::of($actual) === $expected, except that an expected
     * false or null matches an empty array, and an expected "" or false
     * matches null (an empty sub-value). Keys and their order must match.
     */
    protected function assertMatchesGetField(mixed $expected, mixed $actual, string $path = ''): void
    {
        $this->assertShape($expected, GetFieldShape::of($actual), $path === '' ? '$' : $path);
    }

    private function assertShape(mixed $expected, mixed $actual, string $path): void
    {
        if (($expected === false || $expected === null) && $actual === []) {
            $this->addToAssertionCount(1);

            return;
        }

        if (($expected === '' || $expected === false) && $actual === null) {
            $this->addToAssertionCount(1);

            return;
        }

        if (is_array($expected) && is_array($actual)) {
            $this->assertSame(array_keys($expected), array_keys($actual), "{$path}: keys");

            foreach ($expected as $key => $value) {
                $this->assertShape($value, $actual[$key], "{$path}.{$key}");
            }

            return;
        }

        $this->assertSame($expected, $actual, $path);
    }
}
