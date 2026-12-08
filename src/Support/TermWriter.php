<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Support;

use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Str;
use InvalidArgumentException;
use LogicException;
use Stallyons\PressBridge\Exceptions\TermNotFound;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;

/**
 * Links a post to the terms of one taxonomy (attach, detach, sync) and keeps
 * the term counts the way WordPress stores them. Resolving the terms,
 * creating missing ones, writing the links and recounting run in one
 * transaction on the post's connection and table prefix.
 *
 * Items: an int is a term_id; a string is a slug, else a name (compared
 * case-insensitively, as typed or in its stored form, lowest term_id
 * first); a Term or Taxonomy model is used as it is.
 *
 * A new term's name is stored the way WordPress stores it (observed in
 * every fixture, 4.4 to 7.1): HTML tags removed and "&" written "&amp;".
 *
 * @internal
 */
final class TermWriter
{
    private const ATTACH = 'attach';

    private const DETACH = 'detach';

    private const SYNC = 'sync';

    /** The length of the terms.slug column (varchar(200) from WordPress 4.4 to 7.1). */
    private const SLUG_LENGTH = 200;

    /** The length of the terms.name column (varchar(200) from WordPress 4.4 to 7.1). */
    private const NAME_LENGTH = 200;

    /**
     * @param  mixed  $terms  one item or a list of them
     */
    public static function attach(Post $post, string $taxonomy, mixed $terms, bool $create = false): void
    {
        self::write(self::ATTACH, $post, $taxonomy, $terms, $create);
    }

    /**
     * @param  mixed  $terms  one item or a list of them; null detaches every term of the taxonomy
     */
    public static function detach(Post $post, string $taxonomy, mixed $terms = null): void
    {
        self::write(self::DETACH, $post, $taxonomy, $terms, false);
    }

    /**
     * @param  mixed  $terms  one item or a list of them; an empty list detaches every term of the taxonomy
     */
    public static function sync(Post $post, string $taxonomy, mixed $terms, bool $create = false): void
    {
        self::write(self::SYNC, $post, $taxonomy, $terms, $create);
    }

    private static function write(string $mode, Post $post, string $taxonomy, mixed $terms, bool $create): void
    {
        if (! $post->exists || ! is_numeric($post->getKey())) {
            throw new LogicException('Terms can only be written for a saved post (one with an ID).');
        }

        $taxonomy = $taxonomy === 'tag' ? 'post_tag' : $taxonomy;
        $items = $mode === self::DETACH && $terms === null ? null : self::items($post, $taxonomy, $terms);
        $objectId = (int) $post->getKey();

        if ($create) {
            self::checkNameLengths($items ?? []);
        }

        $post->getConnection()->transaction(static function () use ($mode, $post, $taxonomy, $items, $create, $objectId): void {
            $target = $items === null ? null : self::resolve($post, $taxonomy, $items, $create);
            $existing = self::existingLinks($post, $objectId, $taxonomy);

            $insert = $mode === self::DETACH ? [] : array_diff($target ?? [], $existing);
            $delete = match ($mode) {
                self::ATTACH => [],
                self::DETACH => $target === null ? $existing : array_intersect($existing, $target),
                default => array_diff($existing, $target ?? []),
            };

            $changed = array_values(array_unique(array_merge($insert, $delete)));
            sort($changed);
            self::lockTerms($post, $changed);

            if ($insert !== []) {
                $rows = [];

                foreach ($insert as $id) {
                    $rows[] = ['object_id' => $objectId, 'term_taxonomy_id' => $id, 'term_order' => 0];
                }

                // A link another writer added since the read above is
                // skipped, not an error; every value is an int, so the
                // ignore hides nothing else.
                self::query($post)->from('term_relationships')->insertOrIgnore($rows);
            }

            if ($delete !== []) {
                self::query($post)->from('term_relationships')
                    ->where('object_id', $objectId)
                    ->whereIn('term_taxonomy_id', array_values($delete))
                    ->delete();
            }

            TermCounter::recount($post, $changed);
        });
    }

