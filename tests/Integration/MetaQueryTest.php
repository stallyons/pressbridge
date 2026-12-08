<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;

class MetaQueryTest extends IntegrationTestCase
{
    private Fixture $wp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wp = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($this->wp));
        Capsule::connection('wordpress')->beginTransaction();

        foreach (['pb-post-featured' => '5', 'pb-draft-post' => '50', 'pb-parent-page' => '500'] as $slug => $price) {
            $this->addMeta($slug, 'price', $price);
        }
    }

    protected function tearDown(): void
    {
        if (Capsule::connection('wordpress')->transactionLevel() > 0) {
            Capsule::connection('wordpress')->rollBack();
        }

        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function postId(string $slug): int
    {
        return (int) Capsule::connection('wordpress')->table('posts')->where('post_name', $slug)->value('ID');
    }

    private function addMeta(string $slug, string $key, string $value): void
    {
        Capsule::connection('wordpress')->table('postmeta')->insert([
            'post_id' => $this->postId($slug), 'meta_key' => $key, 'meta_value' => $value,
        ]);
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

    /**
     * @group TC-031
     */
    #[Group('TC-031')]
    public function test_numeric_operator_with_cast(): void
    {
        $expected = [$this->postId('pb-draft-post'), $this->postId('pb-parent-page')];
        sort($expected);

        $found = $this->ids(Post::hasMeta('price', 50, '>=', 'NUMERIC')->whereIn('ID', [
            $this->postId('pb-post-featured'), ...$expected,
        ]));

        $this->assertSame($expected, $found);
    }

    /**
     * @group TC-032
     */
    #[Group('TC-032')]
    public function test_in_between_not_exists_match_sql(): void
    {
        $db = Capsule::connection('wordpress');
        // Aliases get the connection prefix, so wrap the column through the grammar.
        $cast = 'CAST('.$db->getQueryGrammar()->wrap('m.meta_value').' AS DECIMAL(20,6))';

        $truth = function (string $condition, array $bindings) use ($db, $cast): array {
            $ids = $db->table('posts as p')
                ->whereExists(fn ($q) => $q->selectRaw('1')->from('postmeta as m')
                    ->whereColumn('m.post_id', 'p.ID')->where('m.meta_key', 'price')
                    ->whereRaw(str_replace('{c}', $cast, $condition), $bindings))
                ->pluck('p.ID')->map(fn ($id): int => (int) $id)->all();
            sort($ids);

            return $ids;
        };

        $in = $truth('{c} IN (?, ?)', [5, 500]);
        $between = $truth('{c} BETWEEN ? AND ?', [6, 600]);
        $this->assertNotSame([], $in);
        $this->assertNotSame([], $between);
        $this->assertSame($in, $this->ids(Post::hasMeta('price', [5, 500], 'IN', 'NUMERIC')));
        $this->assertSame($between, $this->ids(Post::hasMeta('price', [6, 600], 'BETWEEN', 'NUMERIC')));

        $withKey = $db->table('postmeta')->where('meta_key', 'pb_never_set')->pluck('post_id')->all();
        $expected = $db->table('posts')->whereNotIn('ID', $withKey)->pluck('ID')->map(fn ($id): int => (int) $id)->all();
        sort($expected);

        $this->assertSame($expected, $this->ids(Post::hasMeta('pb_never_set', null, 'NOT EXISTS')));
        $this->assertNotSame([], $expected);
    }

    /**
     * @group TC-033
     */
    #[Group('TC-033')]
    public function test_has_meta_like(): void
    {
        $this->addMeta('pb-post-sticky', 'author', 'J. GROSSI');

        $this->assertSame(
            [$this->postId('pb-post-sticky')],
            $this->ids(Post::hasMetaLike('author', 'J%GROSSI')),
        );
    }

    /**
     * @group TC-034
     */
    #[Group('TC-034')]
    public function test_order_by_two_meta_keys(): void
    {
        $slugs = ['pb-post-featured', 'pb-draft-post', 'pb-parent-page', 'pb-post-sticky'];
        $priority = ['2', '1', '2', '1'];
        $title = ['b', 'a', 'a', 'b'];

        foreach ($slugs as $i => $slug) {
            $this->addMeta($slug, 'priority', $priority[$i]);
            $this->addMeta($slug, 'title', $title[$i]);
        }

        $query = Post::query()->whereIn('ID', array_map(fn (string $slug): int => $this->postId($slug), $slugs))
            ->orderByMeta('priority', 'desc', 'NUMERIC')->orderByMeta('title');

        $expected = array_map(fn (string $slug): int => $this->postId($slug), [$slugs[2], $slugs[0], $slugs[1], $slugs[3]]);

        $this->assertSame($expected, $query->pluck('ID')->map(fn ($id): int => (int) $id)->all());
        $this->assertStringContainsString('pb_m1', $query->toSql());
        $this->assertStringContainsString('pb_m3', $query->toSql());
    }
}
