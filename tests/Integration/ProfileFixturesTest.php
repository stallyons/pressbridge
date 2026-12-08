<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PDO;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Proof that the profile fixtures (tests/fixtures/build/profiles.json) hold
 * what their manifests say. Each test reads its capability from the
 * manifest, so it runs only on the fixtures that have it.
 */
class ProfileFixturesTest extends IntegrationTestCase
{
    /**
     * Fixtures whose manifest has the given top-level key.
     *
     * @return array<string, array{string}>
     */
    private static function labelsWith(string $key): array
    {
        $cases = [];

        foreach (glob(dirname(__DIR__).'/fixtures/wp/*/manifest.json') ?: [] as $file) {
            $manifest = json_decode((string) file_get_contents($file), true);

            if (is_array($manifest) && isset($manifest[$key])) {
                $label = basename(dirname($file));
                $cases[$label] = [$label];
            }
        }

        ksort($cases);

        return $cases;
    }

    /**
     * @return array<string, array{string}>
     */
    public static function multisiteLabels(): array
    {
        return self::labelsWith('multisite');
    }

    /**
     * @return array<string, mixed>
     */
    private function multisite(string $label): array
    {
        $multisite = $this->fixture($label)->manifest()['multisite'];
        $this->assertIsArray($multisite);

        /** @var array<string, mixed> $multisite */
        return $multisite;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rows(PDO $pdo, string $sql): array
    {
        $stmt = $pdo->query($sql);
        $this->assertNotFalse($stmt);

        /** @var list<array<string, mixed>> */
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @dataProvider multisiteLabels
     */
    #[DataProvider('multisiteLabels')]
    public function test_multisite_tables_and_sites_match_manifest(string $label): void
    {
        $fixture = $this->fixture($label);
        $pdo = $fixture->pdo();
        $prefix = $fixture->prefix();
        $sites = $this->multisite($label)['sites'];
        $this->assertIsArray($sites);
        $this->assertCount(2, $sites);

        $blogs = [];

        foreach ($this->rows($pdo, "SELECT blog_id, domain, path FROM `{$prefix}blogs` ORDER BY blog_id") as $row) {
            $blogs[(string) $row['blog_id']] = ['domain' => $row['domain'], 'path' => $row['path']];
        }

        $expected = [];

        foreach ($sites as $id => $site) {
            $this->assertIsArray($site);
            $expected[(string) $id] = ['domain' => $site['domain'], 'path' => $site['path']];
            $this->assertSame((int) $id === 1 ? $prefix : $prefix.$id.'_', $site['prefix']);
        }

        ksort($expected);
        $this->assertSame($expected, $blogs);
        $this->assertCount(1, $this->rows($pdo, "SELECT id FROM `{$prefix}site`"));

        foreach ($sites as $site) {
            $this->assertIsArray($site);
            $this->assertIsArray($site['posts']);
            $this->assertNotSame([], $site['posts']);

            foreach ($site['posts'] as $slug => $post) {
                $this->assertIsArray($post);
                $stmt = $pdo->prepare("SELECT post_name, post_type, post_status FROM `{$site['prefix']}posts` WHERE ID = ?");
                $stmt->execute([$post['id']]);

                $this->assertSame(
                    ['post_name' => (string) $slug, 'post_type' => $post['type'], 'post_status' => $post['status']],
                    $stmt->fetch(PDO::FETCH_ASSOC),
                    "{$label}: {$site['prefix']}posts {$slug}"
                );
            }
        }

        $count = $this->rows($pdo, "SELECT COUNT(*) AS n FROM `{$prefix}2_posts`");
        $this->assertGreaterThan(0, (int) $count[0]['n']);
    }

    /**
     * @dataProvider multisiteLabels
     */
    #[DataProvider('multisiteLabels')]
    public function test_multisite_spam_and_deleted_users_flagged(string $label): void
    {
        $fixture = $this->fixture($label);
        $prefix = $fixture->prefix();
        $multisite = $this->multisite($label);

        $this->assertNotSame([], $multisite['spam_users']);
        $this->assertNotSame([], $multisite['deleted_users']);

        $spam = array_column($this->rows($fixture->pdo(), "SELECT user_login FROM `{$prefix}users` WHERE spam = 1 ORDER BY ID"), 'user_login');
        $deleted = array_column($this->rows($fixture->pdo(), "SELECT user_login FROM `{$prefix}users` WHERE deleted = 1 ORDER BY ID"), 'user_login');

        $this->assertSame($multisite['spam_users'], $spam);
        $this->assertSame($multisite['deleted_users'], $deleted);
    }
}
