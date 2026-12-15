<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Support;

use Illuminate\Database\Eloquent\Model;
use Stallyons\PressBridge\Acf\ObjectTypes;
use Stallyons\PressBridge\Model as PressBridgeModel;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;

/**
 * The rows that one container value's object sub-fields point at, loaded
 * before the value is built: one query per target class (attachments with
 * their meta) instead of one per row. The object casters look targets up
 * here first, while the value is built within this prefetch.
 *
 * A prefetch belongs to one connection and table prefix and serves only
 * owners on both. It lives for one read: nothing keeps it after within()
 * returns, and the values built hold no reference to it.
 *
 * @internal
 */
final class Prefetch
{
    /**
     * The key column and the relations to eager-load of each target class.
     */
    private const CLASSES = [
        Attachment::class => ['ID', ['meta']],
        Post::class => ['ID', []],
        Term::class => ['term_id', []],
        User::class => ['ID', []],
    ];

    /** @var list<self> */
    private static array $stack = [];

    /** @var array<class-string<PressBridgeModel>, array<int, true>> the IDs not loaded yet, by class */
    private array $pending = [];

    /** @var array<string, array<int, Model|false>> the loaded IDs, false when missing, by class */
    private array $loaded = [];

    public function __construct(private string $connection, private string $prefix) {}

    /**
     * A prefetch for the owner's connection and table prefix.
     */
    public static function for(PressBridgeModel $owner): self
    {
        return new self((string) $owner->getConnectionName(), $owner->getTablePrefix());
    }

    /**
     * Runs $fn with $prefetch as the current prefetch, then restores the
     * one before it (also when $fn throws).
     *
     * @template TResult
     *
     * @param  callable(): TResult  $fn
     * @return TResult
     */
    public static function within(self $prefetch, callable $fn): mixed
    {
        self::$stack[] = $prefetch;

        try {
            return $fn();
        } finally {
            array_pop(self::$stack);
        }
    }

    /**
     * The prefetch values are being built within, or null.
     */
    public static function current(): ?self
    {
        return self::$stack === [] ? null : self::$stack[count(self::$stack) - 1];
    }

    /**
     * Whether the owner reads from this prefetch's connection and table prefix.
     */
    public function serves(Model $owner): bool
    {
        return $owner instanceof PressBridgeModel
            && (string) $owner->getConnectionName() === $this->connection
            && $owner->getTablePrefix() === $this->prefix;
    }

    /**
     * Queues IDs of a target class (Attachment, Post, Term or User) to load.
     *
     * @param  class-string<PressBridgeModel>  $class
     * @param  list<int>  $ids
     */
    public function add(string $class, array $ids): void
    {
        if (! isset(self::CLASSES[$class])) {
            return;
        }

        foreach ($ids as $id) {
            if (! isset($this->loaded[$class][$id])) {
                $this->pending[$class][$id] = true;
            }
        }
    }

    /**
     * Loads the queued IDs: one query per class (in chunks for very long
     * lists), plus one for the attachments' meta. Nothing when the owner
     * is on another connection or table prefix.
     */
    public function load(Model $owner): void
    {
        if (! $this->serves($owner)) {
            return;
        }

        foreach ($this->pending as $class => $ids) {
            [$key, $with] = self::CLASSES[$class];
            $ids = array_keys($ids);
            $found = ObjectTypes::byId($owner, $class, $key, $ids, $with);

            foreach ($ids as $id) {
                $this->loaded[$class][$id] = $found[$id] ?? false;
            }
        }

        $this->pending = [];
    }

    /**
     * The loaded row of a class by ID: the model, false when it was looked
     * for and is missing, null when it was not loaded.
     */
    public function lookup(string $class, int $id): Model|false|null
    {
        return $this->loaded[$class][$id] ?? null;
    }

    /**
     * What var_dump(), print_r() and dd() show: the scope and the counts.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'connection' => $this->connection,
            'prefix' => $this->prefix,
            'loaded' => array_map('count', $this->loaded),
        ];
    }
}
