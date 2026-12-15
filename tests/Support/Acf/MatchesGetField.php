<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Acf;

use Illuminate\Support\Collection;

/**
 * assertMatchesGetField() for tests that compare a PressBridge ACF value
 * with the get_field() output recorded in the acf-pro manifest.
 *
 * The manifest stores maps with their keys sorted (FixtureOutput), while
 * PressBridge keeps the field definition's order, so maps (string keys)
 * compare as key sets and lists (keys 0..n-1) compare in order.
 */
trait MatchesGetField
{
    /**
     * Asserts that a PressBridge value has the content get_field() returned:
     * GetFieldShape::of($actual) equals $expected, except that an expected
     * false or null matches an empty array, an expected "" or false matches
     * null (an empty sub-value), and an expected "", false or null matches
     * an empty Collection (an empty container: PressBridge always returns a
     * Collection for one). Map keys may come in any order; list items (and
     * lists of models) must come in the same order.
     */
    protected function assertMatchesGetField(mixed $expected, mixed $actual, string $path = ''): void
    {
        $this->assertGetFieldShape($expected, $actual, $path === '' ? '$' : $path);
    }

    /**
     * Compares one level, then each held value. Unless $shaped, $actual is
     * a PressBridge value not yet shaped, so an empty Collection is still
     * seen as one; a value shaped whole (a model, an image) is compared as
     * shaped.
     */
    private function assertGetFieldShape(mixed $expected, mixed $actual, string $path, bool $shaped = false): void
    {
        if (! $shaped && in_array($expected, ['', false, null], true) && $actual instanceof Collection && $actual->isEmpty()) {
            $this->addToAssertionCount(1);

            return;
        }

        if (! $shaped) {
            $shaped = ! GetFieldShape::holdsValues($actual);
            $actual = $shaped ? GetFieldShape::of($actual) : GetFieldShape::shallow($actual);
        }

        if (($expected === false || $expected === null) && $actual === []) {
            $this->addToAssertionCount(1);

            return;
        }

        if (($expected === '' || $expected === false) && $actual === null) {
            $this->addToAssertionCount(1);

            return;
        }

        if (is_array($expected) && is_array($actual)) {
            $expectedKeys = array_keys($expected);
            $actualKeys = array_keys($actual);

            if (! self::isGetFieldList($expected)) {
                sort($expectedKeys, SORT_STRING);
                sort($actualKeys, SORT_STRING);
            }

            $this->assertSame($expectedKeys, $actualKeys, "{$path}: keys");

            foreach ($expected as $key => $value) {
                $this->assertGetFieldShape($value, $actual[$key], "{$path}.{$key}", $shaped);
            }

            return;
        }

        $this->assertSame($expected, $actual, $path);
    }

    /**
     * @param  array<mixed>  $value
     */
    private static function isGetFieldList(array $value): bool
    {
        return $value === [] || array_keys($value) === range(0, count($value) - 1);
    }
}
