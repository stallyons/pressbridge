<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\RoundTrip;

use InvalidArgumentException;
use JsonException;
use RuntimeException;

/**
 * Runs WP-CLI (in its own container) for the round-trip tests. The command is
 * always an argument array: no shell sees the arguments. Output goes through
 * temporary files, so a chatty stderr can never block a full stdout pipe.
 */
final class WpCli
{
    /** The environment variable holding the WP-CLI command line. */
    public const ENV = 'PRESSBRIDGE_WP_CLI';

    /** @var list<string> */
    private array $prefix;

    /**
     * @param  list<string>  $prefix  the command that runs WP-CLI, e.g. ['docker', 'exec', 'c', 'wp']
     */
    public function __construct(array $prefix)
    {
        if ($prefix === []) {
            throw new InvalidArgumentException('The WP-CLI command is empty.');
        }

        $this->prefix = $prefix;
    }

    /**
     * The runner PRESSBRIDGE_WP_CLI describes (split on whitespace), or null
     * when it is unset or blank.
     */
    public static function fromEnv(): ?self
    {
        $value = getenv(self::ENV);
        $parts = is_string($value) ? preg_split('/\s+/', trim($value), -1, PREG_SPLIT_NO_EMPTY) : false;

        return $parts === false || $parts === [] ? null : new self($parts);
    }

    /**
     * Runs a command and returns its stdout.
     *
     * @param  list<string>  $args
     *
     * @throws RuntimeException with the command, exit code and stderr on a non-zero exit
     */
    public function run(array $args): string
    {
        [$code, $stdout, $stderr] = $this->exec($args);

        if ($code !== 0) {
            throw new RuntimeException(sprintf('WP-CLI failed (exit code %d): wp %s%s', $code, implode(' ', $args), $stderr === '' ? '' : PHP_EOL.$stderr));
        }

        return $stdout;
    }

    /**
     * Runs a command with --format=json and returns the decoded output.
     *
     * @param  list<string>  $args
     *
     * @throws RuntimeException on a non-zero exit or output that is not JSON
     */
    public function json(array $args): mixed
    {
        $args[] = '--format=json';
        $stdout = $this->run($args);

        try {
            return json_decode($stdout, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new RuntimeException(sprintf('WP-CLI output is not JSON (%s): wp %s'.PHP_EOL.'%s', $e->getMessage(), implode(' ', $args), substr(trim($stdout), 0, 500)), 0, $e);
        }
    }

    /**
     * Whether a command exits with 0. A non-zero exit is an answer, not an
     * error: nothing is thrown for it.
     *
     * @param  list<string>  $args
     */
    public function succeeds(array $args): bool
    {
        return $this->exec($args)[0] === 0;
    }

    /**
     * @param  list<string>  $args
     * @return array{int, string, string} exit code, stdout, trimmed stderr
     */
    private function exec(array $args): array
    {
        $command = array_merge($this->prefix, $args);
        $out = $this->tempFile();
        $err = $this->tempFile();

        try {
            $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            $process = proc_open($command, [0 => ['file', $null, 'r'], 1 => ['file', $out, 'w'], 2 => ['file', $err, 'w']], $pipes);

            if (! is_resource($process)) {
                throw new RuntimeException('Could not start WP-CLI: '.implode(' ', $this->prefix));
            }

            $code = proc_close($process);

            return [$code, (string) file_get_contents($out), trim((string) file_get_contents($err))];
        } finally {
            @unlink($out);
            @unlink($err);
        }
    }

    private function tempFile(): string
    {
        $file = tempnam(sys_get_temp_dir(), 'pb-wpcli-');

        if ($file === false) {
            throw new RuntimeException('Could not create a temporary file for WP-CLI output.');
        }

        return $file;
    }
}
