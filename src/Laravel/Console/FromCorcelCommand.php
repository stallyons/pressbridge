<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel\Console;

use FilesystemIterator;
use Illuminate\Console\Command;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Stallyons\PressBridge\Compat\Migration\CorcelReferenceScanner;
use Stallyons\PressBridge\Compat\Migration\FileScan;
use Stallyons\PressBridge\Compat\Migration\Finding;
use Throwable;

/**
 * php artisan pressbridge:from-corcel: lists the Corcel references in the
 * app and, unless --dry-run is given, rewrites the safe ones after a
 * confirmation (--force skips it).
 *
 * Only PHP files (Blade views included) and the root composer.json are
 * read; vendor, storage, node_modules and bootstrap/cache are skipped at any
 * depth. A file is written only when it changes, through a temporary file
 * in the same folder, and only when the new content still parses.
 *
 * Exit codes: with --dry-run, 1 when anything is left to rewrite or change
 * by hand; otherwise 1 when anything is left to change by hand or a file
 * could not be handled.
 */
class FromCorcelCommand extends Command
{
    /** The folders read when no --path is given, relative to the base path. */
    public const DEFAULT_PATHS = ['app', 'config', 'routes', 'database', 'bootstrap', 'tests', 'resources/views', 'composer.json'];

    /** Folder names never read, at any depth. */
    private const SKIPPED_FOLDERS = ['vendor', 'storage', 'node_modules'];

    /** @var string */
    protected $signature = 'pressbridge:from-corcel
        {--dry-run : List the references and change nothing}
        {--force : Rewrite without asking}
        {--path=* : A folder or file to read, relative to the base path (repeatable; replaces the default folders)}';

    /** @var string */
    protected $description = 'List (and rewrite) Corcel references in this app';

    /** @var array<string, string> relative path => reason, not printed yet */
    private array $errors = [];

    /** Whether any file could not be handled in this run. */
    private bool $failed = false;

    /**
     * Lists the references, then rewrites the safe ones unless --dry-run
     * is given or the confirmation is declined. Returns 0 or 1 as the class
     * docblock describes.
     */
    public function handle(): int
    {
        $base = rtrim(base_path(), '/\\');
        $this->errors = [];
        $this->failed = false;

        $files = $this->files($base);
        $scans = $this->scanAll($base, $files);
        $findings = self::findingsOf($scans);

        $this->report($findings);

        $toRewrite = array_filter($scans, static fn (FileScan $scan): bool => $scan->newContent() !== null);
        $rewrites = self::count($findings, Finding::REWRITE);
        $manual = self::count($findings, Finding::MANUAL);

        if ($this->option('dry-run')) {
            return $rewrites + $manual > 0 || $this->failed ? 1 : 0;
        }

        if ($toRewrite === []) {
            return $manual > 0 || $this->failed ? 1 : 0;
        }

        if (! $this->option('force')) {
            if (! $this->input->isInteractive()) {
                $this->warn('Nothing was changed. Run again with --force to rewrite without asking.');

                return 1;
            }

            if (! $this->confirm(sprintf('Rewrite %s in %s?', self::plural($rewrites, 'reference'), self::plural(count($toRewrite), 'file')), false)) {
                $this->line('Nothing was changed.');

                return 1;
            }
        }

        return $this->rewrite($base, $scans, array_keys($toRewrite));
    }