    /**
     * Locks the term_taxonomy rows whose counts change, in id order (so two
     * writers never wait on each other in a cycle), until the transaction
     * ends. A second writer on the same terms waits here, then counts the
     * links the first one committed. SQLite has no row locks and ignores it.
     *
     * @param  list<int>  $termTaxonomyIds  sorted
     */
    private static function lockTerms(Post $post, array $termTaxonomyIds): void
    {
        if ($termTaxonomyIds === []) {
            return;
        }

        self::query($post)->from('term_taxonomy')
            ->whereIn('term_taxonomy_id', $termTaxonomyIds)
            ->orderBy('term_taxonomy_id')
            ->lockForUpdate()
            ->pluck('term_taxonomy_id');
    }

    /**
     * Checks the items and returns them as a list, without duplicates.
     * Strings are trimmed.
     *
     * @return list<int|string|Term|Taxonomy>
     */
    private static function items(Post $post, string $taxonomy, mixed $terms): array
    {
        if ($terms === null) {
            return [];
        }

        $items = [];

        foreach (is_iterable($terms) ? $terms : [$terms] as $item) {
            if (is_string($item)) {
                $item = trim($item);

                if ($item === '') {
                    throw new InvalidArgumentException('A term slug or name cannot be empty.');
                }
            } elseif ($item instanceof Term || $item instanceof Taxonomy) {
                self::checkModel($post, $taxonomy, $item);
            } elseif (! is_int($item)) {
                throw new InvalidArgumentException(sprintf(
                    'A term must be a term ID (int), a slug or name (string), or a Term or Taxonomy model; %s given.',
                    get_debug_type($item)
                ));
            }

            $items[self::itemKey($item)] = $item;
        }

        return array_values($items);
    }

    /**
     * A string that is longer than the terms.name column both as typed and
     * in its stored form can match no slug or name, so with create it would
     * be a new term that does not fit: refused before the transaction
     * opens. A shorter string whose stored form does not fit is refused when
     * it is created (see newName()).
     *
     * @param  list<int|string|Term|Taxonomy>  $items
     */
    private static function checkNameLengths(array $items): void
    {
        foreach ($items as $item) {
            if (is_string($item) && mb_strlen($item) > self::NAME_LENGTH) {
                self::newName($item);
            }
        }
    }

    /**
     * The name a new term is stored with: HTML tags removed (see
     * stripTags()), then "&" written "&amp;" (an "&amp;" already there is
     * kept, so the form is stable). A "<" or ">" that starts no tag is kept
     * as typed. Throws when
     * nothing is left or the result does not fit the terms.name column.
     */
    private static function newName(string $name): string
    {
        $stored = self::storedName($name);

        if ($stored === '') {
            throw new InvalidArgumentException(sprintf(
                'A new term name cannot be empty once its HTML tags are removed; "%s" given.',
                $name
            ));
        }

        if (mb_strlen($stored) > self::NAME_LENGTH) {
            throw new InvalidArgumentException(sprintf(
                'A new term name can have at most %d characters as stored ("&" is stored as "&amp;"); "%s..." has %d.',
                self::NAME_LENGTH,
                mb_substr($stored, 0, 20),
                mb_strlen($stored)
            ));
        }

        return $stored;
    }

    /**
     * The stored form of a name; see newName().
     */
    private static function storedName(string $name): string
    {
        return self::escapeAmpersands(trim(self::stripTags($name)));
    }

    /**
     * The name without tag-shaped runs: "<", an optional "/", a letter, then
     * anything up to the next ">" with no "<" or ">" in between ("<b>",
     * "</b>", "<a href=x>"). Any other "<" or ">" is kept ("Size<10",
     * "1 < 2"). Repeated until nothing changes, so removing a tag never
     * leaves a new one behind ("<<b>i>") and the result is stable.
     */
    private static function stripTags(string $name): string
    {
        do {
            $before = $name;
            $name = (string) preg_replace('/<\/?[A-Za-z][^<>]*>/', '', $name);
        } while ($name !== $before);

        return $name;
    }

    /**
     * "&" written "&amp;", except where it already starts "&amp;".
     */
    private static function escapeAmpersands(string $name): string
    {
        return (string) preg_replace('/&(?!amp;)/', '&amp;', $name);
    }

    /**
     * A key that tells items apart by type and value (int 5 and "5" differ).
     */
    private static function itemKey(int|string|Term|Taxonomy $item): string
    {
        if ($item instanceof Term) {
            return 'term:'.(int) $item->getKey();
        }

        if ($item instanceof Taxonomy) {
            return 'taxonomy:'.(int) $item->getKey();
        }

        return get_debug_type($item).':'.$item;
    }

