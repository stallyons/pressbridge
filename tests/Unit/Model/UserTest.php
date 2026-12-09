<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class UserTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());

        $connection = $this->capsule->getConnection('wordpress');
        $connection->table('users')->insert([
            'ID' => 1, 'user_login' => 'ada', 'user_pass' => '$P$Bhash', 'user_nicename' => 'ada-l',
            'user_email' => '  Ada@Example.COM ', 'user_url' => 'https://ada.test',
            'user_registered' => '2026-02-03 04:05:06', 'user_activation_key' => 'key123', 'display_name' => 'Ada',
        ]);
        $connection->table('users')->insert([
            'ID' => 2, 'user_login' => 'bob', 'user_email' => 'bob@example.com',
            'user_registered' => '2026-03-03 04:05:06',
        ]);
        $connection->table('usermeta')->insert([
            ['user_id' => 1, 'meta_key' => 'nickname', 'meta_value' => 'Countess'],
            ['user_id' => 1, 'meta_key' => 'first_name', 'meta_value' => 'Ada'],
            ['user_id' => 1, 'meta_key' => 'last_name', 'meta_value' => 'Lovelace'],
            ['user_id' => 1, 'meta_key' => 'description', 'meta_value' => 'Mathematician'],
        ]);
        $connection->table('posts')->insert([
            ['ID' => 10, 'post_title' => 'One', 'post_author' => 1],
            ['ID' => 11, 'post_title' => 'Two', 'post_author' => 1],
            ['ID' => 12, 'post_title' => 'Three', 'post_author' => 2],
        ]);
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-051
     */
    #[Group('TC-051')]
    public function test_aliases_and_meta(): void
    {
        $user = User::findOrFail(1);

        $this->assertSame('ada', $user->login);
        $this->assertSame('  Ada@Example.COM ', $user->email);
        $this->assertSame('ada-l', $user->slug);
        $this->assertSame('https://ada.test', $user->url);
        $this->assertSame('Countess', $user->meta->nickname);
        $this->assertSame('Countess', $user->nickname);
        $this->assertSame('Ada', $user->first_name);
        $this->assertSame('Lovelace', $user->last_name);
        $this->assertNull(User::findOrFail(2)->nickname);
    }

    /**
     * @group TC-058
     */
    #[Group('TC-058')]
    public function test_description_alias(): void
    {
        $this->assertSame('Mathematician', User::findOrFail(1)->description);
        $this->assertNull(User::findOrFail(2)->description);
    }

    public function test_appends_include_description(): void
    {
        $array = User::findOrFail(1)->toArray();

        foreach (['login', 'email', 'slug', 'url', 'nickname', 'first_name', 'last_name', 'avatar', 'created_at', 'description'] as $key) {
            $this->assertArrayHasKey($key, $array);
        }

        $this->assertSame('Mathematician', $array['description']);
    }

    public function test_appended_meta_aliases_use_eager_loaded_meta(): void
    {
        $connection = $this->capsule->getConnection('wordpress');
        $users = User::query()->with('meta')->get();
        $connection->enableQueryLog();

        $users->toArray();

        $this->assertCount(0, $connection->getQueryLog());
    }

    public function test_secrets_hidden_from_array_and_json(): void
    {
        $user = User::findOrFail(1);

        $this->assertArrayNotHasKey('user_pass', $user->toArray());
        $this->assertArrayNotHasKey('user_activation_key', $user->toArray());
        $this->assertStringNotContainsString('$P$Bhash', $user->toJson());
        $this->assertStringNotContainsString('key123', $user->toJson());
        $this->assertSame('$P$Bhash', $user->user_pass);
    }

    public function test_avatar_url(): void
    {
        $this->assertSame(
            'https://secure.gravatar.com/avatar/'.md5('ada@example.com').'?d=mm',
            User::findOrFail(1)->avatar
        );
    }

    public function test_posts_and_post_author_relations(): void
    {
        $user = User::findOrFail(1);

        $this->assertSame([10, 11], $user->posts->pluck('ID')->map(fn ($id) => (int) $id)->sort()->values()->all());
        $this->assertSame(1, (int) Post::findOrFail(10)->author?->ID);
        $this->assertSame('bob', Post::findOrFail(12)->author?->login);
    }

    public function test_created_at_alias(): void
    {
        $user = User::findOrFail(1);

        $this->assertSame('2026-02-03 04:05:06', $user->created_at->format('Y-m-d H:i:s'));
        $this->assertSame('2026-02-03 04:05:06', $user->user_registered->format('Y-m-d H:i:s'));
        $this->assertNull($user->getUpdatedAtColumn());
    }
}
