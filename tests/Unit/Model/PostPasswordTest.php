<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Post::hasPassword() and Post::checkPassword() against the plain-text post_password column.
 */
class PostPasswordTest extends TestCase
{
    /**
     * @group TC-027
     */
    #[Group('TC-027')]
    public function test_matching_password_passes_and_others_fail(): void
    {
        $post = $this->post('abc');

        $this->assertTrue($post->hasPassword());
        $this->assertTrue($post->checkPassword('abc'));
        $this->assertFalse($post->checkPassword('x'));
        $this->assertFalse($post->checkPassword(''));
        $this->assertFalse($post->checkPassword('ABC'));
        $this->assertFalse($post->checkPassword('abc '));
        $this->assertFalse($post->checkPassword('ab'));
    }

    /**
     * @group TC-027
     */
    #[Group('TC-027')]
    public function test_post_without_password(): void
    {
        $post = $this->post('');

        $this->assertFalse($post->hasPassword());
        $this->assertFalse($post->checkPassword(''));
        $this->assertFalse($post->checkPassword('abc'));

        $unset = new Post;
        $this->assertFalse($unset->hasPassword());
        $this->assertFalse($unset->checkPassword(''));
    }

    /**
     * @group TC-027
     */
    #[Group('TC-027')]
    public function test_zero_is_a_password(): void
    {
        $post = $this->post('0');

        $this->assertTrue($post->hasPassword());
        $this->assertTrue($post->checkPassword('0'));
        $this->assertFalse($post->checkPassword(''));
        $this->assertFalse($post->checkPassword('00'));
    }

    /**
     * @group TC-027
     */
    #[Group('TC-027')]
    public function test_null_or_non_string_stored_value_never_matches(): void
    {
        $null = new Post;
        $null->setRawAttributes(['post_password' => null]);
        $this->assertFalse($null->hasPassword());
        $this->assertFalse($null->checkPassword(''));

        $number = new Post;
        $number->setRawAttributes(['post_password' => 123]);
        $this->assertFalse($number->hasPassword());
        $this->assertFalse($number->checkPassword('123'));

        $array = new Post;
        $array->setRawAttributes(['post_password' => ['abc']]);
        $this->assertFalse($array->hasPassword());
        $this->assertFalse($array->checkPassword('abc'));
    }

    private function post(string $password): Post
    {
        // post_password is not mass assignable, as in Corcel.
        $post = new Post;
        $post->post_password = $password;

        return $post;
    }
}
