<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;

class TermQueriesTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $fixture = $this->fixture('7.1');
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-047
     */
    #[Group('TC-047')]
    public function test_terms_are_found_by_meta_value(): void
    {
        $this->assertSame(['pb-news'], Term::whereMeta('pb_term_note', 'pb term meta value')->pluck('slug')->all());
        $this->assertSame(['pb-news'], Term::inTaxonomy(['category', 'post_tag'])->whereMeta('pb_term_note', 'pb term meta value')->pluck('slug')->all());
        $this->assertSame([], Term::inTaxonomy('post_tag')->whereMeta('pb_term_note', 'pb term meta value')->pluck('slug')->all());
    }
}
