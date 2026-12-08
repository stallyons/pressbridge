<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

/**
 * Harness proof: the committed WordPress 7.1 fixture loads and matches its manifest.
 */
class FixtureLoadingTest extends IntegrationTestCase
{
    public function test_counts_match_manifest(): void
    {
        $fixture = $this->fixture('7.1');
        $manifest = $fixture->manifest();

        $this->assertIsArray($manifest['counts']);
        $expected = $manifest['counts']['posts_by_type_status'];
        $this->assertIsArray($expected);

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

    public function test_admin_user_exists(): void
    {
        $fixture = $this->fixture('7.1');
        $manifest = $fixture->manifest();

        $this->assertIsArray($manifest['users']);
        $admin = $manifest['users']['admin'];
        $this->assertIsArray($admin);

        $stmt = $fixture->pdo()->prepare('SELECT user_login FROM `'.$fixture->prefix().'users` WHERE ID = ?');
        $stmt->execute([$admin['id']]);

        $this->assertSame('admin', $stmt->fetchColumn());
    }
}
