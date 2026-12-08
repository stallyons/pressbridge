<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Fixtures;

use Closure;
use PDO;

/**
 * A WordPress fixture database loaded for a test run.
 */
final class Fixture
{
    private ?PDO $pdo = null;

    /**
     * @param  array<string, mixed>  $manifest
     * @param  Closure(string): PDO  $connect  opens a connection to the named database
     */
    public function __construct(
        private string $label,
        private string $database,
        private array $manifest,
        private Closure $connect,
        private bool $loaded
    ) {}

    public function label(): string
    {
        return $this->label;
    }

    public function database(): string
    {
        return $this->database;
    }

    public function prefix(): string
    {
        $prefix = $this->manifest['prefix'] ?? 'wp_';

        return is_string($prefix) ? $prefix : 'wp_';
    }

    /**
     * @return array<string, mixed>
     */
    public function manifest(): array
    {
        return $this->manifest;
    }

    /**
     * True when this call executed the dump, false when the checksum marker matched and the load was skipped.
     */
    public function wasLoaded(): bool
    {
        return $this->loaded;
    }

    public function pdo(): PDO
    {
        return $this->pdo ??= ($this->connect)($this->database);
    }
}
