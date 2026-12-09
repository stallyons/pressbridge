<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Category;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Integration\IntegrationTestCase;

/**
 * Reading ACF fields through $model->acf on the acf fixture.
 */
class ReaderTest extends IntegrationTestCase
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

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_text_and_typed_helpers(): void
    {
        $acf = $this->featured()->acf;

        $this->assertSame('PB text value', $acf->pb_text);
        $this->assertSame('PB text value', $acf->text('pb_text'));
        $this->assertTrue($acf->boolean('pb_true_false'));
        $this->assertSame(42, $acf->number('pb_number'));
        $this->assertSame('green', $acf->pb_select);
        $this->assertSame(['one', 'three'], $acf->pb_checkbox);
        $this->assertSame('https://example.com/pb-link', $acf->pb_link['url']);
        $this->assertEquals(51.5, $acf->pb_google_map['lat']);
        $this->assertSame('#1e73be', $acf->pb_color);
        $this->assertInstanceOf(Carbon::class, $acf->pb_date);
        $this->assertSame('2026-01-15', $acf->pb_date->format('Y-m-d'));
        $this->assertNull($acf->pb_date_empty);
        $this->assertNull($acf->pb_datetime_empty);
    }

    /**
     * Typed helpers cast without a definition, so choice casters get no field.
     *
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_typed_choice_helpers_without_a_definition(): void
    {
        $post = $this->featured();
        FieldDefinitions::ignoreDatabaseFor($post->getConnectionName());

        $this->assertSame('green', $post->acf->select('pb_select'));
        $this->assertSame(['one', 'three'], $post->acf->checkbox('pb_checkbox'));
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_not_an_acf_field_is_null(): void
    {
        $acf = $this->featured()->acf;

        $this->assertNull($acf->nope);
        $this->assertNull($acf->pb_scalar);
        $this->assertFalse($acf->has('pb_scalar'));
        $this->assertFalse($acf->has('nope'));
        $this->assertFalse(isset($acf->nope));
        $this->assertTrue($acf->has('pb_text'));
        $this->assertTrue(isset($acf->pb_text));
        $this->assertSame('42', $acf->raw('pb_number'));
        $this->assertSame('text', $acf->definition('pb_text')['type'] ?? null);
        $this->assertNull($acf->definition('nope'));
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_missing_definition_returns_raw(): void
    {
        $post = $this->featured();
        FieldDefinitions::ignoreDatabaseFor($post->getConnectionName());

        $this->assertSame('42', $post->acf->pb_number);
        $this->assertTrue($post->acf->has('pb_number'));
        $this->assertNull($post->acf->definition('pb_number'));
    }

    /**
     * @group TC-094
     */
    #[Group('TC-094')]
    public function test_all_lists_top_level_fields_typed(): void
    {
        $all = $this->featured()->acf->all();

        $this->assertSame('PB text value', $all['pb_text'] ?? null);
        $this->assertSame(42, $all['pb_number'] ?? null);
        $this->assertArrayHasKey('pb_group', $all);
        $this->assertArrayNotHasKey('pb_group_pb_group_title', $all);
        $this->assertArrayNotHasKey('pb_scalar', $all);
        foreach (array_keys($all) as $name) {
            $this->assertStringStartsNotWith('_', (string) $name);
        }
    }

    /**
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_term_taxonomy_user_comment(): void
    {
        $termId = $this->manifest['terms']['category/pb-news']['term_id'];

        $term = Term::query()->find($termId);
        $this->assertInstanceOf(Term::class, $term);
        $this->assertSame('#dd3333', $term->acf->pb_term_color);

        $category = Category::query()->where('term_id', $termId)->first();
        $this->assertInstanceOf(Category::class, $category);
        $this->assertSame('PB term text', $category->acf->pb_term_text);
        $this->assertFalse($category->acf->pb_term_flag);

        $user = User::query()->find($this->manifest['users']['editor1']['id']);
        $this->assertInstanceOf(User::class, $user);
        $this->assertSame('PB user text', $user->acf->pb_user_text);
        $this->assertSame('20251231', $user->acf->pb_user_date->format('Ymd'));

        // "comment:1" in the manifest is the first fixture comment.
        $comment = Comment::query()->orderBy('comment_ID')->first();
        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertSame('3', $comment->acf->pb_comment_rating);
    }

    /**
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_partial_meta_load(): void
    {
        $post = Post::query()->withMeta(['pb_text'])->where('post_name', 'pb-post-featured')->first();
        $this->assertInstanceOf(Post::class, $post);

        $this->assertSame('PB text value', $post->acf->pb_text);
    }

    /**
     * @group TC-100
     */
    #[Group('TC-100')]
    public function test_query_count_is_fixed_for_collections(): void
    {
        $connection = Capsule::connection('wordpress');
        $connection->enableQueryLog();

        $posts = Post::query()->with('meta')->orderBy('ID')->take(20)->get();
        $this->assertContains($this->manifest['posts']['pb-post-featured']['id'], $posts->modelKeys());
        $connection->flushQueryLog();
        foreach ($posts as $post) {
            $post->acf->pb_text;
        }
        $a = count($connection->getQueryLog());

        Acf::flush();
        $posts = Post::query()->with('meta')->orderBy('ID')->take(20)->get();
        $connection->flushQueryLog();
        $fields = ['pb_text', 'pb_textarea', 'pb_number', 'pb_range', 'pb_email', 'pb_url', 'pb_select', 'pb_checkbox', 'pb_true_false', 'pb_date'];
        foreach ($posts as $post) {
            foreach ($fields as $field) {
                $post->acf->{$field};
            }
        }
        $b = count($connection->getQueryLog());

        $this->assertSame(1, $a, 'the definitions query only');
        $this->assertSame($a, $b);
        $this->assertLessThanOrEqual(1, $b);
    }
}