    /**
     * Rescans each file just before writing it, so a file edited since the
     * list was printed is rewritten from its current content.
     *
     * @param  array<string, FileScan>  $scans
     * @param  list<string>  $relativePaths
     */
    private function rewrite(string $base, array $scans, array $relativePaths): int
    {
        $written = 0;
        $references = 0;

        foreach ($relativePaths as $relative) {
            unset($scans[$relative]);
            $scan = $this->scanFile($base, $relative);

            if ($scan === null) {
                continue;
            }

            $scans[$relative] = $scan;
            $new = $scan->newContent();

            if ($new === null) {
                continue;
            }

            $error = self::write($base.'/'.$relative, $new);

            if ($error !== null) {
                $this->errors[$relative] = $error;

                continue;
            }

            $written++;
            $references += self::count($scan->findings(), Finding::REWRITE);
        }

        $this->printErrors();
        $this->info(sprintf('Rewrote %s in %s.', self::plural($references, 'reference'), self::plural($written, 'file')));

        $manual = self::count(self::findingsOf($scans), Finding::MANUAL);

        if ($manual > 0) {
            $this->line(sprintf('%s still to change by hand; see the list above.', self::plural($manual, 'reference')));
        }

        return $manual > 0 || $this->failed ? 1 : 0;
    }

    /**
     * The files to read, as paths relative to the base path with /
     * separators, sorted.
     *
     * @return list<string>
     */
    private function files(string $base): array
    {
        $option = $this->option('path');
        $paths = is_array($option) && $option !== [] ? array_map('strval', $option) : null;
        $files = [];

        foreach ($paths ?? self::DEFAULT_PATHS as $path) {
            $relative = trim(str_replace('\\', '/', $path), '/');
            $relative = $relative === '.' ? '' : (string) preg_replace('#^(\./)+#', '', $relative);
            $full = $relative === '' ? $base : $base.'/'.$relative;

            if (self::skipped($relative)) {
                continue;
            }

            if (is_file($full)) {
                if (self::wanted($relative)) {
                    $files[$relative] = true;
                }
            } elseif (is_dir($full)) {
                foreach ($this->walk($full, $relative) as $file) {
                    $files[$file] = true;
                }
            } elseif ($paths !== null) {
                $this->errors[$relative === '' ? '.' : $relative] = 'no such file or folder';
            }
        }

        $files = array_keys($files);
        sort($files);

        return array_map('strval', $files);
    }

    /**
     * @return list<string>
     */
    private function walk(string $full, string $relative): array
    {
        $prefix = $relative === '' ? '' : $relative.'/';
        $directory = new RecursiveDirectoryIterator($full, FilesystemIterator::SKIP_DOTS | FilesystemIterator::CURRENT_AS_FILEINFO);
        $filter = new RecursiveCallbackFilterIterator($directory, static function (SplFileInfo $file) use ($full, $prefix): bool {
            if ($file->isLink()) {
                return false;
            }

            $path = $prefix.str_replace('\\', '/', substr($file->getPathname(), strlen($full) + 1));

            return ! self::skipped($path);
        });

        $files = [];
        foreach (new RecursiveIteratorIterator($filter) as $file) {
            /** @var SplFileInfo $file */
            $path = $prefix.str_replace('\\', '/', substr($file->getPathname(), strlen($full) + 1));

            if ($file->isFile() && self::wanted($path)) {
                $files[] = $path;
            }
        }

        return $files;
    }

    private static function wanted(string $relative): bool
    {
        return substr($relative, -4) === '.php' || $relative === 'composer.json';
    }

