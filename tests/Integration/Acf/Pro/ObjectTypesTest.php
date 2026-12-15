<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration\Acf\Pro;

use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Field\Gallery;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Model\Category;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;

/**
 * Terms, users and comments read repeaters, flexible content and galleries
 * from their own meta tables, as get_field() returned them; all() lists
 * containers, never their sub-fields.
 */
class ObjectTypesTest extends AcfProTestCase
{
    /**
     * @group TC-129
     */
    #[Group('TC-129')]
    public function test_term_fields_match_get_field(): void
    {
        $term = Term::query()->where('slug', 'pb-news')->first();
        $this->assertInstanceOf(Term::class, $term);
        $this->assertFields($term->acf, 'terms', 'pb-news', 'pbp_term', 'term');

        $category = Category::query()->where('term_id', $term->term_id)->first();
        $this->assertInstanceOf(Category::class, $category);
        $this->assertFields($category->acf, 'terms', 'pb-news', 'pbp_term', 'term');
    }

    /**
     * @group TC-129
     */
    #[Group('TC-129')]
    public function test_user_fields_match_get_field(): void
    {
        $user = User::query()->where('user_login', 'editor1')->first();
        $this->assertInstanceOf(User::class, $user);
        $this->assertFields($user->acf, 'users', 'editor1', 'pbp_user', 'user');
    }

    /**
     * @group TC-129
     */
    #[Group('TC-129')]
    public function test_comment_fields_match_get_field(): void
    {
        // "first" in the manifest is the first fixture comment.
        $comment = Comment::query()->orderBy('comment_ID')->first();
        $this->assertInstanceOf(Comment::class, $comment);
        $this->assertFields($comment->acf, 'comments', 'first', 'pbp_comment', 'comment');
    }

    /**
     * @group TC-129
     */
    #[Group('TC-129')]
    public function test_all_includes_containers_not_sub_fields(): void
    {
        $all = $this->post('pbp-repeater')->acf->all();

        $this->assertArrayHasKey('pbp_team', $all);
        $this->assertInstanceOf(Collection::class, $all['pbp_team']);
        $this->assertSame([], array_values(array_filter(
            array_keys($all),
            static fn (string $name): bool => str_starts_with($name, 'pbp_team_')
        )));

        $clone = $this->post('pbp-clone')->acf->all();

        $this->assertArrayHasKey('c_text', $clone);
        $this->assertSame('PB seo text', $clone['c_text']);
    }

    /**
     * The repeater, flexible content and gallery of one object, each typed
     * and matching what get_field() returned.
     */
    private function assertFields(AdvancedCustomFields $acf, string $kind, string $object, string $prefix, string $label): void
    {
        $rows = $acf->{$prefix.'_rows'};
        $this->assertInstanceOf(Collection::class, $rows);
        $this->assertContainsOnlyInstancesOf(Row::class, $rows);
        $this->assertSame("PB {$label}1", $rows[1]->t);
        $this->assertMatchesGetField($this->expected($kind, $object, $prefix.'_rows'), $rows);

        $layouts = $acf->{$prefix.'_layouts'};
        $this->assertInstanceOf(Collection::class, $layouts);
        $this->assertContainsOnlyInstancesOf(Layout::class, $layouts);
        $this->assertSame('a', $layouts[0]->layout());
        $this->assertSame("PB {$label} a", $layouts[0]->t);
        $this->assertMatchesGetField($this->expected($kind, $object, $prefix.'_layouts'), $layouts);

        $gallery = $acf->{$prefix.'_gallery'};
        $this->assertInstanceOf(Gallery::class, $gallery);
        $this->assertCount(2, $gallery);
        $this->assertMatchesGetField($this->expected($kind, $object, $prefix.'_gallery'), $gallery);
    }
}
