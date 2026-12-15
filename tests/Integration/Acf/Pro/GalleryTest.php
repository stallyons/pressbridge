<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Gallery;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;

/**
 * Galleries on the acf-pro fixture hold the attachments get_field()
 * returned, in stored order, non-images included and missing IDs dropped.
 */
class GalleryTest extends AcfProTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function postGalleries(): array
    {
        return [
            'images, text and pdf' => ['pbp_gallery'],
            'deleted attachment' => ['pbp_gallery_missing'],
            'saved empty' => ['pbp_gallery_empty'],
        ];
    }

    /**
     * @group TC-096
     *
     * @dataProvider postGalleries
     */
    #[Group('TC-096')]
    #[DataProvider('postGalleries')]
    public function test_gallery_matches_get_field(string $field): void
    {
        $gallery = $this->post('pbp-gallery')->acf->{$field};

        $this->assertInstanceOf(Gallery::class, $gallery);
        $this->assertMatchesGetField($this->expected('posts', 'pbp-gallery', $field), $gallery);
    }

    /**
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_items_are_images_and_files(): void
    {
        $attachments = $this->manifest()['attachments'] ?? null;
        $this->assertIsArray($attachments);

        $gallery = $this->post('pbp-gallery')->acf->pbp_gallery;

        $this->assertInstanceOf(Gallery::class, $gallery);
        $this->assertSame(
            [$attachments['image2'], $attachments['text'], $attachments['image1'], $attachments['pdf']],
            $gallery->map(fn (Image|File $item): int => (int) $item->attachment->ID)->all()
        );
        $this->assertSame([Image::class, File::class, Image::class, File::class], $this->classes($gallery));
        $this->assertSame('application/pdf', $gallery[3]->mime_type);
        $this->assertTrue($this->post('pbp-gallery')->acf->pbp_gallery_empty->isEmpty());
    }

    /**
     * @group TC-096
     */
    #[Group('TC-096')]
    public function test_term_user_and_comment_galleries_match_get_field(): void
    {
        $term = Term::query()->where('slug', 'pb-news')->first();
        $this->assertInstanceOf(Term::class, $term);
        $this->assertInstanceOf(Gallery::class, $term->acf->pbp_term_gallery);
        $this->assertMatchesGetField($this->expected('terms', 'pb-news', 'pbp_term_gallery'), $term->acf->pbp_term_gallery);

        $user = User::query()->where('user_login', 'editor1')->first();
        $this->assertInstanceOf(User::class, $user);
        $this->assertInstanceOf(Gallery::class, $user->acf->pbp_user_gallery);
        $this->assertMatchesGetField($this->expected('users', 'editor1', 'pbp_user_gallery'), $user->acf->pbp_user_gallery);

        $comment = Comment::query()->orderBy('comment_ID')->first();
        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertInstanceOf(Gallery::class, $comment->acf->pbp_comment_gallery);
        $this->assertMatchesGetField($this->expected('comments', 'first', 'pbp_comment_gallery'), $comment->acf->pbp_comment_gallery);
    }

    /**
     * @return list<class-string>
     */
    private function classes(Gallery $gallery): array
    {
        return array_values(array_map(static fn (object $item): string => get_class($item), $gallery->all()));
    }
}
