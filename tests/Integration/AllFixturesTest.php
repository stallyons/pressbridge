<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Proof that every committed WordPress fixture loads and matches its manifest.
 */
class AllFixturesTest extends IntegrationTestCase
{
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
    public function test_counts_match_manifest(string $label): void
    {
        $fixture = $this->fixture($label);
        $manifest = $fixture->manifest();

        $this->assertIsArray($manifest['counts']);
        $expected = $manifest['counts']['posts_by_type_status'];
        $this->assertIsArray($expected);
        $this->assertNotSame([], $expected);

        $actual = [];
        $rows = $fixture->pdo()->query(
            'SELECT post_type, post_status, COUNT(*) AS n FROM `'.$fixture->prefix().'posts` GROUP BY post_type, post_status'
        );
        $this->assertNotFalse($rows);

        foreach ($rows->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $actual[$row['post_type']][$row['post_status']] = (int) $row['n'];
        }

        ksort($actual);
        ksort($expected);
        foreach ($actual as &$statuses) {
            ksort($statuses);
        }
        unset($statuses);
        foreach ($expected as &$statuses) {
            ksort($statuses);
        }
        unset($statuses);

        $this->assertSame($expected, $actual);
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_admin_exists(string $label): void
    {
        $fixture = $this->fixture($label);
        $manifest = $fixture->manifest();

        $this->assertIsArray($manifest['users']);
        $admin = $manifest['users']['admin'];
        $this->assertIsArray($admin);

        $stmt = $fixture->pdo()->prepare('SELECT user_login FROM `'.$fixture->prefix().'users` WHERE ID = ?');
        $stmt->execute([$admin['id']]);

        $this->assertSame('admin', $stmt->fetchColumn());
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_app_password_usermeta_matches_manifest(string $label): void
    {
        $fixture = $this->fixture($label);
        $manifest = $fixture->manifest();

        $this->assertIsArray($manifest['users']);
        $editor = $manifest['users']['editor1'];
        $this->assertIsArray($editor);

        $stmt = $fixture->pdo()->prepare(
            'SELECT meta_value FROM `'.$fixture->prefix().'usermeta` WHERE user_id = ? AND meta_key = ?'
        );
        $stmt->execute([$editor['id'], '_application_passwords']);
        $value = $stmt->fetchColumn();

        // Profile labels are not versions: read the capability from the manifest.
        $this->assertIsArray($manifest['features']);

        if (! in_array('application_passwords', $manifest['features'], true)) {
            $this->assertFalse($value, "{$label}: no application passwords before 5.6");

            return;
        }

        $this->assertIsArray($manifest['application_passwords']);
        $expected = $manifest['application_passwords']['editor1'];
        $this->assertIsArray($expected);
        $this->assertIsString($value);

        $items = unserialize($value, ['allowed_classes' => false]);
        $this->assertIsArray($items);
        $this->assertCount(count($expected), $items);

        $uuids = array_column($items, 'uuid');
        $this->assertSame(array_column($expected, 'uuid'), $uuids);
        $this->assertSame(array_column($expected, 'name'), array_column($items, 'name'));
    }

    /**
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_no_default_sample_content(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $stmt = $pdo->query('SHOW TABLES');
        $this->assertNotFalse($stmt);
        $pattern = '/^'.preg_quote($fixture->prefix(), '/').'(\d+_)?(posts|comments)$/';
        $checked = 0;

        foreach ($stmt->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            if (preg_match($pattern, (string) $table, $m) !== 1) {
                continue;
            }

            $sql = $m[2] === 'posts'
                ? "SELECT COUNT(*) FROM `{$table}` WHERE post_name IN ('hello-world', 'sample-page', 'privacy-policy')"
                : "SELECT COUNT(*) FROM `{$table}` WHERE comment_author = 'A WordPress Commenter'";
            $count = $pdo->query($sql);
            $this->assertNotFalse($count);
            $this->assertSame(0, (int) $count->fetchColumn(), "{$label}: {$table} still holds WordPress's sample content");
            $checked++;
        }

        $this->assertGreaterThanOrEqual(2, $checked);
    }
}
