<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\RoundTrip;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\Query\Builder as QueryBuilder;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Hashing\WordPressHasher;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Option;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;
use Stallyons\PressBridge\Tests\Support\LaravelGlobals;
use Stallyons\PressBridge\Tests\Support\UsesTestDatabase;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * PressBridge writes; WordPress reads it back. WP-CLI runs in its own
 * container against the fixture database the test loaded, so each check
 * compares what we stored with what WordPress itself returns.
 *
 * Skipped unless PRESSBRIDGE_WP_CLI holds the WP-CLI command line (see
 * tests/tools/roundtrip.php). PRESSBRIDGE_ROUNDTRIP_LABEL picks the fixture
 * (default 7.1). The writes commit: the fixture is imported again by the
 * next PHPUnit process that loads it.
 *
 * @group TC-122
 */
#[Group('TC-122')]
class WordPressRoundTripTest extends TestCase
{
    use UsesTestDatabase;

    /** The site and app time zone during the test: not UTC, no DST. */
    private const TIMEZONE = 'Asia/Karachi';

    private WpCli $wp;

    private Fixture $wpFixture;

    private string $appTimezone = 'UTC';

    protected function setUp(): void
    {
        parent::setUp();

        $wp = WpCli::fromEnv();

        if ($wp === null) {
            $this->markTestSkipped('The WordPress round-trip runs only with '.WpCli::ENV.' set (composer roundtrip <version>).');
        }

        $this->wp = $wp;
        $this->requireTestDatabase();

        // A Laravel app booted earlier in this run (a Testbench test) leaves
        // the paginator's static resolvers pointing at its dead container.
        LaravelGlobals::forgetPaginationResolvers();

        $label = (string) getenv('PRESSBRIDGE_ROUNDTRIP_LABEL');
        $this->wpFixture = $this->fixture($label === '' ? '7.1' : $label);

        Post::clearRegisteredPostTypes();
        HashFormat::flush();
        Database::reset();
        Database::connect($this->connectionParams($this->wpFixture));

        // PressBridge writes dates in the app time zone; a Laravel app for
        // this site runs in the site's zone, which is not UTC here.
        $this->appTimezone = date_default_timezone_get();
        date_default_timezone_set(self::TIMEZONE);
        $this->setOption('timezone_string', self::TIMEZONE);
        $this->setOption('gmt_offset', '5');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->appTimezone);
        HashFormat::flush();
        Post::clearRegisteredPostTypes();
        Database::reset();

