<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Types;
use Stallyons\PressBridge\Acf\Value\Group as GroupValue;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Attachment;
use Stallyons\PressBridge\Model\Option;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;

/**
 * The object field types (image, file, post_object, relationship,
 * page_link, taxonomy, user) and groups on the acf fixture.
 */
class ObjectFieldsTest extends IntegrationTestCase
{
    /** @var array<string, mixed> */
    private array $manifest = [];

    protected function setUp(): void
    {
        parent::setUp();
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor(null);

        $fixture = $this->fixture('acf');
        $this->manifest = $fixture->manifest();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
    }

    protected function tearDown(): void
    {
        Acf::flush();
        Acf::forgetFieldGroups();
        Acf::useJsonPaths([]);
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    private function featured(): Post
    {
        $post = Post::query()->where('post_name', 'pb-post-featured')->first();
        $this->assertInstanceOf(Post::class, $post);

        return $post;
    }

    private function postId(string $slug): int
    {
        $id = $this->manifest['posts'][$slug]['id'] ?? null;
        $this->assertIsInt($id);

        return $id;
    }

    private function attachmentId(string $slug): int
    {
        $id = $this->manifest['attachments'][$slug] ?? null;
        $this->assertIsInt($id);

        return $id;
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_image(): void
    {
        $image = $this->featured()->acf->pb_image;

        $this->assertInstanceOf(Image::class, $image);
        $this->assertInstanceOf(Attachment::class, $image->attachment);
        $this->assertSame($this->attachmentId('pb-acf-image'), $image->attachment->ID);
        $this->assertSame(2, $image->width);
        $this->assertSame(2, $image->height);
        $this->assertSame('pb-acf-image.png', $image->filename);
        $this->assertSame('image/png', $image->mime_type);
        $this->assertSame($image->attachment->guid, $image->url);
        $this->assertSame($image->url, (string) $image);

        // The fixture records no intermediate sizes: size() is the image itself.
        $this->assertSame($image, $image->size('thumbnail'));

        $term = Term::query()->where('slug', 'pb-news')->first();
        $this->assertInstanceOf(Term::class, $term);
        $termImage = $term->acf->image('pb_term_image');
        $this->assertInstanceOf(Image::class, $termImage);
        $this->assertSame($image->attachment->ID, $termImage->attachment->ID);
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_file(): void
    {
        $file = $this->featured()->acf->pb_file;

        $this->assertInstanceOf(File::class, $file);
        $this->assertSame($this->attachmentId('pb-acf-file'), $file->attachment->ID);
        $this->assertSame('text/plain', $file->mime_type);
        $this->assertStringEndsWith('.txt', $file->filename);
        $this->assertSame('PB ACF File', $file->title);
        $this->assertSame($file->url, (string) $file);
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_post_object_and_relationship(): void
    {
        $acf = $this->featured()->acf;
        $target = $this->manifest['acf']['relationship_target'];
        $this->assertIsInt($target);

        $post = $acf->pb_post_object;
        $this->assertInstanceOf(Post::class, $post);
        $this->assertSame($target, $post->ID);

        $related = $acf->pb_relationship;
        $this->assertInstanceOf(Collection::class, $related);
        $this->assertSame([$target, $this->postId('pb-post-sticky')], $related->pluck('ID')->all());

        $user = $acf->pb_user;
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('author1', $user->user_login);
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_taxonomy_field(): void
    {
        $terms = $this->featured()->acf->pb_taxonomy;

        $this->assertInstanceOf(Collection::class, $terms);
        $this->assertContainsOnlyInstancesOf(Term::class, $terms);
        $this->assertSame([2, 3], $terms->pluck('term_id')->all());
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_page_link(): void
    {
        $home = Option::get('home');
        $this->assertIsString($home);

        $acf = $this->featured()->acf;

        $this->assertSame(rtrim($home, '/').'/?page_id='.$this->postId('pb-parent-page'), $acf->pb_page_link);

        $page = $acf->postObject('pb_page_link');
        $this->assertInstanceOf(Post::class, $page);
        $this->assertSame($this->postId('pb-parent-page'), $page->ID);
        $this->assertSame('page', $page->post_type);
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_group(): void
    {
        $group = $this->featured()->acf->pb_group;

        $this->assertInstanceOf(GroupValue::class, $group);
        $this->assertSame('PB group title', $group->pb_group_title);
        $this->assertSame(3, $group['pb_group_count']);
        $this->assertSame(['pb_group_title' => 'PB group title', 'pb_group_count' => 3], $group->toArray());
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_missing_targets(): void
    {
        $post = $this->featured();
        $reader = $post->acf;
        $target = $this->manifest['acf']['relationship_target'];

        $this->assertNull(Types::cast('post_object', '999999', ['type' => 'post_object'], $post, $reader));
        $this->assertNull(Types::cast('image', '999999', ['type' => 'image'], $post, $reader));
        $this->assertNull(Types::cast('file', '999999', ['type' => 'file'], $post, $reader));
        $this->assertNull(Types::cast('user', '999999', ['type' => 'user'], $post, $reader));
        $this->assertNull(Types::cast('page_link', '999999', ['type' => 'page_link'], $post, $reader));

        $related = Types::cast('relationship', [(string) $target, '999999'], ['type' => 'relationship'], $post, $reader);
        $this->assertInstanceOf(Collection::class, $related);
        $this->assertSame([$target], $related->pluck('ID')->all());
    }

    /**
     * Multiple values, the page_link rules for posts and archive URLs, and
     * the null-definition defaults of the typed helpers.
     *
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_multiple_values_and_page_link_rules(): void
    {
        $post = $this->featured();
        $reader = $post->acf;
        $home = rtrim((string) Option::get('home'), '/');
        $sticky = $this->postId('pb-post-sticky');
        $page = $this->postId('pb-parent-page');

        $this->assertSame(
            [$home.'/?p='.$sticky, 'https://example.com/archive', $home.'/?page_id='.$page],
            Types::cast('page_link', [(string) $sticky, 'https://example.com/archive', '999999', (string) $page], ['type' => 'page_link', 'multiple' => 1], $post, $reader)
        );
        $this->assertSame('https://example.com/archive', Types::cast('page_link', 'https://example.com/archive', ['type' => 'page_link'], $post, $reader));

        $posts = Types::cast('post_object', [(string) $sticky, (string) $page], ['type' => 'post_object', 'multiple' => 1], $post, $reader);
        $this->assertInstanceOf(Collection::class, $posts);
        $this->assertSame([$sticky, $page], $posts->pluck('ID')->all());
        $this->assertSame('page', $posts[1]->post_type);

        $users = Types::cast('user', ['3', '2'], ['type' => 'user', 'multiple' => 1], $post, $reader);
        $this->assertInstanceOf(Collection::class, $users);
        $this->assertSame(['author1', 'editor1'], $users->pluck('user_login')->all());

        $single = Types::cast('taxonomy', '3', ['type' => 'taxonomy', 'field_type' => 'select'], $post, $reader);
        $this->assertInstanceOf(Term::class, $single);
        $this->assertSame(3, $single->term_id);

        // Typed helpers: no definition, so the stored shape decides.
        $this->assertInstanceOf(Collection::class, $reader->postObject('pb_relationship'));
        $this->assertInstanceOf(Post::class, $reader->postObject('pb_post_object'));
        $this->assertInstanceOf(Collection::class, $reader->term('pb_taxonomy'));
        $this->assertInstanceOf(User::class, $reader->user('pb_user'));
    }
}
