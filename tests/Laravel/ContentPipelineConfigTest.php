<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Content\Pipeline;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Unit\Content\Fixtures\ShoutStep;

/**
 * The content pipeline from Laravel's config.
 */
class ContentPipelineConfigTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();
        Pipeline::useSteps(null);
    }

    protected function tearDown(): void
    {
        Pipeline::useSteps(null);
        parent::tearDown();
    }

    private function postWith(string $content): Post
    {
        $post = new Post;
        $post->setRawAttributes(['post_content' => $content]);

        return $post;
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_config_pipeline(): void
    {
        // The package config ships the default order.
        $this->assertSame(['blocks', 'shortcodes', 'autop'], config('pressbridge.content.pipeline'));
        $this->assertSame("<p>Hello</p>\n", $this->postWith('Hello')->rendered_content);

        config(['pressbridge.content.pipeline' => ['autop', ShoutStep::class]]);
        $this->assertSame(['autop', ShoutStep::class], Pipeline::steps());
        $this->assertSame("<P>HELLO</P>\n", $this->postWith('Hello')->rendered_content);

        // Steps set at runtime win over the config.
        Pipeline::useSteps(['blocks']);
        $this->assertSame('Hello', $this->postWith('Hello')->rendered_content);

        Pipeline::useSteps(null);
        $this->assertSame("<P>HELLO</P>\n", $this->postWith('Hello')->rendered_content);
    }

    /**
     * @group TC-085
     */
    #[Group('TC-085')]
    public function test_config_pipeline_must_be_a_list(): void
    {
        config(['pressbridge.content.pipeline' => 'autop']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('pressbridge.content.pipeline');

        $this->postWith('Hello')->rendered_content;
    }
}
