<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf\Store;

use InvalidArgumentException;
use Stallyons\PressBridge\Acf\Support\FieldKey;
use Stallyons\PressBridge\Model\Option;
use Stallyons\PressBridge\Support\Serialization;

/**
 * Values ACF stores in the options table for an options page post_id:
 * `{prefix}{name}` value rows and `_{prefix}{name}` reference rows, where
 * the post_ids "options" and "option" share the prefix `options_` and any
 * other post_id `X` uses `X_`. A flexible field's layout meta is stored as
 * `{prefix}_{name}_layout_meta`.
 *
 * The rows are loaded the first time a value is read, in one query, and
 * kept: reuse the reader to read several fields.
 *
 * @internal
 */
final class OptionsStore implements ValueStore
{
    private Option $owner;

    private string $prefix;

    /** @var array<string, string>|null the matching rows by option name, in stored order */
    private ?array $rows = null;

    /**
     * @throws InvalidArgumentException when the post_id is not an options post_id
     */
    public function __construct(Option $owner, string $postId)
    {
        $this->owner = $owner;
        $this->prefix = self::prefixFor($postId);
    }

    /**
     * The option name prefix of a post_id: `options_` for "options" and
     * "option", else `{postId}_`.
     *
     * @throws InvalidArgumentException when the post_id is empty, holds
     *                                  characters outside A-Z a-z 0-9 _ -, or names a post, term, user or
     *                                  comment (numeric post_ids are not stored in the options table)
     */
    public static function prefixFor(string $postId): string
    {
        if (preg_match('/\A[A-Za-z0-9_-]+\z/', $postId) !== 1) {
            throw new InvalidArgumentException(sprintf(
                'The ACF options post_id "%s" is not valid: use letters, digits, "_" and "-" only (for example "options").',
                $postId
            ));
        }

        if (preg_match('/\A\d+\z/', $postId) === 1 || preg_match('/\A(post|term|user|comment|[a-z_]+)_\d+\z/', $postId) === 1) {
            throw new InvalidArgumentException(sprintf(
                'The ACF post_id "%s" names a post, term, user or comment, whose fields are not stored in the options table: '
                .'read them with $post->acf, $term->acf, $user->acf or $comment->acf.',
                $postId
            ));
        }

        return in_array($postId, ['options', 'option'], true) ? 'options_' : $postId.'_';
    }

    /**
     * The stored value of the name, unserialized safely, or null. A name
     * starting with `_` reads its reference row `_{prefix}{rest}` when there
     * is one, else `{prefix}_{rest}` (a flexible field's layout meta).
     */
    public function raw(string $name): mixed
    {
        $rows = $this->rows();

        if (str_starts_with($name, '_')) {
            $rest = substr($name, 1);
            $stored = $rows['_'.$this->prefix.$rest] ?? $rows[$this->prefix.'_'.$rest] ?? null;
        } else {
            $stored = $rows[$this->prefix.$name] ?? null;
        }

        return $stored === null ? null : Serialization::maybeUnserialize($stored);
    }

    /**
     * @return iterable<int, string>
     */
    public function referenceNames(): iterable
    {
        $reference = '_'.$this->prefix;

        foreach ($this->rows() as $optionName => $value) {
            $name = FieldKey::referencedName((string) $optionName, $value, $reference);

            if ($name !== null) {
                yield $name;
            }
        }
    }

    public function size(): int
    {
        return count($this->rows());
    }

    /**
     * The value and reference rows of the prefix, loaded once. The LIKE
     * patterns escape their wildcards (with `!`, which reads the same in
     * MySQL, MariaDB and SQLite, unlike a backslash), so both start with a
     * literal prefix and use the option_name index. Names are checked again
     * here, byte for byte: LIKE ignores case under most collations.
     *
     * @return array<string, string>
     */
    private function rows(): array
    {
        if ($this->rows !== null) {
            return $this->rows;
        }

        $reference = '_'.$this->prefix;
        $found = $this->owner->newQuery()
            ->whereRaw("option_name like ? escape '!'", [self::likePrefix($this->prefix)])
            ->orWhereRaw("option_name like ? escape '!'", [self::likePrefix($reference)])
            ->orderBy('option_id')
            ->get(['option_name', 'option_value']);

        $rows = [];

        foreach ($found as $option) {
            $optionName = $option->getAttribute('option_name');

            if (is_string($optionName) && (str_starts_with($optionName, $this->prefix) || str_starts_with($optionName, $reference))) {
                $rows[$optionName] = (string) $option->getAttribute('option_value');
            }
        }

        return $this->rows = $rows;
    }

    /**
     * A LIKE pattern for names starting with $prefix, its `!`, `%` and `_`
     * escaped with `!`.
     */
    private static function likePrefix(string $prefix): string
    {
        return strtr($prefix, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }
}
