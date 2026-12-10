<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Posts;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;

/**
 * findByPath() on the content fixture, against the page each path gave in
 * WordPress (tests/fixtures/content/paths.json).
 */
class FindByPathTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Database::reset();
        Database::connect($this->connectionParams($this->fixture('content')));
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-024
     *
     * @dataProvider samples
     */
    #[Group('TC-024')]
    #[DataProvider('samples')]
    public function test_matches_wordpress(string $path, string $type, ?int $expected): void
    {
        $found = Post::findByPath($path, $type);

        $this->assertSame($expected, $found === null ? null : (int) $found->ID);
    }

    /**
     * @group TC-024
     *
     * @dataProvider pageSamples
     */
    #[Group('TC-024')]
    #[DataProvider('pageSamples')]
    public function test_page_class_matches_wordpress(string $path, ?int $expected): void
    {
        $found = Page::findByPath($path);

        $this->assertSame($expected, $found === null ? null : (int) $found->ID);
        if ($found !== null) {
            $this->assertInstanceOf(Page::class, $found);
        }
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_post_defaults_to_pages(): void
    {
        $this->assertSame(46, (int) Post::findByPath('pb-about')?->ID);
        $this->assertSame(58, (int) Post::findByPath('pb-about', ['post'])?->ID);
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_scopes_narrow(): void
    {
        $this->assertSame(48, (int) Page::findByPath('pb-about/pb-draft-child')?->ID);
        $this->assertNull(Page::published()->findByPath('pb-about/pb-draft-child'));
        $this->assertSame(47, (int) Page::published()->findByPath('pb-about/pb-team')?->ID);
        $this->assertNull(Page::published()->findByPath('pb-private'));
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_select_and_limit_do_not_hide_the_page(): void
    {
        $page = Page::select('ID', 'post_title')->findByPath('pb-about/pb-team');
        $this->assertSame(47, (int) $page?->ID);

        $this->assertSame(59, (int) Page::limit(1)->findByPath('pb-about/pb-team/pb-lead')?->ID);
    }

    /**
     * @group TC-024
     */
    #[Group('TC-024')]
    public function test_runs_two_queries(): void
    {
        $connection = (new Page)->getConnection();
        $connection->flushQueryLog();
        $connection->enableQueryLog();

        $page = Page::published()->findByPath('pb-about/pb-team/pb-lead');

        $this->assertSame(59, (int) $page?->ID);
        $this->assertCount(2, $connection->getQueryLog());
        $connection->disableQueryLog();
    }

    /**
     * @return iterable<string, array{string, string, ?int}>
     */
    public static function samples(): iterable
    {
        foreach (self::recorded() as $sample) {
            yield $sample['name'] => [$sample['path'], $sample['type'], $sample['expected_id']];
        }
    }

    /**
     * @return iterable<string, array{string, ?int}>
     */
    public static function pageSamples(): iterable
    {
        foreach (self::recorded() as $sample) {
            if ($sample['type'] === 'page') {
                yield $sample['name'] => [$sample['path'], $sample['expected_id']];
            }
        }
    }

    /**
     * @return list<array{name: string, path: string, type: string, expected_id: ?int}>
     */
    private static function recorded(): array
    {
        $file = dirname(__DIR__, 2).'/fixtures/content/paths.json';
        /** @var array{samples: list<array{name: string, path: string, type: string, expected_id: ?int}>} $recorded */
        $recorded = json_decode((string) file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);

        return $recorded['samples'];
    }
}