    private static function checkModel(Post $post, string $taxonomy, Term|Taxonomy $model): void
    {
        $kind = $model instanceof Term ? 'Term' : 'Taxonomy';

        if (! $model->exists || ! is_numeric($model->getKey())) {
            throw new InvalidArgumentException("A {$kind} model must be saved before it is linked to a post.");
        }

        // The resolved connections' names: a model's own name can be null
        // (the default connection) while another names that same connection.
        $modelConnection = (string) $model->getConnection()->getName();
        $postConnection = (string) $post->getConnection()->getName();

        if ($modelConnection !== $postConnection || $model->getTablePrefix() !== $post->getTablePrefix()) {
            throw new InvalidArgumentException(sprintf(
                'The %s model is from connection [%s] (prefix [%s]), the post from connection [%s] (prefix [%s]).',
                $kind,
                $modelConnection,
                $model->getTablePrefix(),
                $postConnection,
                $post->getTablePrefix()
            ));
        }

        if ($model instanceof Taxonomy && (string) $model->getAttribute('taxonomy') !== $taxonomy) {
            throw new InvalidArgumentException(sprintf(
                'The Taxonomy model %d is in taxonomy [%s], not [%s].',
                (int) $model->getKey(),
                (string) $model->getAttribute('taxonomy'),
                $taxonomy
            ));
        }
    }

    /**
     * The term_taxonomy_ids of the items, creating missing strings when asked.
     * Throws before any write when an item cannot be found or created.
     *
     * @param  list<int|string|Term|Taxonomy>  $items
     * @return list<int>
     */
    private static function resolve(Post $post, string $taxonomy, array $items, bool $create): array
    {
        $termIds = [];
        $strings = [];

        foreach ($items as $item) {
            if ($item instanceof Term) {
                $termIds[] = (int) $item->getKey();
            } elseif (is_int($item)) {
                $termIds[] = $item;
            } elseif (is_string($item)) {
                $strings[] = $item;
            }
        }

        $byTermId = self::byTermId($post, $taxonomy, $termIds);
        $byString = self::byString($post, $taxonomy, $strings);

        $resolved = [];
        $missing = [];
        $toCreate = [];

        foreach ($items as $item) {
            if ($item instanceof Taxonomy) {
                $resolved[] = (int) $item->getKey();

                continue;
            }

            if (is_string($item)) {
                if (isset($byString[$item])) {
                    $resolved[] = $byString[$item];
                } elseif ($create) {
                    $toCreate[] = $item;
                } else {
                    $missing[] = $item;
                }

                continue;
            }

            $termId = $item instanceof Term ? (int) $item->getKey() : $item;

            if (isset($byTermId[$termId])) {
                $resolved[] = $byTermId[$termId];
            } else {
                $missing[] = $termId;
            }
        }

        if ($missing !== []) {
            throw TermNotFound::items($taxonomy, $missing);
        }

        /** @var list<array{name: string, slug: string, id: int}> $created */
        $created = [];

        foreach ($toCreate as $name) {
            $resolved[] = self::createOnce($post, $taxonomy, $name, $created);
        }

        return array_values(array_unique($resolved));
    }

    /**
     * term_taxonomy_id by term_id, for the terms that have a row in the taxonomy.
     *
     * @param  list<int>  $termIds
     * @return array<int, int>
     */
    private static function byTermId(Post $post, string $taxonomy, array $termIds): array
    {
        if ($termIds === []) {
            return [];
        }

        $found = [];
        $rows = self::query($post)->from('term_taxonomy')
            ->where('taxonomy', $taxonomy)
            ->whereIn('term_id', array_values(array_unique($termIds)))
            ->orderBy('term_taxonomy_id')
            ->get(['term_id', 'term_taxonomy_id']);

        foreach ($rows as $row) {
            $row = (array) $row;
            $found[(int) $row['term_id']] ??= (int) $row['term_taxonomy_id'];
        }

        return $found;
    }

