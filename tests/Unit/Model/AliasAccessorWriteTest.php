<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\CustomLink;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * An accessor over an inherited alias does not turn writes to that alias
 * into column writes: only an explicit set mutator does.
 */
class AliasAccessorWriteTest extends TestCase
{
    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_custom_link_url_write_stays_a_raw_attribute(): void
    {
        $link = new CustomLink;
        $link->url = 'https://example.test/';

        $this->assertSame('https://example.test/', $link->getAttributes()['url']);
        $this->assertArrayNotHasKey('guid', $link->getAttributes());
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_attachment_url_write_stays_a_raw_attribute(): void
    {
        $attachment = new Attachment;
        $attachment->url = 'https://example.test/a.jpg';

        $this->assertSame('https://example.test/a.jpg', $attachment->getAttributes()['url']);
        $this->assertArrayNotHasKey('guid', $attachment->getAttributes());
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_post_url_alias_without_accessor_still_writes_guid(): void
    {
        $post = new Post;
        $post->url = 'https://example.test/?p=1';

        $this->assertSame('https://example.test/?p=1', $post->getAttributes()['guid']);
        $this->assertArrayNotHasKey('url', $post->getAttributes());
    }
}
