<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * Post::hasPassword() and Post::checkPassword() against the plain-text
 * post_password column, and post_password_required() as recorded from
 * WordPress (tests/fixtures/content/passwords.json).
 */
class PostPasswordTest extends TestCase
{
    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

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
    public function test_zero_is_no_password_as_in_wordpress(): void
    {
        // Recorded: post_password_required() is false for a stored "0".
        $post = $this->post('0');

        $this->assertFalse($post->hasPassword());
        $this->assertFalse($post->checkPassword('0'));
        $this->assertFalse($post->checkPassword(''));

        $this->assertTrue($this->post('00')->hasPassword());
        $this->assertTrue($this->post('00')->checkPassword('00'));
        $this->assertTrue($this->post(' ')->hasPassword());
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function recordedSamples(): array
    {
        $data = json_decode((string) file_get_contents(dirname(__DIR__, 2).'/fixtures/content/passwords.json'), true, 512, JSON_THROW_ON_ERROR);
        $cases = [];

        foreach ($data['samples'] as $sample) {
            $cases[(string) $sample['name']] = [(string) $sample['stored'], (bool) $sample['required']];
        }

        return $cases;
    }

    /**
     * hasPassword() gives what post_password_required() gave on WordPress
     * without a password cookie.
     *
     * @group TC-027
     *
     * @dataProvider recordedSamples
     */
    #[Group('TC-027')]
    #[DataProvider('recordedSamples')]
    public function test_has_password_matches_wordpress(string $stored, bool $required): void
    {
        $this->assertSame($required, $this->post($stored)->hasPassword());
        $this->assertSame($required, $this->post($stored)->checkPassword($stored));
    }

    /**
     * @group TC-027
     */
    #[Group('TC-027')]
    public function test_recording_covers_no_password_zero_and_a_password(): void
    {
        $this->assertSame(['none', 'zero', 'abc'], array_keys(self::recordedSamples()));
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

    /**
     * A post loaded without post_password must not pass as unprotected.
     *
     * @group TC-027
     */
    #[Group('TC-027')]
    public function test_loaded_post_without_the_column_throws(): void
    {
        $capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($capsule->getConnection('wordpress')->getPdo());
        $capsule->getConnection('wordpress')->table('posts')->insert([
            'ID' => 5, 'post_title' => 'Secret', 'post_content' => 'Hidden', 'post_name' => 'secret', 'post_status' => 'publish',
            'post_type' => 'post', 'post_password' => 'abc', 'post_parent' => 0, 'guid' => '', 'post_mime_type' => '',
        ]);

        $full = Post::query()->find(5);
        $this->assertInstanceOf(Post::class, $full);
        $this->assertTrue($full->hasPassword());
        $this->assertTrue($full->checkPassword('abc'));

        $partial = Post::query()->select('ID', 'post_content')->find(5);
        $this->assertInstanceOf(Post::class, $partial);

        try {
            $partial->hasPassword();
            $this->fail('hasPassword() on a post loaded without post_password must throw.');
        } catch (LogicException $e) {
            $this->assertSame('Post 5 has no post_password attribute (select it, or refresh the model).', $e->getMessage());
        }

        $this->expectException(LogicException::class);
        $partial->checkPassword('abc');
    }

    private function post(string $password): Post
    {
        // post_password is not mass assignable, as in Corcel.
        $post = new Post;
        $post->post_password = $password;

        return $post;
    }
}