    /**
     * term_taxonomy_id by string, for the strings that match a slug exactly,
     * else a name case-insensitively, in any of its nameForms() (lowest
     * term_id first). The database only narrows the candidates to a
     * superset of the matches; the comparison runs in PHP, so the result
     * does not depend on the column's collation.
     *
     * @param  list<string>  $strings
     * @return array<string, int>
     */
    private static function byString(Post $post, string $taxonomy, array $strings): array
    {
        if ($strings === []) {
            return [];
        }

        $query = self::termsIn($post, $taxonomy);

        // The grammar quotes the column (and writes the table prefix); no input is in this SQL.
        /** @var literal-string&non-falsy-string $lowerName */
        $lowerName = 'LOWER('.$query->getGrammar()->wrap('t.name').')';
        $names = [];

        foreach ($strings as $string) {
            $names = array_merge($names, self::nameForms($string));
        }

        $names = array_values(array_unique($names));
        [$ascii, $patterns] = self::nameCandidates($names);

        $query->where(static function (Builder $query) use ($strings, $names, $lowerName, $ascii, $patterns): void {
            $query->whereIn('t.slug', $strings)->orWhereIn('t.name', $names);

            if ($ascii !== []) {
                $query->orWhereIn(new Expression($lowerName), $ascii);
            }

            foreach ($patterns as $pattern) {
                $query->orWhere(new Expression($lowerName), 'like', $pattern);
            }
        });

        return self::match($strings, self::termRows($query));
    }

    /**
     * The stored forms a name may have: as it is; as WordPress stores it
     * ("A & <b>B</b>" as "A &amp; B"); and with &, < and > all HTML-escaped
     * ("<Code>" as "&lt;Code&gt;"), a form kept for names written by other
     * tools. An empty form (a name that is only tags) is left out, so it
     * never matches a term with an empty name.
     *
     * @return list<string>
     */
    private static function nameForms(string $name): array
    {
        $escaped = strtr(self::escapeAmpersands($name), ['<' => '&lt;', '>' => '&gt;']);

        return array_values(array_unique(array_filter(
            [$name, self::storedName($name), $escaped],
            static fn (string $form): bool => $form !== ''
        )));
    }

    /**
     * What LOWER(name) is compared with to find the names that may match.
     * An ASCII string is compared as it is, lowercased. A string with other
     * characters becomes a LIKE pattern in which each of them (and the LIKE
     * specials %, _ and \) is "_", any one character: some databases
     * (SQLite) lowercase ASCII letters only, so those characters are left to
     * the comparison in PHP.
     *
     * @param  list<string>  $strings
     * @return array{0: list<string>, 1: list<string>}
     */
    private static function nameCandidates(array $strings): array
    {
        $ascii = [];
        $patterns = [];

        foreach ($strings as $string) {
            $lower = mb_strtolower($string);

            if (preg_match('/[^\x00-\x7F]/', $lower) !== 1) {
                $ascii[] = $lower;

                continue;
            }

            $pattern = '';

            foreach (mb_str_split($lower) as $char) {
                $pattern .= strlen($char) === 1 && strpbrk($char, '%_\\') === false ? $char : '_';
            }

            $patterns[] = $pattern;
        }

        return [array_values(array_unique($ascii)), array_values(array_unique($patterns))];
    }

    /**
     * @param  list<string>  $strings
     * @param  list<array{slug: string, name: string, id: int}>  $rows  in term_id order
     * @return array<string, int>
     */
    private static function match(array $strings, array $rows): array
    {
        $found = [];

        foreach ($strings as $string) {
            foreach ($rows as $row) {
                if ($row['slug'] === $string) {
                    $found[$string] = $row['id'];

                    continue 2;
                }
            }

            $forms = array_map('mb_strtolower', self::nameForms($string));

            foreach ($rows as $row) {
                if (in_array(mb_strtolower($row['name']), $forms, true)) {
                    $found[$string] = $row['id'];

                    continue 2;
                }
            }
        }

        return $found;
    }

    /**
     * The terms of the taxonomy, joined to their term_taxonomy rows.
     */
    private static function termsIn(Post $post, string $taxonomy): Builder
    {
        return self::query($post)->from('terms as t')
            ->join('term_taxonomy as tt', 'tt.term_id', '=', 't.term_id')
            ->where('tt.taxonomy', $taxonomy);
    }

    /**
     * @return list<array{slug: string, name: string, id: int}>
     */
    private static function termRows(Builder $query): array
    {
        $rows = [];

        foreach ($query->orderBy('t.term_id')->get(['t.slug', 't.name', 'tt.term_taxonomy_id']) as $row) {
            $row = (array) $row;
            $rows[] = [
                'slug' => (string) $row['slug'],
                'name' => (string) $row['name'],
                'id' => (int) $row['term_taxonomy_id'],
            ];
        }

        return $rows;
    }

