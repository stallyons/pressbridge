<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use RuntimeException;
use Stallyons\PressBridge\Tests\Support\Fixtures\FixtureLoader;
use Stallyons\PressBridge\Tools\Fixtures\BuildPlan;

/**
 * Harness test: checksum skip, reload on change and failure reporting of the fixture loader.
 */
class FixtureLoaderTest extends IntegrationTestCase
{
    private string $root = '';

    private string $label = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->label = 'tmp-'.bin2hex(random_bytes(4));
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pb-fixture-'.$this->label;
    }

    protected function tearDown(): void
    {
        if ($this->label !== '') {
            $this->serverPdo()->exec('DROP DATABASE IF EXISTS `'.BuildPlan::databaseName($this->label).'`');
        }

        if ($this->root !== '' && is_dir($this->root)) {
            $dir = BuildPlan::outputDir($this->root, $this->label);
            @unlink($dir.'/dump.sql');
            @unlink($dir.'/manifest.json');
            @rmdir($dir);
            @rmdir(dirname($dir));
            @rmdir(dirname($dir, 2));
            @rmdir(dirname($dir, 3));
            @rmdir($this->root);
        }

        parent::tearDown();
    }

    private function scalar(\PDO $pdo, string $sql): int
    {
        $stmt = $pdo->query($sql);
        $this->assertNotFalse($stmt);

        return (int) $stmt->fetchColumn();
    }

    private function writeFixture(string $sql): void
    {
        $dir = BuildPlan::outputDir($this->root, $this->label);
        mkdir($dir, 0777, true);
        file_put_contents($dir.'/dump.sql', $sql);
        file_put_contents($dir.'/manifest.json', '{"prefix":"wp_"}');
    }

    public function test_second_load_is_skipped_by_checksum(): void
    {
        $this->writeFixture("CREATE TABLE t (id INT);\nINSERT INTO t VALUES (1);\n");

        $first = $this->fixtureLoader($this->root);
        $loaded = $first->load($this->label);
        $this->assertTrue($loaded->wasLoaded());
        $this->assertSame(1, $first->loadsExecuted());
        $loaded->pdo()->exec('INSERT INTO t VALUES (2)');

        $second = $this->fixtureLoader($this->root);
        $fixture = $second->load($this->label);

        $this->assertFalse($fixture->wasLoaded());
        $this->assertSame(0, $second->loadsExecuted());
        // The extra row survives: a drop and recreate would have lost it.
        $this->assertSame(2, $this->scalar($fixture->pdo(), 'SELECT COUNT(*) FROM t'));
    }

    public function test_first_load_in_a_new_process_reloads_even_when_marker_matches(): void
    {
        $this->writeFixture('CREATE TABLE t (id INT);
INSERT INTO t VALUES (1);
');
        $this->fixtureLoader($this->root)->load($this->label)->pdo()->exec('INSERT INTO t VALUES (2)');

        FixtureLoader::forgetLoaded();

        $fixture = $this->fixtureLoader($this->root)->load($this->label);

        $this->assertTrue($fixture->wasLoaded());
        $this->assertSame(1, $this->scalar($fixture->pdo(), 'SELECT COUNT(*) FROM t'));
    }

    public function test_changed_dump_reloads(): void
    {
        $this->writeFixture("CREATE TABLE t (id INT);\nINSERT INTO t VALUES (1);\n");
        $this->fixtureLoader($this->root)->load($this->label)->pdo()->exec('INSERT INTO t VALUES (2)');

        file_put_contents(
            BuildPlan::outputDir($this->root, $this->label).'/dump.sql',
            "CREATE TABLE u (id INT);\nINSERT INTO u VALUES (1), (2);\n"
        );

        $fixture = $this->fixtureLoader($this->root)->load($this->label);

        $this->assertTrue($fixture->wasLoaded());
        $this->assertSame(2, $this->scalar($fixture->pdo(), 'SELECT COUNT(*) FROM u'));
        $this->assertSame(0, $this->scalar($fixture->pdo(), "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = 't'"));
        $this->assertSame(1, $this->scalar($fixture->pdo(), 'SELECT COUNT(*) FROM `_pressbridge_fixture`'));
    }

    public function test_failing_statement_throws_and_leaves_no_marker(): void
    {
        $this->writeFixture("CREATE TABLE t (id INT);\nINSERT INTO missing_table VALUES (1);\nINSERT INTO t VALUES (1);\n");

        $thrown = null;

        try {
            $this->fixtureLoader($this->root)->load($this->label);
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'Expected the load to throw.');
        $this->assertStringContainsString($this->label, $thrown->getMessage());
        $this->assertStringContainsString('statement #2', $thrown->getMessage());
        $this->assertStringContainsString('missing_table', $thrown->getMessage());

        $retry = $this->fixtureLoader($this->root);

        $thrown = null;

        try {
            $retry->load($this->label);
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        $this->assertNotNull($thrown, 'Expected the retry to throw again, not skip.');
        $this->assertSame(0, $retry->loadsExecuted());

        $markers = $this->scalar(
            $this->serverPdo(),
            "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = '".BuildPlan::databaseName($this->label)."' AND table_name = '_pressbridge_fixture'"
        );
        $this->assertSame(0, $markers);
    }
}
