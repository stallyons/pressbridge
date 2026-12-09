<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Page;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;
use Stallyons\PressBridge\Tests\Support\Models\Book;

class PostTypesTest extends IntegrationTestCase
{
    private Fixture $wp;

    protected function setUp(): void
    {
        parent::setUp();

        $this->wp = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($this->wp));
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-018
     */
    #[Group('TC-018')]
    public function test_book_rows_hydrate_as_mapped_class(): void
    {
        Post::registerPostType('book', Book::class);

        $books = Post::query()->type('book')->published()->get();

        $this->assertCount($this->manifestCount('book', 'publish'), $books);
        $this->assertContainsOnlyInstancesOf(Book::class, $books);
    }

    public function test_page_model_reads_pages(): void
    {
        $this->assertSame($this->manifestCount('page', 'publish'), Page::query()->published()->count());
    }

    private function manifestCount(string $type, string $status): int
    {
        return (int) $this->wp->manifest()['counts']['posts_by_type_status'][$type][$status];
    }
}