    /**
     * Creates the term, unless a term created earlier in this call matches
     * the string (by slug, or by name case-insensitively).
     *
     * @param  list<array{name: string, slug: string, id: int}>  $created
     */
    private static function createOnce(Post $post, string $taxonomy, string $name, array &$created): int
    {
        $match = self::match([$name], $created);

        if (isset($match[$name])) {
            return $match[$name];
        }

        $stored = self::newName($name);
        // The slug is made from the name without tags, with "&" as typed.
        $slug = self::uniqueSlug($post, $taxonomy, self::slug(str_replace('&amp;', '&', $stored)));

        $termId = (int) self::query($post)->from('terms')->insertGetId([
            'name' => $stored,
            'slug' => $slug,
            'term_group' => 0,
        ], 'term_id');

        $id = (int) self::query($post)->from('term_taxonomy')->insertGetId([
            'term_id' => $termId,
            'taxonomy' => $taxonomy,
            'description' => '',
            'parent' => 0,
            'count' => 0,
        ], 'term_taxonomy_id');

        $created[] = ['name' => $stored, 'slug' => $slug, 'id' => $id];

        return $id;
    }

    /**
     * The slug for a new term's name. A name in Latin script uses Laravel's
     * Str::slug ("Café News" -> "cafe-news"). A name with letters of other
     * scripts keeps them, URL-encoded and lowercase, which is how WordPress
     * stores such slugs ("خبر" -> "%d8%ae%d8%a8%d8%b1"). A name that leaves
     * nothing either way (only symbols) is URL-encoded as it is, with
     * whitespace turned into "-".
     */
    private static function slug(string $name): string
    {
        $name = trim($name);

        if (preg_match('/[^\p{Latin}\P{L}]/u', $name) !== 1) {
            // "@" is dropped, not spelled "at". Str::slug's $dictionary
            // parameter is missing from early illuminate 9 releases, so the
            // sign is removed before slugging.
            $slug = Str::slug(str_replace('@', '', $name));

            if ($slug !== '') {
                return $slug;
            }
        }

        $slug = (string) preg_replace('/[^\p{L}\p{M}\p{N}\s-]+/u', '', mb_strtolower($name));
        $slug = trim((string) preg_replace('/[\s-]+/u', '-', $slug), '-');

        if ($slug === '') {
            $slug = (string) preg_replace('/\s+/u', '-', $name);
        }

        return strtolower(rawurlencode($slug));
    }

    /**
     * The slug, or the slug with -2, -3... when a term of the taxonomy has
     * it, cut to fit the terms.slug column.
     */
    private static function uniqueSlug(Post $post, string $taxonomy, string $slug): string
    {
        $candidate = self::fit($slug, self::SLUG_LENGTH);

        for ($n = 2; self::termsIn($post, $taxonomy)->where('t.slug', $candidate)->exists(); $n++) {
            $suffix = '-'.$n;
            $candidate = self::fit($slug, self::SLUG_LENGTH - strlen($suffix)).$suffix;
        }

        return $candidate;
    }

    /**
     * The slug cut to at most $length characters, at a character boundary,
     * so a URL-encoded character (%d8%ae) is never split.
     */
    private static function fit(string $slug, int $length): string
    {
        if (strlen($slug) <= $length) {
            return $slug;
        }

        $fitted = '';

        foreach (mb_str_split(rawurldecode($slug)) as $char) {
            $encoded = strtolower(rawurlencode($char));

            if (strlen($fitted) + strlen($encoded) > $length) {
                break;
            }

            $fitted .= $encoded;
        }

        return rtrim($fitted, '-');
    }

    /**
     * The post's links in the taxonomy, as term_taxonomy_ids.
     *
     * @return list<int>
     */
    private static function existingLinks(Post $post, int $objectId, string $taxonomy): array
    {
        $ids = self::query($post)->from('term_relationships as tr')
            ->join('term_taxonomy as tt', 'tt.term_taxonomy_id', '=', 'tr.term_taxonomy_id')
            ->where('tr.object_id', $objectId)
            ->where('tt.taxonomy', $taxonomy)
            ->pluck('tr.term_taxonomy_id')
            ->all();

        return array_values(array_map('intval', $ids));
    }

    /**
     * A fresh query on the post's connection that writes its table prefix.
     */
    private static function query(Model $context): Builder
    {
        return $context->newQueryWithoutScopes()->getQuery()->newQuery();
    }
}
