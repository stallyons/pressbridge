<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Media;

use LogicException;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Media\ImageSize;
use Stallyons\PressBridge\Tests\TestCase;

class ImageSizeTest extends TestCase
{
    private function makeSize(): ImageSize
    {
        return new ImageSize('medium', 'http://x.test/a-300x200.jpg', '2024/05/a-300x200.jpg', 300, 200, 'image/jpeg');
    }

    /**
     * @group TC-039
     */
    #[Group('TC-039')]
    public function test_properties_and_array_access_agree(): void
    {
        $size = $this->makeSize();

        foreach (['name' => 'medium', 'url' => 'http://x.test/a-300x200.jpg', 'file' => '2024/05/a-300x200.jpg', 'width' => 300, 'height' => 200, 'mime_type' => 'image/jpeg'] as $key => $value) {
            $this->assertSame($value, $size->$key);
            $this->assertSame($value, $size[$key]);
            $this->assertTrue(isset($size->$key));
            $this->assertTrue(isset($size[$key]));
        }
        $this->assertSame('image/jpeg', $size['mime-type']);
        $this->assertFalse(isset($size->nope));
    }

    /**
     * @group TC-039
     */
    #[Group('TC-039')]
    public function test_is_immutable(): void
    {
        $size = $this->makeSize();

        foreach ([
            function () use ($size) {
                $size->url = 'x';
            },
            function () use ($size) {
                $size['url'] = 'x';
            },
            function () use ($size) {
                unset($size['url']);
            },
        ] as $write) {
            try {
                $write();
                $this->fail('Expected LogicException');
            } catch (LogicException $e) {
                $this->assertSame('http://x.test/a-300x200.jpg', $size->url);
            }
        }
    }

    /**
     * @group TC-039
     */
    #[Group('TC-039')]
    public function test_to_array_json_and_string(): void
    {
        $size = new ImageSize('full', 'http://x.test/a.pdf', 'a.pdf', null, null, null);
        $expected = ['name' => 'full', 'url' => 'http://x.test/a.pdf', 'file' => 'a.pdf', 'width' => null, 'height' => null, 'mime_type' => null];

        $this->assertSame($expected, $size->toArray());
        $this->assertSame(json_encode($expected), json_encode($size));
        $this->assertSame('http://x.test/a.pdf', (string) $size);
    }

    /**
     * @group TC-039
     */
    #[Group('TC-039')]
    public function test_non_string_offsets_read_as_missing(): void
    {
        $size = $this->makeSize();

        $this->assertFalse(isset($size[0]));
        $this->assertNull($size[0]);
        $this->assertFalse(isset($size[null]));
        $this->assertNull($size[1.5]);
    }
}
