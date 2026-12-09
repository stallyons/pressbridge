<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Benchmarks;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stallyons\PressBridge\Hashing\Phpass;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Tests\Support\HashVectors;

/**
 * WordPressHasher::check() against the bare primitive for each format, on
 * hashes recorded from real WordPress installs. The hasher only dispatches
 * on the prefix, so its overhead should be lost in the noise.
 */
class HashOverheadTest extends BenchmarkTestCase
{
    private const RUNS = 15;

    /** Fails only when the overhead is above both limits. */
    private const MAX_RATIO = 0.25;

    private const MAX_MS = 2.0;

    /**
     * @return array<string, array{string, string, string}> format => [vector file/label, plain, hash]
     */
    public static function formats(): array
    {
        $checks = HashVectors::checks();
        $cases = [];

        foreach (['$wp$2y$' => 'wp71/wp-bcrypt-correct', '$P$' => 'wp64/phpass-correct', '$2y$' => 'wp71/bcrypt-correct'] as $prefix => $key) {
            if (! isset($checks[$key]) || strpos($checks[$key]['hash'], $prefix) !== 0 || ! $checks[$key]['accepts']) {
                throw new RuntimeException("Hash vector {$key} is missing or not a {$prefix} hash.");
            }

            $cases[$prefix] = [$key, $checks[$key]['plain'], $checks[$key]['hash']];
        }

        return $cases;
    }

    /**
     * @group TC-114
     *
     * @dataProvider formats
     */
    #[Group('TC-114')]
    #[DataProvider('formats')]
    public function test_hash_checks_add_no_meaningful_overhead(string $vector, string $plain, string $hash): void
    {
        $hasher = new WordPressHasher;
        $raw = $this->primitive($hash);

        $this->assertTrue($hasher->check($plain, $hash), "{$vector}: the hasher accepts it");
        $this->assertTrue($raw($plain, $hash), "{$vector}: the primitive accepts it");

        $hasherMs = [];
        $rawMs = [];

        // Interleaved, so drift in machine load hits both sides alike.
        for ($run = 0; $run < self::RUNS; $run++) {
            $hasherMs[] = $this->time(static fn (): bool => $hasher->check($plain, $hash));
            $rawMs[] = $this->time(static fn (): bool => $raw($plain, $hash));
        }

        $hasherMedian = $this->median($hasherMs);
        $rawMedian = $this->median($rawMs);
        $overheadMs = $hasherMedian - $rawMedian;
        $ratio = $rawMedian > 0.0 ? $overheadMs / $rawMedian : 0.0;

        fwrite(STDERR, sprintf(
            "\n%-26s hasher %9.3f ms | primitive %9.3f ms | overhead %+8.3f ms (%+6.1f%%)\n",
            $vector,
            $hasherMedian,
            $rawMedian,
            $overheadMs,
            $ratio * 100
        ));

        $this->assertFalse(
            $ratio > self::MAX_RATIO && $overheadMs > self::MAX_MS,
            sprintf('%s: the hasher adds %.3f ms (%.1f%%) over the primitive', $vector, $overheadMs, $ratio * 100)
        );
    }

    /**
     * The bare check for a hash's format.
     *
     * @return callable(string, string): bool
     */
    private function primitive(string $hash): callable
    {
        if (strpos($hash, '$wp$') === 0) {
            return static fn (string $plain, string $hash): bool => password_verify(base64_encode(hash_hmac('sha384', $plain, 'wp-sha384', true)), substr($hash, 3));
        }

        if (strpos($hash, '$P$') === 0) {
            // The package's own phpass: this row measures the hasher's dispatch overhead only.
            return static fn (string $plain, string $hash): bool => Phpass::check($plain, $hash);
        }

        return static fn (string $plain, string $hash): bool => password_verify($plain, $hash);
    }

    /**
     * @param  callable(): bool  $check
     */
    private function time(callable $check): float
    {
        $start = hrtime(true);
        $check();

        return (hrtime(true) - $start) / 1e6;
    }

    /**
     * @param  list<float>  $values
     */
    private function median(array $values): float
    {
        sort($values);
        $middle = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$middle] : ($values[$middle - 1] + $values[$middle]) / 2;
    }
}
