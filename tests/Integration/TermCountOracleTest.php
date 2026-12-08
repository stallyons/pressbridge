<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Support\TermCounter;

/**
 * Recomputing every term's count in a fixture reproduces the count WordPress
 * stored for it. The fixtures are the oracle: the counting rules are checked
 * against what WordPress wrote, table set by table set (multisite sites and
 * custom prefixes included).
 */
class TermCountOracleTest extends IntegrationTestCase
{
    /**
     * Taxonomies that match neither counting rule, with the observed reason.
     *
     * @var array<string, string>
     */
    private const EXCLUDED = [];

    protected function tearDown(): void
    {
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
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_recount_matches_wordpress_counts(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));

        $tables = $pdo->query('SHOW TABLES');
        $this->assertNotFalse($tables);
        $pattern = '/^('.preg_quote($fixture->prefix(), '/').'(?:\d+_)?)term_taxonomy$/';
        $mismatches = [];
        $checked = 0;

        foreach ($tables->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            if (preg_match($pattern, (string) $table, $m) !== 1) {
                continue;
            }

            $prefix = $m[1];
            $context = (new Post)->setTablePrefix($prefix);
            $rows = $pdo->query("SELECT term_taxonomy_id, taxonomy, count FROM `{$table}` ORDER BY term_taxonomy_id");
            $this->assertNotFalse($rows);

            foreach ($rows->fetchAll(\PDO::FETCH_ASSOC) as $row) {
                $taxonomy = (string) $row['taxonomy'];

                if (array_key_exists($taxonomy, self::EXCLUDED)) {
                    continue;
                }

                $id = (int) $row['term_taxonomy_id'];
                $actual = TermCounter::count($context, $id);
                $checked++;

                if ($actual !== (int) $row['count']) {
                    $mismatches["{$prefix}{$taxonomy}"][] = "{$id} (stored {$row['count']}, recounted {$actual})";
                }
            }
        }

        $this->assertGreaterThan(0, $checked, "{$label}: no term_taxonomy rows checked");
        $this->assertSame([], $mismatches, "{$label}: recounted term counts differ from WordPress's");
    }
}
