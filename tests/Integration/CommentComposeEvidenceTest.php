<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Comment;
use Stallyons\PressBridge\Model\Post;

/**
 * Composed comments against the rows wp_insert_comment() wrote. The seed
 * records the ids of its five comments, their count and the stored
 * comment_count of the post in the option pb_comment_evidence; the twin post
 * starts empty and gets the same five comments here.
 */
class CommentComposeEvidenceTest extends IntegrationTestCase
{
    /** The seed's comment date. */
    private const DATE = '2026-01-01 10:00:00';

    /** Columns that differ by design: ids, the post, the parent and the dates. */
    private const IGNORED = ['comment_ID', 'comment_post_ID', 'comment_parent', 'comment_date', 'comment_date_gmt'];

    private bool $connected = false;

    private ?string $timezone = null;

    protected function tearDown(): void
    {
        if ($this->timezone !== null) {
            date_default_timezone_set($this->timezone);
        }

        if ($this->connected && $this->db()->transactionLevel() > 0) {
            $this->db()->rollBack();
        }

        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        $dirs = glob(dirname(__DIR__).'/fixtures/wp/*', GLOB_ONLYDIR);
        $cases = [];

        foreach ($dirs === false ? [] : $dirs as $dir) {
            $cases[basename($dir)] = [basename($dir)];
        }

        ksort($cases);

        return $cases;
    }

    /**
     * A run where every fixture lacks the evidence would skip every test
     * below and still look green.
     */
    public function test_some_fixture_carries_comment_evidence(): void
    {
        $withEvidence = [];

        foreach (array_keys(self::labels()) as $label) {
            $this->open($label);

            if ($this->db()->table('options')->where('option_name', 'pb_comment_evidence')->exists()) {
                $withEvidence[] = $label;
            }
        }

        $this->assertNotSame([], $withEvidence, 'no fixture has pb_comment_evidence; rebuild the fixtures');
    }

    /**
     * @group TC-057
     *
     * @dataProvider labels
     */
    #[Group('TC-057')]
    #[DataProvider('labels')]
    public function test_composed_comments_match_wordpress_rows(string $label): void
    {
        $this->open($label);

        if ($this->db()->table('options')->where('option_name', 'pb_comment_evidence')->doesntExist()) {
            $this->markTestSkipped("{$label} has no comment evidence.");
        }

        // The fixture sites run in UTC; the app timezone is meant to match the site's.
        $this->timezone = date_default_timezone_get();
        date_default_timezone_set('UTC');

        $evidence = $this->evidence();
        /** @var array<string, int> $ids */
        $ids = $evidence['ids'];
        $twin = (int) $evidence['twin'];
        $editor = (int) $this->db()->table('users')->where('user_login', 'editor1')->value('ID');
        $this->assertGreaterThan(0, $editor, "{$label}: editor1 exists");

        $this->db()->beginTransaction();

        $guest = Comment::compose()->on($twin)->author('PB Guest', 'guest@pressbridge.test')
            ->content('PB evidence comment')->at(self::DATE)->status('1')->save();
        $reply = Comment::compose()->on($twin)->by($editor)->replyTo($guest)
            ->content('PB evidence reply')->at(self::DATE)->status('1')->save();
        $pending = Comment::compose()->on($twin)->author('PB Pending', 'pending@pressbridge.test')
            ->content('PB pending comment')->at(self::DATE)->status('0')->save();
        $pingback = Comment::compose()->on($twin)->author('PB Ping', '', 'https://example.com/ping')
            ->content('PB pingback')->type('pingback')->at(self::DATE)->status('1')->save();
        $note = Comment::compose()->on($twin)->author('PB Note')
            ->content('PB note')->type('note')->at(self::DATE)->status('1')->save();

        $composed = ['guest' => $guest, 'reply' => $reply, 'pending' => $pending, 'pingback' => $pingback, 'note' => $note];

        foreach ($composed as $name => $comment) {
            $expected = $this->row($ids[$name]);
            $actual = $this->row((int) $comment->getKey());

            $this->assertSame(
                $this->without($expected),
                $this->without($actual),
                "{$label}: {$name} row"
            );
            // The seed's dates have local time equal to GMT and this test
            // runs in UTC, so the offset is 0 on both sides: this checks the
            // pair is written and well formed, not a timezone conversion
            // (the unit tests cover that).
            $this->assertSame(
                strtotime($expected['comment_date_gmt']) - strtotime($expected['comment_date']),
                strtotime($actual['comment_date_gmt']) - strtotime($actual['comment_date']),
                "{$label}: {$name} date offset"
            );
            $this->assertSame((int) $expected['comment_post_ID'], (int) $evidence['post'], "{$label}: {$name} post");
            $this->assertSame($twin, (int) $actual['comment_post_ID'], "{$label}: {$name} twin post");
        }

        $this->assertSame((int) $this->row($ids['reply'])['comment_parent'], $ids['guest'], "{$label}: WordPress reply parent");
        $this->assertSame((int) $guest->getKey(), (int) $this->row((int) $reply->getKey())['comment_parent'], "{$label}: reply parent");

        $stored = (int) $this->db()->table('posts')->where('ID', $twin)->value('comment_count');
        $this->assertSame((int) $evidence['stored'], $stored, "{$label}: stored comment_count");
        $this->assertSame((int) $evidence['count'], $stored, "{$label}: comment count");
    }

    private function open(string $label): void
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    /**
     * @return array<string, mixed>
     */
    private function evidence(): array
    {
        $value = $this->db()->table('options')->where('option_name', 'pb_comment_evidence')->value('option_value');
        $this->assertIsString($value);
        $data = unserialize($value, ['allowed_classes' => false]);
        $this->assertIsArray($data);

        return $data;
    }

    /**
     * @return array<string, string>
     */
    private function row(int $id): array
    {
        $row = $this->db()->table('comments')->where('comment_ID', $id)->first();
        $this->assertNotNull($row, "comment {$id} exists");

        return array_map(static fn ($value): string => (string) $value, (array) $row);
    }

    /**
     * @param  array<string, string>  $row
     * @return array<string, string>
     */
    private function without(array $row): array
    {
        return array_diff_key($row, array_flip(self::IGNORED));
    }
}
