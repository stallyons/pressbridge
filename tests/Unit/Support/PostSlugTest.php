<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Support;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Support\PostSlug;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class PostSlugTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->capsule->getConnection('wordpress')->getPdo());
    }

    protected function tearDown(): void
    {
        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    private function insert(int $id, string $type, string $name): void
    {
        $this->capsule->getConnection('wordpress')->table('posts')->insert([
            'ID' => $id, 'post_type' => $type, 'post_name' => $name, 'post_status' => 'publish',
        ]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function titles(): array
    {
        return [
            'prefixed at sign' => ['PB Email @ Work', 'pb-email-work'],
            'prefixed other script' => ['PB خبر', 'pb-%d8%ae%d8%a8%d8%b1'],
            'accents' => ['PB Café Crème', 'pb-cafe-creme'],
            'quotes' => ['PB "Quoted" Name', 'pb-quoted-name'],
            'html tags' => ['PB Arts & Crafts <b>bold</b>', 'pb-arts-crafts-bold'],
        ];
    }

    /**
     * @dataProvider titles
     */
    #[DataProvider('titles')]
    public function test_from_title(string $title, string $expected): void
    {
        $this->assertSame($expected, PostSlug::fromTitle($title));
    }

    public function test_from_title_latin(): void
    {
        $this->assertSame('hello-world', PostSlug::fromTitle('Hello World!'));
        $this->assertSame('email-work', PostSlug::fromTitle('Email @ Work'));
    }

    public function test_from_title_other_script(): void
    {
        $this->assertSame('%d8%ae%d8%a8%d8%b1', PostSlug::fromTitle('خبر'));
    }

    public function test_unique_slug_suffixes(): void
    {
        $this->insert(1, 'post', 'hello');
        $this->insert(2, 'post', 'hello-2');
        $this->insert(3, 'page', 'about');

        $new = new Post(['post_type' => 'post']);
        $this->assertSame('hello-3', PostSlug::unique($new, 'hello'));
        $this->assertSame('fresh', PostSlug::unique($new, 'fresh'));

        $own = Post::withoutGlobalScopes()->findOrFail(1);
        $this->assertSame('hello', PostSlug::unique($own, 'hello'));

        $page = new Post(['post_type' => 'page']);
        $this->assertSame('hello', PostSlug::unique($page, 'hello'));
        $this->assertSame('about-2', PostSlug::unique($page, 'about'));
    }

    public function test_unique_reads_the_posts_own_table_set(): void
    {
        $pdo = $this->capsule->getConnection('wordpress')->getPdo();
        WordPressSchema::create($pdo, 'wp_2_');
        $this->insert(1, 'post', 'hello');
        $pdo->exec("INSERT INTO wp_2_posts (ID, post_type, post_name, post_status) VALUES (5, 'post', 'only-two', 'publish')");

        $two = (new Post(['post_type' => 'post']))->setTablePrefix('wp_2_');
        $this->assertSame('hello', PostSlug::unique($two, 'hello'));
        $this->assertSame('only-two-2', PostSlug::unique($two, 'only-two'));

        $main = new Post(['post_type' => 'post']);
        $this->assertSame('hello-2', PostSlug::unique($main, 'hello'));
        $this->assertSame('only-two', PostSlug::unique($main, 'only-two'));
    }

    public function test_slug_fits_200(): void
    {
        $long = str_repeat('a', 200);
        $this->assertSame(200, strlen(PostSlug::fromTitle(str_repeat('a', 300))));

        $this->insert(1, 'post', $long);
        $unique = PostSlug::unique(new Post(['post_type' => 'post']), $long);
        $this->assertSame(str_repeat('a', 198).'-2', $unique);

        $encoded = PostSlug::fromTitle(str_repeat('خ', 100));
        $this->assertLessThanOrEqual(200, strlen($encoded));
        $this->assertMatchesRegularExpression('/^(%[0-9a-f]{2})+$/', $encoded);
    }

    public function test_guid_per_type(): void
    {
        $home = 'http://pressbridge.test/';
        $make = static function (string $type): Post {
            $post = new Post(['post_type' => $type]);
            $post->setAttribute('ID', 7);

            return $post;
        };

        $this->assertSame('http://pressbridge.test/?p=7', PostSlug::guid($make('post'), $home));
        $this->assertSame('http://pressbridge.test/?page_id=7', PostSlug::guid($make('page'), $home));
        $this->assertSame('http://pressbridge.test/?attachment_id=7', PostSlug::guid($make('attachment'), $home));
        $this->assertSame('http://pressbridge.test/?post_type=book&p=7', PostSlug::guid($make('book'), $home));
    }
}