        parent::tearDown();
    }

    public function test_wp_cli_reads_the_fixture_database(): void
    {
        $database = trim($this->wp->run(['config', 'get', 'DB_NAME']));
        $prefix = trim($this->wp->run(['config', 'get', 'table_prefix']));

        $this->assertSame(
            $this->wpFixture->database(),
            $database,
            "WP-CLI reads the database \"{$database}\", but the fixture was loaded into \"{$this->wpFixture->database()}\". Create wp-config.php with --dbname={$this->wpFixture->database()}."
        );
        $this->assertSame($this->wpFixture->prefix(), $prefix, 'WP-CLI uses another table prefix than the fixture.');
        $this->assertSame(self::TIMEZONE, trim($this->wp->run(['option', 'get', 'timezone_string'])));
    }

    public function test_posts_round_trip(): void
    {
        $post = Post::compose()
            ->title('Round trip ü€ "quoted"')
            ->content("<p>Round trip body</p>\n<p>Second line ü€</p>")
            ->excerpt('Round trip excerpt')
            ->status('publish')
            ->author($this->userId('admin'))
            ->publishAt('2026-03-01 09:30:00')
            ->save();

        $ours = $this->postRow((int) $post->getKey());
        $theirs = $this->wp->json(['post', 'get', (string) $post->getKey()]);
        $this->assertIsArray($theirs);

        foreach (['post_title', 'post_content', 'post_excerpt', 'post_status', 'post_type', 'post_name', 'post_date', 'post_date_gmt', 'post_modified_gmt', 'guid'] as $column) {
            $this->assertSame((string) $ours[$column], (string) $theirs[$column], "WordPress reads {$column} differently.");
        }

        $this->assertSame((string) $this->userId('admin'), (string) $theirs['post_author']);
        $this->assertSame('Round trip ü€ "quoted"', $theirs['post_title']);
        $this->assertSame('publish', $theirs['post_status']);
        $this->assertSame('2026-03-01 09:30:00', $theirs['post_date']);
        $this->assertNotSame('', (string) $theirs['guid']);

        // post_date_gmt is post_date read in the site's time zone, as WordPress keeps it.
        $siteZone = trim($this->wp->run(['option', 'get', 'timezone_string']));
        $expectedGmt = (new DateTimeImmutable((string) $theirs['post_date'], new DateTimeZone($siteZone)))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d H:i:s');
        $this->assertSame('2026-03-01 04:30:00', $expectedGmt);
        $this->assertSame($expectedGmt, $theirs['post_date_gmt']);

        $listed = $this->wp->json(['post', 'list', '--post__in='.$post->getKey(), '--ignore_sticky_posts=1', '--post_type=post', '--post_status=publish', '--fields=ID,post_name']);
        $this->assertSame([['ID' => (int) $post->getKey(), 'post_name' => (string) $ours['post_name']]], $listed, 'WordPress does not list the new post as published.');
    }

    public function test_post_meta_round_trip(): void
    {
        $values = [
            'pb_rt_string' => 'plain ü€ "text"',
            'pb_rt_int' => 42,
            'pb_rt_list' => [1, 2],
            'pb_rt_nested' => ['a' => ['b' => 'ü€']],
        ];

        $post = $this->publishedPost('Round trip meta', ['meta' => $values]);
        $id = (string) $post->getKey();

        $this->assertSame('plain ü€ "text"', $this->wp->json(['post', 'meta', 'get', $id, 'pb_rt_string']));
        // WordPress stores scalars as strings.
        $this->assertSame('42', $this->wp->json(['post', 'meta', 'get', $id, 'pb_rt_int']));
        $this->assertSame([1, 2], $this->wp->json(['post', 'meta', 'get', $id, 'pb_rt_list']));
        $this->assertSame(['a' => ['b' => 'ü€']], $this->wp->json(['post', 'meta', 'get', $id, 'pb_rt_nested']));
    }

    public function test_thumbnail_round_trip(): void
    {
        $pixel = $this->attachmentId('pb-pixel');
        $post = $this->publishedPost('Round trip thumbnail', ['image' => $pixel]);
        $id = (string) $post->getKey();

        $this->assertSame((string) $pixel, trim($this->wp->run(['post', 'meta', 'get', $id, '_thumbnail_id'])));
        $this->assertSame('attachment', trim($this->wp->run(['post', 'get', (string) $pixel, '--field=post_type'])));
    }

    public function test_terms_and_counts_round_trip(): void
    {
        $this->assertArrayHasKey('category/pb-news', (array) ($this->wpFixture->manifest()['terms'] ?? []), 'The fixture has no pb-news category.');

        // The counts as WordPress reads them before the write (the tag does not exist yet).
        $before = [
            'category' => $this->wpCount('category', 'pb-news'),
            'post_tag' => $this->wpCount('post_tag', 'pb-roundtrip-tag'),
        ];
        $this->assertNotNull($before['category'], 'WordPress does not find the pb-news category.');
        $this->assertNull($before['post_tag'], 'The new tag exists before the write.');

        $post = $this->publishedPost('Round trip terms', ['terms' => [
            ['category', ['pb-news'], false],
            ['post_tag', ['pb-roundtrip-tag'], true],
        ]]);
        $id = (string) $post->getKey();

        $categories = $this->wp->json(['post', 'term', 'list', $id, 'category', '--fields=slug']);
        $tags = $this->wp->json(['post', 'term', 'list', $id, 'post_tag', '--fields=slug']);
        $this->assertSame([['slug' => 'pb-news']], $categories);
        $this->assertSame([['slug' => 'pb-roundtrip-tag']], $tags);

        // Each count went up by exactly one, as WordPress reads it.
        $this->assertSame($before['category'] + 1, $this->wpCount('category', 'pb-news'), 'The pb-news count did not go up by one.');
        $this->assertSame(1, $this->wpCount('post_tag', 'pb-roundtrip-tag'), 'The new tag does not count one post.');

        // The counts we stored are the ones WordPress computes itself.
        $stored = $this->storedCounts((int) $id);
        $this->assertCount(2, $stored);
        $this->wp->run(['term', 'recount', 'category', 'post_tag']);
        $recounted = $this->storedCounts((int) $id);
        $this->assertSame($recounted, $stored, 'WordPress recounts the terms to other numbers than PressBridge stored.');
        $this->assertSame($before['category'] + 1, $recounted['category/pb-news'] ?? null);
        $this->assertSame(1, $recounted['post_tag/pb-roundtrip-tag'] ?? null);
    }

    /**
     * The term's count as WordPress reads it, or null when the term does not exist.
     */
    private function wpCount(string $taxonomy, string $slug): ?int
    {
        $terms = $this->wp->json(['term', 'list', $taxonomy, '--slug='.$slug, '--hide_empty=0', '--fields=count']);
        $this->assertIsArray($terms);

        if ($terms === []) {
            return null;
        }

        $this->assertCount(1, $terms);
        $this->assertIsArray($terms[0]);

        return (int) $terms[0]['count'];
    }

    /**
     * The stored counts of the post's terms, read fresh from the database, by "taxonomy/slug".
     *
     * @return array<string, int>
     */
    private function storedCounts(int $postId): array
    {
        $counts = [];

        $taxonomies = Taxonomy::query()
            ->whereIn('term_taxonomy_id', function (QueryBuilder $query) use ($postId): void {
                $query->select('term_taxonomy_id')->from('term_relationships')->where('object_id', $postId);
            })
            ->with('term')
            ->get();

        foreach ($taxonomies as $taxonomy) {
            $slug = (string) $taxonomy->term?->getAttribute('slug');
            $counts[$taxonomy->getAttribute('taxonomy').'/'.$slug] = (int) $taxonomy->getAttribute('count');
        }

        ksort($counts);

        return $counts;
    }

    public function test_comment_round_trip(): void
    {
        $post = $this->publishedPost('Round trip comment');

        $comment = Comment::compose()
            ->on($post)
            ->author('Round Trip ü', 'roundtrip@example.test', 'https://example.test/rt')
            ->content('A round-trip comment ü€ "quoted"')
            ->approved()
            ->meta(['pb_rt_rating' => 5, 'pb_rt_map' => ['x' => 1, 'y' => ['ü€']]])
            ->save();
        $id = (string) $comment->getKey();

        $theirs = $this->wp->json(['comment', 'get', $id]);
        $this->assertIsArray($theirs);
        $this->assertSame((string) $post->getKey(), (string) $theirs['comment_post_ID']);
        $this->assertSame('Round Trip ü', $theirs['comment_author']);
        $this->assertSame('roundtrip@example.test', $theirs['comment_author_email']);
        $this->assertSame('https://example.test/rt', $theirs['comment_author_url']);
        $this->assertSame('A round-trip comment ü€ "quoted"', $theirs['comment_content']);
        $this->assertSame('1', (string) $theirs['comment_approved']);

        $this->assertSame('5', $this->wp->json(['comment', 'meta', 'get', $id, 'pb_rt_rating']));
        $this->assertSame(['x' => 1, 'y' => ['ü€']], $this->wp->json(['comment', 'meta', 'get', $id, 'pb_rt_map']));
        $this->assertSame('1', trim($this->wp->run(['post', 'get', (string) $post->getKey(), '--field=comment_count'])));
    }

    public function test_password_round_trip(): void
    {
        $plain = 'pb round-trip "pass" $1 \\ ok';
        $login = 'subscriber1';

        $user = User::query()->findOrFail($this->userId($login));
        $user->password = $plain;
        $this->assertTrue($user->save());

        $wordpress = $this->manifestString('wordpress');
        $format = version_compare($wordpress, '6.8', '>=') ? WordPressHasher::FORMAT_WP_BCRYPT : WordPressHasher::FORMAT_PHPASS;
        $prefix = $format === WordPressHasher::FORMAT_WP_BCRYPT ? '$wp$2y$' : '$P$';

        $this->assertSame($format, HashFormat::for($user), "WordPress {$wordpress} reads {$format} hashes.");
        $stored = (string) User::query()->findOrFail($this->userId($login))->getRawOriginal('user_pass');
        $this->assertStringStartsWith($prefix, $stored);

        $this->assertTrue($this->wp->succeeds(['user', 'check-password', $login, $plain]), 'WordPress refuses the password PressBridge set.');
        $this->assertFalse($this->wp->succeeds(['user', 'check-password', $login, $plain.'x']), 'WordPress accepts a wrong password.');
    }

    public function test_option_round_trip(): void
    {
        $value = ['enabled' => true, 'items' => ['one', 'ü€'], 'n' => 3, 'nested' => ['a' => ['b' => null]]];

        Option::add('pb_roundtrip_option', $value);

        $this->assertSame($value, $this->wp->json(['option', 'get', 'pb_roundtrip_option']));
    }

    /**
     * A published post in the past, written through the composer.
     *
     * @param  array{meta?: array<string, mixed>, image?: int, terms?: list<array{string, list<string>, bool}>}  $with
     */
    private function publishedPost(string $title, array $with = []): Post
    {
        $composer = Post::compose()
            ->title($title)
            ->content('Round trip')
            ->status('publish')
            ->author($this->userId('admin'))
            ->publishAt('2026-03-01 09:30:00');

        if (isset($with['meta'])) {
            $composer->meta($with['meta']);
        }

        if (isset($with['image'])) {
            $composer->featuredImage($with['image']);
        }

        foreach ($with['terms'] ?? [] as [$taxonomy, $terms, $create]) {
            $composer->terms($taxonomy, $terms, $create);
        }

        return $composer->save();
    }

    /**
     * Writes an option with plain SQL through the models' connection.
     */
    private function setOption(string $name, string $value): void
    {
        $updated = Option::query()->where('option_name', $name)->update(['option_value' => $value]);

        if ($updated === 0 && ! Option::query()->where('option_name', $name)->exists()) {
            Option::add($name, $value);
        }
    }

    /**
     * The stored row, as the database holds it.
     *
     * @return array<string, mixed>
     */
    private function postRow(int $id): array
    {
        $post = Post::query()->findOrFail($id);

        return $post->getRawOriginal();
    }

    private function userId(string $login): int
    {
        $users = $this->wpFixture->manifest()['users'] ?? null;
        $id = is_array($users) && is_array($users[$login] ?? null) ? ($users[$login]['id'] ?? null) : null;
        $this->assertIsInt($id, "The fixture manifest has no user {$login}.");

        return $id;
    }

    private function attachmentId(string $slug): int
    {
        $attachments = $this->wpFixture->manifest()['attachments'] ?? null;
        $id = is_array($attachments) ? ($attachments[$slug] ?? null) : null;
        $this->assertIsInt($id, "The fixture manifest has no attachment {$slug}.");

        return $id;
    }

    private function manifestString(string $key): string
    {
        $value = $this->wpFixture->manifest()[$key] ?? null;
        $this->assertIsString($value, "The fixture manifest has no {$key}.");

        return $value;
    }
}
