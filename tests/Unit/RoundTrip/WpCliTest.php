<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\RoundTrip;

use PHPUnit\Framework\Attributes\Group;
use RuntimeException;
use Stallyons\PressBridge\Tests\RoundTrip\WpCli;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The WP-CLI runner of the round-trip tests, driven by a fake binary: the
 * PHP CLI running an inline script, with the runner's arguments after "--".
 *
 * @group TC-122
 */
#[Group('TC-122')]
class WpCliTest extends TestCase
{
    private ?string $env = null;

    protected function setUp(): void
    {
        parent::setUp();

        $env = getenv('PRESSBRIDGE_WP_CLI');
        $this->env = $env === false ? null : $env;
    }

    protected function tearDown(): void
    {
        putenv($this->env === null ? 'PRESSBRIDGE_WP_CLI' : 'PRESSBRIDGE_WP_CLI='.$this->env);

        parent::tearDown();
    }

    /**
     * A runner whose binary runs $script; the arguments are in $argv from 1.
     */
    private function fake(string $script): WpCli
    {
        return new WpCli([PHP_BINARY, '-r', $script, '--']);
    }

    public function test_run_returns_stdout(): void
    {
        $wp = $this->fake('echo "hello ", $argv[1];');

        $this->assertSame('hello world', $wp->run(['world']));
    }

    public function test_a_non_zero_exit_throws_with_the_command_exit_code_and_stderr(): void
    {
        $wp = $this->fake('fwrite(STDERR, "  Error: no such post  \n"); exit(3);');

        try {
            $wp->run(['post', 'get', '999']);
            $this->fail('A non-zero exit must throw.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('post get 999', $e->getMessage());
            $this->assertStringContainsString('exit code 3', $e->getMessage());
            $this->assertStringContainsString('Error: no such post', $e->getMessage());
            $this->assertStringNotContainsString("post  \n", $e->getMessage(), 'stderr is trimmed');
        }
    }

    public function test_json_adds_the_format_and_decodes_the_output(): void
    {
        $wp = $this->fake('echo json_encode(array_slice($argv, 1));');

        $this->assertSame(['option', 'get', 'x', '--format=json'], $wp->json(['option', 'get', 'x']));
    }

    public function test_json_throws_on_output_that_is_not_json(): void
    {
        $wp = $this->fake('echo "Warning: something <br> not json";');

        try {
            $wp->json(['option', 'get', 'x']);
            $this->fail('Output that is not JSON must throw.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('option get x --format=json', $e->getMessage());
            $this->assertStringContainsString('not JSON', $e->getMessage());
        }
    }

    public function test_json_throws_on_empty_output(): void
    {
        $wp = $this->fake('');

        $this->expectException(RuntimeException::class);
        $wp->json(['option', 'get', 'x']);
    }

    public function test_succeeds_reports_the_exit_code_without_throwing(): void
    {
        $this->assertTrue($this->fake('exit(0);')->succeeds(['user', 'check-password', 'admin', 'right']));
        $this->assertFalse($this->fake('fwrite(STDERR, "Error: wrong"); exit(1);')->succeeds(['user', 'check-password', 'admin', 'wrong']));
    }

    public function test_arguments_with_spaces_and_quotes_arrive_intact(): void
    {
        $wp = $this->fake('echo json_encode(array_slice($argv, 1));');
        $args = ['a b', 'it\'s', 'say "hi"', '$HOME', '%PATH%', 'x;echo y', 'ü€'];

        $this->assertSame(array_merge($args, ['--format=json']), $wp->json($args));
    }

    public function test_large_output_on_both_streams_does_not_block(): void
    {
        $wp = $this->fake('fwrite(STDERR, str_repeat("e", 200000)); echo str_repeat("o", 200000);');

        $this->assertSame(200000, strlen($wp->run([])));
    }

    public function test_from_env_splits_the_command_on_whitespace(): void
    {
        putenv('PRESSBRIDGE_WP_CLI=docker  exec -w /var/www/html   pressbridge-roundtrip wp');

        $this->assertEquals(
            new WpCli(['docker', 'exec', '-w', '/var/www/html', 'pressbridge-roundtrip', 'wp']),
            WpCli::fromEnv()
        );
    }

    public function test_from_env_is_null_when_unset_or_blank(): void
    {
        putenv('PRESSBRIDGE_WP_CLI');
        $this->assertNull(WpCli::fromEnv());

        putenv('PRESSBRIDGE_WP_CLI=   ');
        $this->assertNull(WpCli::fromEnv());
    }

    public function test_an_empty_command_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new WpCli([]);
    }
}
