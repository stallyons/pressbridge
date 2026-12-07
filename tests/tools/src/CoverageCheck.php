<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tools;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

final class CoverageCheck
{
    /**
     * @param  array<string, float>  $thresholds  path prefix (or '*' for the total) => minimum percentage
     */
    public function __construct(private array $thresholds)
    {
    }

    /**
     * @return array<string, float>
     */
    public static function defaults(): array
    {
        return ['src/Hashing' => 95.0, 'src/Auth' => 95.0, '*' => 85.0];
    }

    public static function srcHasPhpFiles(string $srcDir): bool
    {
        if (! is_dir($srcDir)) {
            return false;
        }

        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($srcDir, FilesystemIterator::SKIP_DOTS)
        );

        foreach ($files as $file) {
            if ($file->isFile() && strtolower($file->getExtension()) === 'php') {
                return true;
            }
        }

        return false;
    }

    public function evaluate(?string $cloverXml, bool $srcHasPhpFiles, string $projectRoot): CoverageResult
    {
        if (! $srcHasPhpFiles) {
            return $this->result(true, $this->allLines(static fn (): string => 'no code yet'));
        }

        if ($cloverXml === null) {
            return $this->result(false, ['coverage report missing: src/ has PHP files but no clover file was found']);
        }

        $files = $this->parse($cloverXml, $projectRoot);

        if ($files === null) {
            return $this->result(false, ['coverage report unreadable: invalid clover XML']);
        }

        if (array_sum(array_column($files, 0)) === 0) {
            return $this->result(false, ['coverage report empty: no src/ files matched or none have statements']);
        }

        $passed = true;
        $lines = [];

        foreach ($this->thresholds as $prefix => $minimum) {
            $statements = 0;
            $covered = 0;

            foreach ($files as $path => $metrics) {
                if ($prefix === '*' || strpos($path, rtrim($prefix, '/').'/') === 0) {
                    $statements += $metrics[0];
                    $covered += $metrics[1];
                }
            }

            $label = $prefix === '*' ? 'total' : $prefix;

            if ($statements === 0) {
                $lines[] = $label.'  no code yet';

                continue;
            }

            $percent = $covered * 100 / $statements;
            $ok = $percent >= $minimum;
            $passed = $passed && $ok;
            $lines[] = sprintf('%s  %.2f%% %s %s%% %s', $label, $percent, $ok ? '>=' : '<', $minimum, $ok ? 'OK' : 'FAIL');
        }

        return $this->result($passed, $lines);
    }

    /**
     * @return array<string, array{int, int}>|null path relative to the project root => [statements, covered]
     */
    private function parse(string $cloverXml, string $projectRoot): ?array
    {
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($cloverXml, 'SimpleXMLElement', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        if ($xml === false) {
            return null;
        }

        $root = rtrim(str_replace('\\', '/', $projectRoot), '/').'/';
        $files = [];

        foreach ($xml->xpath('//file') ?: [] as $file) {
            $name = str_replace('\\', '/', (string) $file['name']);

            if (strpos($name, $root) !== 0 || ! isset($file->metrics)) {
                continue;
            }

            $path = substr($name, strlen($root));

            if (strpos($path, 'src/') !== 0) {
                continue;
            }

            $files[$path] = [(int) $file->metrics['statements'], (int) $file->metrics['coveredstatements']];
        }

        return $files;
    }

    /**
     * @param  callable(): string  $text
     * @return list<string>
     */
    private function allLines(callable $text): array
    {
        $lines = [];

        foreach (array_keys($this->thresholds) as $prefix) {
            $lines[] = ($prefix === '*' ? 'total' : $prefix).'  '.$text();
        }

        return $lines;
    }

    /**
     * @param  list<string>  $lines
     */
    private function result(bool $passed, array $lines): CoverageResult
    {
        return new CoverageResult($passed, $lines);
    }
}
