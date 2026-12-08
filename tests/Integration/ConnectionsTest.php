<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Tests\Support\Fixtures\Fixture;
use Stallyons\PressBridge\Tests\Support\Models\TestOption;
use Stallyons\PressBridge\Tests\Support\Models\TestPost;
use Stallyons\PressBridge\Tests\Support\Models\TestUser;

class ConnectionsTest extends IntegrationTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Database::reset();
    }

    protected function tearDown(): void
    {
        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-007
     */
    #[Group('TC-007')]
    public function test_standalone_connect_reads_a_wordpress_database(): void
    {
        $fixture = $this->fixture('7.1');
        Database::connect($this->params($fixture));

        $published = TestPost::query()->where('post_type', 'post')->where('post_status', 'publish')->count();

        $this->assertSame($this->manifestCount($fixture, 'post', 'publish'), $published);
    }

    /**
     * @group TC-006
     */
    #[Group('TC-006')]
    public function test_two_wordpress_databases_in_one_app(): void
    {
        $a = $this->fixture('6.8');
        $b = $this->fixture('7.1');
        Database::connect($this->params($a), 'wp_a');
        Database::connect($this->params($b), 'wp_b');

        $versionA = (new TestOption)->setConnection('wp_a')->newQuery()->where('option_name', 'db_version')->value('option_value');
        $versionB = (new TestOption)->setConnection('wp_b')->newQuery()->where('option_name', 'db_version')->value('option_value');

        $this->assertSame($this->option($a, 'db_version'), $versionA);
        $this->assertSame($this->option($b, 'db_version'), $versionB);
        $this->assertNotSame($versionA, $versionB);

        foreach (['wp_a' => $a, 'wp_b' => $b] as $connection => $fixture) {
            $count = (new TestPost)->setConnection($connection)->newQuery()
                ->where('post_type', 'post')->where('post_status', 'publish')->count();
            $this->assertSame($this->manifestCount($fixture, 'post', 'publish'), $count);
        }
    }

    /**
     * @group TC-008
     */
    #[Group('TC-008')]
    public function test_custom_table_prefix_is_used_for_every_table(): void
    {
        $fixture = $this->fixture('7.1-xyz');
        $this->assertSame('xyz_', $fixture->prefix());

        $capsule = Database::connect($this->params($fixture));
        $connection = $capsule->getConnection('wordpress');
        $connection->enableQueryLog();

        $this->assertSame($this->manifestTotal($fixture), TestPost::query()->count());
        $this->assertSame(count($fixture->manifest()['users']), TestUser::query()->count());
        $this->assertSame($this->option($fixture, 'siteurl'), TestOption::query()->where('option_name', 'siteurl')->value('option_value'));

        $log = $connection->getQueryLog();
        $this->assertCount(3, $log);
        foreach (['`xyz_posts`', '`xyz_users`', '`xyz_options`'] as $i => $table) {
            $this->assertStringContainsString($table, $log[$i]['query']);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function params(Fixture $fixture): array
    {
        $port = (string) getenv('DB_PORT');
        $user = (string) getenv('DB_USERNAME');

        return [
            'host' => (string) getenv('DB_HOST'),
            'port' => $port === '' ? '3306' : $port,
            'database' => $fixture->database(),
            'username' => $user === '' ? 'root' : $user,
            'password' => (string) getenv('DB_PASSWORD'),
            'prefix' => $fixture->prefix(),
        ];
    }

    private function option(Fixture $fixture, string $name): string
    {
        $statement = $this->connectTo($fixture)->prepare(
            'SELECT option_value FROM `'.$fixture->prefix().'options` WHERE option_name = ?'
        );
        $statement->execute([$name]);

        return (string) $statement->fetchColumn();
    }

    private function connectTo(Fixture $fixture): \PDO
    {
        $pdo = $this->pdo();
        $pdo->exec('USE `'.$fixture->database().'`');

        return $pdo;
    }

    private function manifestCount(Fixture $fixture, string $type, string $status): int
    {
        return (int) ($fixture->manifest()['counts']['posts_by_type_status'][$type][$status] ?? 0);
    }

    private function manifestTotal(Fixture $fixture): int
    {
        $total = 0;
        foreach ($fixture->manifest()['counts']['posts_by_type_status'] as $statuses) {
            $total += array_sum($statuses);
        }

        return $total;
    }
}
