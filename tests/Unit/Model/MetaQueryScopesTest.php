<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class MetaQueryScopesTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        for ($id = 1; $id <= 6; $id++) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_title' => "Post $id", 'post_type' => 'post']);
        }

        $rows = [
            [1, 'price', '5'],
            [2, 'price', '50'],
            [3, 'price', '500'],
            [3, 'featured', '1'],
            [4, 'price', '19.99'],
            [4, 'price', '7'],
            [5, 'color', 'red'],
            [5, 'size', 'M'],
            [5, 'author', 'J. GROSSI'],
            [5, '_thumbnail_id', '9'],
            [6, 'xthumbnailxid', '9'],
            [6, 'date', '2024-03-01'],
            [6, 'authorship', 'J. GROSSI'],
        ];

        foreach ($rows as [$postId, $key, $value]) {
            $this->db()->table('postmeta')->insert(['post_id' => $postId, 'meta_key' => $key, 'meta_value' => $value]);
        }
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    /**
     * @param  Builder<Post>  $query
     * @return list<int>
     */
    private function ids($query): array
    {
        $ids = $query->pluck('ID')->map(fn ($id): int => (int) $id)->all();
        sort($ids);

        return $ids;
    }

    public function test_has_meta_key_only(): void
    {
        $this->assertSame([3], $this->ids(Post::hasMeta('featured')));
    }

    public function test_numeric_operators_with_cast(): void
    {
        $this->assertSame([2, 3], $this->ids(Post::hasMeta('price', 50, '>=', 'NUMERIC')));

        // Without a cast the values compare as text: '7' >= '50' is true. That is why the cast exists.
        $this->assertSame([2, 3, 4], $this->ids(Post::hasMeta('price', '50', '>=')));
    }

    public function test_numeric_strings_are_coerced(): void
    {
        $this->assertSame([2, 3], $this->ids(Post::hasMeta('price', '50', '>=', 'NUMERIC')));
    }

    public function test_in_between_and_array_form(): void
    {
        $this->assertSame([1, 3], $this->ids(Post::hasMeta('price', ['5', '500'], 'IN', 'NUMERIC')));
        $this->assertSame([2, 4], $this->ids(Post::hasMeta('price', [6, 60], 'BETWEEN', 'NUMERIC')));
        $this->assertSame([5], $this->ids(Post::hasMeta(['color' => 'red', 'size' => ['S', 'M']])));
        $this->assertSame([3], $this->ids(Post::hasMeta(['featured'])));
    }

    public function test_negative_operators_use_some_row_semantics(): void
    {
        $this->assertSame([1, 2, 3, 4], $this->ids(Post::hasMeta('price', 7, '!=', 'NUMERIC')));
        $this->assertSame([3, 4], $this->ids(Post::hasMeta('price', [5, 50], 'NOT IN', 'NUMERIC')));
    }

    public function test_numeric_string_key_in_array_form_throws(): void
    {
        try {
            Post::hasMeta(['123' => 'foo']);
            $this->fail('Expected InvalidArgumentException');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('123', $e->getMessage());
        }
    }

    public function test_list_and_mixed_array_forms_still_work(): void
    {
        $this->assertSame([3], $this->ids(Post::hasMeta(['featured', 'price'])));
        $this->assertSame([5], $this->ids(Post::hasMeta(['color' => 'red', '_thumbnail_id'])));
    }

    public function test_doesnt_have_meta(): void
    {
        $this->assertSame([5, 6], $this->ids(Post::query()->doesntHaveMeta('price')));
        $this->assertSame([5, 6], $this->ids(Post::hasMeta('price', null, 'NOT EXISTS')));
    }

    public function test_has_meta_like(): void
    {
        $this->assertSame([5], $this->ids(Post::hasMetaLike('author', 'J%GROSSI')));
        $this->assertSame([5, 6], $this->ids(Post::hasMetaLike('auth%', 'J%GROSSI')));
    }

    public function test_like_keys_without_percent_match_exactly(): void
    {
        $this->assertSame([5], $this->ids(Post::hasMetaLike('_thumbnail_id', '%')));
    }

    public function test_date_cast(): void
    {
        $this->assertSame([6], $this->ids(Post::hasMeta('date', '2024-02-01', '>', 'DATE')));
    }

    public function test_like_key_patterns_work_without_a_value(): void
    {
        $this->assertSame([5, 6], $this->ids(Post::hasMetaLike('auth%')));
        $this->assertSame([5, 6], $this->ids(Post::hasMeta(['auth%'], null, 'LIKE')));
        $this->assertSame([5], $this->ids(Post::hasMetaLike('_thumbnail_id')));
    }

    public function test_not_like_not_between_and_negated_lists(): void
    {
        // NOT LIKE: has the key author with a value not like the pattern. Post 5 is 'J. GROSSI'.
        $this->assertSame([], $this->ids(Post::hasMeta('author', 'J%', 'NOT LIKE')));
        $this->assertSame([5], $this->ids(Post::hasMeta('author', 'X%', 'NOT LIKE')));
        // Prices: 1=5, 2=50, 3=500, 4=19.99 and 7. Outside 6..60: post 1 and post 3 only.
        $this->assertSame([1, 3], $this->ids(Post::hasMeta('price', [6, 60], 'NOT BETWEEN', 'NUMERIC')));
        // Only post 3 has featured.
        $this->assertSame([1, 2, 4, 5, 6], $this->ids(Post::hasMeta(['featured'], null, 'NOT EXISTS')));
        // No price (5, 6) and no featured (all but 3): 5 and 6.
        $this->assertSame([5, 6], $this->ids(Post::query()->doesntHaveMeta(['price', 'featured'])));
    }

    public function test_in_wraps_a_scalar(): void
    {
        $this->assertSame([1], $this->ids(Post::hasMeta('price', '5', 'IN', 'NUMERIC')));
    }

    /**
     * @dataProvider badArguments
     *
     * @param  callable(): mixed  $call
     */
    #[DataProvider('badArguments')]
    public function test_bad_arguments_never_reach_sql(callable $call): void
    {
        $this->db()->enableQueryLog();

        try {
            $call();
            $this->fail('Expected InvalidArgumentException.');
        } catch (InvalidArgumentException) {
            $this->assertSame([], $this->db()->getQueryLog());
        }
    }

    /**
     * @return array<string, array{callable(): mixed}>
     */
    public static function badArguments(): array
    {
        return [
            'operator injection' => [fn () => Post::hasMeta('price', 1, '= 1 OR 1=1 --')->get()],
            'unknown cast' => [fn () => Post::hasMeta('price', 1, '=', 'BINARY')->get()],
            'between with three values' => [fn () => Post::hasMeta('price', [1, 2, 3], 'BETWEEN', 'NUMERIC')->get()],
            'value with array form' => [fn () => Post::hasMeta(['a' => 1], 'x')->get()],
            'array with comparison operator' => [fn () => Post::hasMeta('price', ['a'], '>')->get()],
            'non-numeric under numeric cast' => [fn () => Post::hasMeta('price', 'abc', '>', 'NUMERIC')->get()],
        ];
    }
}
