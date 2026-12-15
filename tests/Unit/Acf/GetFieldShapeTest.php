<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Support\Collection;
use Stallyons\PressBridge\Acf\Value\Group;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\Acf\GetFieldShape;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Test helper: turns a PressBridge ACF value into the shape get_field()
 * gives, as the acf-pro manifest records it.
 */
class GetFieldShapeTest extends TestCase
{
    public function test_layout_shape(): void
    {
        $this->markTestIncomplete('needs Value\Layout (Task 6)');

        $this->assertSame(
            ['acf_fc_layout' => 'hero', 'heading' => 'PB Welcome'],
            GetFieldShape::of(new Layout('hero', ['heading' => 'PB Welcome'], 0))
        );
    }

    public function test_numbers_become_strings(): void
    {
        $this->assertSame('42', GetFieldShape::of(42));
        $this->assertSame('1.5', GetFieldShape::of(1.5));
    }

    public function test_models_become_class_and_id(): void
    {
        $post = new Post;
        $post->ID = 7;
        $term = new Term;
        $term->term_id = 3;
        $user = new User;
        $user->ID = 2;

        $this->assertSame(['class' => 'WP_Post', 'id' => 7], GetFieldShape::of($post));
        $this->assertSame(['class' => 'WP_Term', 'id' => 3], GetFieldShape::of($term));
        $this->assertSame(['class' => 'WP_User', 'id' => 2], GetFieldShape::of($user));
    }

    public function test_groups_and_collections_become_arrays(): void
    {
        $post = new Post;
        $post->ID = 9;
        $rows = new Collection([0 => new Group(['name' => 'PB Ann', 'count' => 2, 'links' => new Collection([$post])]), 2 => new Group(['name' => null])]);

        $this->assertSame(
            [0 => ['name' => 'PB Ann', 'count' => '2', 'links' => [['class' => 'WP_Post', 'id' => 9]]], 2 => ['name' => null]],
            GetFieldShape::of($rows)
        );
    }

    public function test_scalars_and_null_stay(): void
    {
        $this->assertSame('PB text', GetFieldShape::of('PB text'));
        $this->assertTrue(GetFieldShape::of(true));
        $this->assertNull(GetFieldShape::of(null));
    }
}