    /**
     * Whether a path lies in a folder that is never read.
     */
    private static function skipped(string $relative): bool
    {
        $segments = explode('/', strtolower($relative));

        foreach ($segments as $i => $segment) {
            if (in_array($segment, self::SKIPPED_FOLDERS, true)) {
                return true;
            }

            if ($segment === 'cache' && $i > 0 && $segments[$i - 1] === 'bootstrap') {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $files
     * @return array<string, FileScan>
     */
    private function scanAll(string $base, array $files): array
    {
        $scans = [];

        foreach ($files as $relative) {
            $scan = $this->scanFile($base, $relative);

            if ($scan !== null) {
                $scans[$relative] = $scan;
            }
        }

        return $scans;
    }

    /**
     * Null when the file is skipped. A file that does not parse is an
     * error only when it mentions Corcel; otherwise it is skipped quietly.
     */
    private function scanFile(string $base, string $relative): ?FileScan
    {
        $contents = @file_get_contents($base.'/'.$relative);

        if ($contents === false) {
            $this->errors[$relative] = 'could not be read';

            return null;
        }

        $scan = (new CorcelReferenceScanner)->scan($contents, $relative);

        if ($scan->error() !== null) {
            if (stripos($contents, 'corcel') !== false) {
                $this->errors[$relative] = $scan->error();
            }

            return null;
        }

        return $scan;
    }

    /**
     * Writes through a temporary file in the same folder, renamed over the
     * original, and keeps the file's permissions where the platform allows.
     * Returns why the file was left unchanged, or null.
     */
    private static function write(string $path, string $contents): ?string
    {
        try {
            // Only parsing matters: it throws when the content is not valid PHP.
            $tokens = token_get_all($contents, TOKEN_PARSE);
        } catch (Throwable $e) {
            return 'left unchanged: the rewritten file would not parse';
        }

        $permissions = @fileperms($path);
        $temporary = dirname($path).'/.'.basename($path).'.'.bin2hex(random_bytes(4)).'.tmp';

        if (@file_put_contents($temporary, $contents) !== strlen($contents)) {
            @unlink($temporary);

            return 'left unchanged: could not write a temporary file next to it';
        }

        if ($permissions !== false) {
            @chmod($temporary, $permissions & 0777);
        }

        if (! @rename($temporary, $path)) {
            @unlink($temporary);

            return 'left unchanged: could not replace the file';
        }

        return null;
    }

    /**
     * @param  list<Finding>  $findings
     */
    private function report(array $findings): void
    {
        if ($findings === []) {
            $this->printErrors();

            if (! $this->failed) {
                $this->info('No Corcel references found.');
            }

            return;
        }

        $order = [Finding::REWRITE => 0, Finding::MANUAL => 1, Finding::NOTICE => 2];
        usort($findings, static fn (Finding $a, Finding $b): int => [$order[$a->kind()] ?? 3, $a->file(), $a->line()] <=> [$order[$b->kind()] ?? 3, $b->file(), $b->line()]);

        $rows = array_map(static fn (Finding $finding): array => [
            $finding->file(),
            (string) $finding->line(),
            $finding->kind(),
            self::oneLine($finding->found()),
            self::change($finding),
        ], $findings);

        $this->table(['File', 'Line', 'Kind', 'Found', 'Change'], $rows);
        $this->printErrors();

        $files = count(array_unique(array_map(static fn (Finding $finding): string => $finding->file(), $findings)));
        $this->line(sprintf(
            '%s in %s; %d to change by hand; %s',
            self::plural(count($findings), 'reference'),
            self::plural($files, 'file'),
            self::count($findings, Finding::MANUAL),
            self::plural(self::count($findings, Finding::NOTICE), 'notice')
        ));
    }

    private function printErrors(): void
    {
        foreach ($this->errors as $file => $error) {
            $this->error($file.': '.$error);
            $this->failed = true;
        }

        $this->errors = [];
    }

    private static function change(Finding $finding): string
    {
        $replacement = $finding->replacement() === null ? null : self::oneLine($finding->replacement());

        if ($finding->kind() === Finding::REWRITE) {
            return (string) $replacement;
        }

        $hint = $replacement === null ? '' : ' (PressBridge: '.$replacement.')';

        return $finding->reason().$hint;
    }

    /**
     * @param  array<string, FileScan>  $scans
     * @return list<Finding>
     */
    private static function findingsOf(array $scans): array
    {
        $findings = [];

        foreach ($scans as $scan) {
            foreach ($scan->findings() as $finding) {
                $findings[] = $finding;
            }
        }

        return $findings;
    }

    /**
     * @param  list<Finding>  $findings
     */
    private static function count(array $findings, string $kind): int
    {
        return count(array_filter($findings, static fn (Finding $finding): bool => $finding->kind() === $kind));
    }

    private static function plural(int $count, string $word): string
    {
        return $count.' '.$word.($count === 1 ? '' : 's');
    }

    private static function oneLine(string $text): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($text));
    }
}
