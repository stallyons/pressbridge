<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use FilesystemIterator;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Stallyons\PressBridge\Compat\Migration\FileScan;
use Stallyons\PressBridge\Compat\Migration\Finding;
use Stallyons\PressBridge\Laravel\Console\FromCorcelCommand;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;

/**
 * The pressbridge:from-corcel command on a temporary copy of a sample Corcel
 * app (tests/fixtures/corcel-app). The expected result of the rewrite is in
 * tests/fixtures/corcel-app-expected.
 *
 * @group TC-111
 */
#[Group('TC-111')]
class FromCorcelCommandTest extends TestCase
{
    private const CONFIRMATION = 'Rewrite 8 references in 3 files?';

    /**
     * Every finding in the sample app with the default paths: file, line and kind.
     */
    private const FINDINGS = [
        ['app/Http/Controllers/PostController.php', 5, 'manual'],
        ['app/Http/Controllers/PostController.php', 6, 'rewrite'],
        ['app/Http/Controllers/PostController.php', 7, 'rewrite'],
        ['app/Http/Controllers/PostController.php', 20, 'rewrite'],
        ['app/Http/Controllers/PostController.php', 22, 'rewrite'],
        ['app/Models/Event.php', 5, 'rewrite'],
        ['app/Models/Event.php', 10, 'rewrite'],
        ['app/Providers/AppServiceProvider.php', 13, 'manual'],
        ['app/Providers/AppServiceProvider.php', 14, 'notice'],
        ['bootstrap/providers.php', 5, 'manual'],
        ['config/auth.php', 18, 'rewrite'],
        ['config/auth.php', 19, 'rewrite'],
        ['config/corcel.php', 1, 'manual'],
        ['resources/views/posts.blade.php', 3, 'manual'],
        ['composer.json', 6, 'manual'],
    ];

    private string $base = '';

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->base = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pressbridge-from-corcel-'.bin2hex(random_bytes(6));
        self::copyDirectory(self::fixture('corcel-app'), $this->base);
        $this->app->setBasePath($this->base);
    }

    protected function tearDown(): void
    {
        if ($this->base !== '' && is_dir($this->base)) {
            self::removeDirectory($this->base);
        }

        parent::tearDown();
    }

    public function test_dry_run_lists_everything_and_changes_nothing(): void
    {
        $before = $this->hashes();

        [$code, $output] = $this->fromCorcel('--dry-run');

        $this->assertSame(1, $code);

        foreach (self::FINDINGS as [$file, $line, $kind]) {
            $this->assertMatchesRegularExpression(
                '/'.preg_quote($file, '/').'\s*\|\s*'.$line.'\s*\|\s*'.$kind.'\s*\|/',
                $output,
                $file.':'.$line.' is listed'
            );
        }

        $this->assertStringContainsString('15 references in 8 files; 6 to change by hand; 1 notice', $output);
        $this->assertStringContainsString('tokenable_type', $output);
        $this->assertStringContainsString('"Morph maps"', $output);
        $this->assertStringNotContainsString('\\', $this->fileColumn($output));
        $this->assertStringNotContainsString('Draft.php', $output);
        $this->assertSame($before, $this->hashes());
    }

    public function test_force_rewrites_to_the_expected_files(): void
    {
        [$code, $output] = $this->fromCorcel('--force');

        $this->assertSame(1, $code, 'manual items remain');
        $this->assertStringContainsString('Rewrote 8 references in 3 files', $output);

        $expected = self::fixture('corcel-app-expected');
        $this->assertSame(array_keys(self::filesIn($expected)), array_keys(self::filesIn($this->base)));

        foreach (self::filesIn($expected) as $relative => $path) {
            $actual = (string) file_get_contents($this->base.'/'.$relative);
            $this->assertSame((string) file_get_contents($path), $actual, $relative.' matches the expected file');

            if (substr($relative, -4) === '.php' && substr($relative, -10) !== '.blade.php' && $relative !== 'app/Support/Draft.php') {
                token_get_all($actual, TOKEN_PARSE);
            }
        }

        $this->assertStringNotContainsString('.tmp', implode(',', array_keys(self::filesIn($this->base))));
    }

    public function test_second_run_reports_only_manual_and_notice_items(): void
    {
        $this->fromCorcel('--force');

        [$code, $output] = $this->fromCorcel('--force');

        $this->assertSame(1, $code);
        $this->assertDoesNotMatchRegularExpression('/\|\s*rewrite\s*\|/', $output);
        $this->assertStringContainsString('7 references in 6 files; 6 to change by hand; 1 notice', $output);
        $this->assertStringNotContainsString('Rewrote', $output);

        foreach (self::FINDINGS as [$file, $line, $kind]) {
            if ($kind !== 'rewrite') {
                $this->assertMatchesRegularExpression('/'.preg_quote($file, '/').'\s*\|\s*'.$line.'\s*\|\s*'.$kind.'\s*\|/', $output);
            }
        }
    }

    public function test_non_interactive_without_force_writes_nothing(): void
    {
        $before = $this->hashes();

        [$code, $output] = $this->fromCorcel('--no-interaction');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('--force', $output);
        $this->assertMatchesRegularExpression('/config\/auth\.php\s*\|\s*18\s*\|\s*rewrite/', $output);
        $this->assertSame($before, $this->hashes());
    }

    public function test_confirmation_declined_writes_nothing(): void
    {
        $before = $this->hashes();

        $this->artisan('pressbridge:from-corcel')
            ->expectsConfirmation(self::CONFIRMATION, 'no')
            ->assertExitCode(1);

        $this->assertSame($before, $this->hashes());
    }

    public function test_confirmation_accepted_rewrites(): void
    {
        $this->artisan('pressbridge:from-corcel')
            ->expectsConfirmation(self::CONFIRMATION, 'yes')
            ->assertExitCode(1);

        $this->assertSame(
            file_get_contents(self::fixture('corcel-app-expected').'/config/auth.php'),
            file_get_contents($this->base.'/config/auth.php')
        );
    }

    public function test_rewrite_rescans_files_edited_after_the_dry_run(): void
    {
        $this->fromCorcel('--dry-run');

        $controller = $this->base.'/app/Http/Controllers/PostController.php';
        $contents = (string) file_get_contents($controller);
        $contents = str_replace("use Corcel\\Model\\Page;\n", "use Corcel\\Model\\Tag;\n", $contents);
        file_put_contents($controller, $contents);

        [, $output] = $this->fromCorcel('--force');

        $rewritten = (string) file_get_contents($controller);
        $this->assertStringContainsString("use Stallyons\\PressBridge\\Model\\Tag;\n", $rewritten);
        $this->assertStringNotContainsString('Corcel\\Model\\Page', $rewritten);
        $this->assertStringContainsString('Stallyons\\PressBridge\\Model\\Tag', $output);
    }

    public function test_path_option_replaces_the_defaults(): void
    {
        [$code, $output] = $this->fromCorcel('--dry-run --path=config --path=bootstrap/providers.php');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('config/auth.php', $output);
        $this->assertStringContainsString('config/corcel.php', $output);
        $this->assertStringContainsString('bootstrap/providers.php', $output);
        $this->assertStringNotContainsString('app/', $output);
        $this->assertStringNotContainsString('composer.json', $output);
        $this->assertStringNotContainsString('posts.blade.php', $output);
        $this->assertStringContainsString('4 references in 3 files; 2 to change by hand; 0 notices', $output);
    }

    public function test_a_missing_path_is_an_error(): void
    {
        [$code, $output] = $this->fromCorcel('--dry-run --path=nowhere');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('nowhere', $output);
    }

    public function test_clean_app_dry_run_exits_0(): void
    {
        self::removeDirectory($this->base);
        mkdir($this->base.'/app/Models', 0777, true);
        file_put_contents($this->base.'/app/Models/Event.php', "<?php\n\nnamespace App\\Models;\n\nuse Stallyons\\PressBridge\\Model\\Post;\n\nclass Event extends Post\n{\n}\n");
        file_put_contents($this->base.'/composer.json', "{\"require\": {\"stallyons/pressbridge\": \"^2.0\"}}\n");

        [$code, $output] = $this->fromCorcel('--dry-run');

        $this->assertSame(0, $code);
        $this->assertStringContainsString('No Corcel references found', $output);
    }

    public function test_vendor_and_storage_are_never_read(): void
    {
        $before = $this->hashes();
        mkdir($this->base.'/app/node_modules');
        file_put_contents($this->base.'/app/node_modules/x.php', "<?php\n\nuse Corcel\\Model\\Post;\n");

        [, $output] = $this->fromCorcel('--force --path=.');

        foreach (['vendor/', 'storage/', 'node_modules/', 'bootstrap/cache/'] as $folder) {
            $this->assertStringNotContainsString($folder, $output);
        }

        $after = $this->hashes();
        foreach (['vendor/corcel/x.php', 'storage/x.php', 'bootstrap/cache/packages.php'] as $file) {
            $this->assertSame($before[$file], $after[$file], $file.' is unchanged');
        }
        $this->assertStringContainsString('use Corcel\\Model\\Post;', (string) file_get_contents($this->base.'/app/node_modules/x.php'));
        $this->assertStringContainsString('Stallyons\\PressBridge\\Model\\User', (string) file_get_contents($this->base.'/config/auth.php'));
    }

    public function test_an_unparsable_file_is_an_error_only_when_it_mentions_corcel(): void
    {
        file_put_contents($this->base.'/app/Broken.php', "<?php\n\nuse Corcel\\Model\\Post;\n\nfunction broken(\n");

        [$code, $output] = $this->fromCorcel('--dry-run --path=app/Broken.php --path=app/Support');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('app/Broken.php', $output);
        $this->assertStringContainsString('does not parse', $output);
        $this->assertStringNotContainsString('Draft.php', $output);

        [$code] = $this->fromCorcel('--dry-run --path=app/Support');
        $this->assertSame(0, $code);
    }

    public function test_folders_named_like_skipped_ones_in_another_case_are_read(): void
    {
        foreach (['app/Services/Storage/S.php', 'app/Models/Vendor/V.php'] as $file) {
            mkdir(dirname($this->base.'/'.$file), 0777, true);
            file_put_contents($this->base.'/'.$file, "<?php\n\nuse Corcel\\Model\\Post;\n");
        }

        [$code, $output] = $this->fromCorcel('--dry-run --path=app');

        $this->assertSame(1, $code);
        $this->assertMatchesRegularExpression('/app\/Services\/Storage\/S\.php\s*\|\s*3\s*\|\s*rewrite/', $output);
        $this->assertMatchesRegularExpression('/app\/Models\/Vendor\/V\.php\s*\|\s*3\s*\|\s*rewrite/', $output);
    }

    public function test_an_absolute_path_inside_the_app_is_read_as_relative(): void
    {
        [$code, $output] = $this->fromCorcelWith(['--dry-run' => true, '--path' => [$this->base.DIRECTORY_SEPARATOR.'config']]);

        $this->assertSame(1, $code);
        $this->assertMatchesRegularExpression('/\|\s*config\/auth\.php\s*\|\s*18\s*\|/', $output);
        $this->assertStringNotContainsString($this->base, $output);
    }

    public function test_a_path_outside_the_app_is_refused_and_nothing_is_read(): void
    {
        $outside = $this->base.'-outside';
        mkdir($outside);
        file_put_contents($outside.'/x.php', "<?php\n\nuse Corcel\\Model\\Post;\n");

        try {
            foreach ([['..'], ['config/../..'], [$outside], ['config', $outside]] as $paths) {
                [$code, $output] = $this->fromCorcelWith(['--dry-run' => true, '--path' => $paths]);

                $this->assertSame(1, $code, implode(',', $paths));
                $this->assertStringContainsString('outside the app', $output);
                $this->assertStringNotContainsString('x.php', $output);
                $this->assertStringNotContainsString('auth.php', $output, 'nothing is read');
            }
        } finally {
            unlink($outside.'/x.php');
            rmdir($outside);
        }
    }

    public function test_a_skipped_folder_given_as_a_path_is_reported(): void
    {
        [$code, $output] = $this->fromCorcel('--dry-run --path=vendor --path=storage/x.php');

        $this->assertSame(0, $code);
        $this->assertStringContainsString('vendor is excluded and skipped', $output);
        $this->assertStringContainsString('storage/x.php is excluded and skipped', $output);
        $this->assertStringNotContainsString('rewrite', $output);
    }

    public function test_a_linked_file_given_as_a_path_is_skipped(): void
    {
        $link = $this->base.'/app/Linked.php';

        if (! @symlink($this->base.'/vendor/corcel/x.php', $link)) {
            $this->markTestSkipped('This system cannot create symbolic links.');
        }

        $before = (string) file_get_contents($this->base.'/vendor/corcel/x.php');
        [, $output] = $this->fromCorcel('--force --path=app/Linked.php');

        $this->assertStringContainsString('app/Linked.php is a link and skipped', $output);
        $this->assertSame($before, (string) file_get_contents($this->base.'/vendor/corcel/x.php'));
    }

    public function test_an_unreadable_folder_is_an_error_and_the_rest_is_read(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Folders cannot be made unreadable with chmod on Windows.');
        }

        $locked = $this->base.'/app/Locked';
        mkdir($locked);
        file_put_contents($locked.'/L.php', "<?php\n\nuse Corcel\\Model\\Post;\n");
        chmod($locked, 0000);

        try {
            if (is_readable($locked)) {
                $this->markTestSkipped('This user can read any folder (root).');
            }

            [$code, $output] = $this->fromCorcel('--dry-run --path=app');

            $this->assertSame(1, $code);
            $this->assertStringContainsString('app/Locked', $output);
            $this->assertStringContainsString('could not be read', $output);
            $this->assertMatchesRegularExpression('/app\/Models\/Event\.php\s*\|\s*5\s*\|/', $output);
        } finally {
            chmod($locked, 0777);
        }
    }

    public function test_a_failed_write_leaves_the_file_and_no_temporary_file(): void
    {
        $auth = $this->base.'/config/auth.php';
        $windows = DIRECTORY_SEPARATOR === '\\';
        $locked = $windows ? $auth : $this->base.'/config';
        $before = $this->hashes();

        chmod($locked, $windows ? 0444 : 0555);

        try {
            clearstatcache();
            if (is_writable($locked)) {
                $this->markTestSkipped('This user can write anywhere (root).');
            }

            [$code, $output] = $this->fromCorcel('--force');
        } finally {
            chmod($locked, $windows ? 0666 : 0777);
        }

        $this->assertSame(1, $code);
        $this->assertStringContainsString('config/auth.php: left unchanged', $output);
        $this->assertStringContainsString('Rewrote 6 references in 2 files', $output);
        $this->assertStringContainsString('8 references still to change by hand', $output);
        $this->assertSame($before['config/auth.php'], $this->hashes()['config/auth.php']);
        $this->assertSame([], array_filter(array_keys(self::filesIn($this->base)), static fn (string $file): bool => substr($file, -4) === '.tmp'));
    }

    public function test_unchanged_files_keep_their_modification_time(): void
    {
        $past = time() - 86400;
        foreach (self::filesIn($this->base) as $path) {
            touch($path, $past);
        }

        $this->fromCorcel('--force');
        clearstatcache();

        $rewritten = ['app/Http/Controllers/PostController.php', 'app/Models/Event.php', 'config/auth.php'];
        foreach (self::filesIn($this->base) as $relative => $path) {
            if (in_array($relative, $rewritten, true)) {
                $this->assertNotSame($past, filemtime($path), $relative.' was written');
            } else {
                $this->assertSame($past, filemtime($path), $relative.' was not written');
            }
        }
    }

    public function test_a_folder_that_cannot_be_listed_is_an_error(): void
    {
        if (DIRECTORY_SEPARATOR === '\\') {
            $this->markTestSkipped('Folder permissions cannot be set with chmod on Windows.');
        }

        $locked = $this->base.'/app/Listed';
        mkdir($locked);
        file_put_contents($locked.'/L.php', "<?php\n\nuse Corcel\\Model\\Post;\n");
        chmod($locked, 0444);

        try {
            if (@file_get_contents($locked.'/L.php') !== false) {
                $this->markTestSkipped('This user can read any folder (root).');
            }

            [$code, $output] = $this->fromCorcel('--dry-run --path=app');

            $this->assertSame(1, $code);
            $this->assertStringContainsString('app/Listed', $output);
            $this->assertStringContainsString('could not be read', $output);
        } finally {
            chmod($locked, 0777);
        }
    }

    public function test_rewritten_files_keep_their_owner_and_group(): void
    {
        $files = ['app/Http/Controllers/PostController.php', 'app/Models/Event.php', 'config/auth.php'];
        $before = array_map(fn (string $file): array => [fileowner($this->base.'/'.$file), filegroup($this->base.'/'.$file)], $files);

        $this->fromCorcel('--force');
        clearstatcache();

        $after = array_map(fn (string $file): array => [fileowner($this->base.'/'.$file), filegroup($this->base.'/'.$file)], $files);
        $this->assertSame($before, $after);
        $this->assertStringContainsString('pressbridge', (string) file_get_contents($this->base.'/config/auth.php'));
    }

    public function test_a_default_folder_that_is_a_link_is_not_read_and_fails_the_run(): void
    {
        $outside = $this->base.'-outside';
        mkdir($outside);
        file_put_contents($outside.'/x.php', "<?php\n\nuse Corcel\\Model\\Post;\n");
        self::removeDirectory($this->base.'/routes');

        try {
            if (! @symlink($outside, $this->base.'/routes') || ! @symlink($this->base.'/app', $this->base.'/database')) {
                $this->markTestSkipped('This system cannot create symbolic links to folders.');
            }

            [$code, $output] = $this->fromCorcel('--dry-run');

            $this->assertSame(1, $code);
            $this->assertStringContainsString('routes: is a link; it was not read, check it by hand', $output);
            $this->assertStringContainsString('database: is a link; it was not read, check it by hand', $output);
            $this->assertStringNotContainsString('x.php', $output);
            $this->assertStringNotContainsString('database/', $output);
            $this->assertMatchesRegularExpression('/config\/auth\.php\s*\|\s*18\s*\|/', $output, 'the rest is still read');
        } finally {
            foreach (['routes', 'database'] as $link) {
                if (is_link($this->base.'/'.$link)) {
                    @unlink($this->base.'/'.$link) || @rmdir($this->base.'/'.$link);
                }
            }
            unlink($outside.'/x.php');
            rmdir($outside);
        }
    }

    public function test_a_file_that_would_not_parse_after_the_rewrite_lists_its_findings(): void
    {
        $command = new class extends FromCorcelCommand
        {
            protected function scanContents(string $contents, string $relativePath): FileScan
            {
                $scan = parent::scanContents($contents, $relativePath);

                if ($relativePath !== 'config/auth.php') {
                    return $scan;
                }

                return new FileScan(array_map(
                    static fn (Finding $f): Finding => new Finding(Finding::MANUAL, $f->file(), $f->line(), $f->found(), $f->replacement(), 'the rewritten file would not parse; change it by hand'),
                    $scan->findings()
                ), null, 'would not parse after the change: test');
            }
        };
        $command->setLaravel($this->app);
        $this->app->make(Kernel::class)->registerCommand($command);

        [$code, $output] = $this->fromCorcel('--dry-run --path=config');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('config/auth.php: would not parse after the change', $output);
        $this->assertMatchesRegularExpression('/config\/auth\.php\s*\|\s*18\s*\|\s*manual\s*\|/', $output);
        $this->assertMatchesRegularExpression('/config\/auth\.php\s*\|\s*19\s*\|\s*manual\s*\|/', $output);
    }

    public function test_the_command_is_described(): void
    {
        $commands = Artisan::all();

        $this->assertArrayHasKey('pressbridge:from-corcel', $commands);
        $this->assertSame('List (and rewrite) Corcel references in this app', $commands['pressbridge:from-corcel']->getDescription());
    }

    /**
     * @return array{int, string}
     */
    private function fromCorcel(string $arguments): array
    {
        $this->withoutMockingConsoleOutput();
        $code = $this->artisan('pressbridge:from-corcel '.$arguments);

        return [(int) $code, Artisan::output()];
    }

    /**
     * @param  array<string, mixed>  $parameters
     * @return array{int, string}
     */
    private function fromCorcelWith(array $parameters): array
    {
        $this->withoutMockingConsoleOutput();
        $code = $this->artisan('pressbridge:from-corcel', $parameters);

        return [(int) $code, Artisan::output()];
    }

    /**
     * The File column of the findings table.
     */
    private function fileColumn(string $output): string
    {
        preg_match_all('/^\|\s*(\S+)\s*\|/m', $output, $matches);

        return implode("\n", $matches[1]);
    }

    /**
     * @return array<string, string> relative path => sha1
     */
    private function hashes(): array
    {
        return array_map(static fn (string $path): string => (string) sha1_file($path), self::filesIn($this->base));
    }

    private static function fixture(string $name): string
    {
        return dirname(__DIR__).'/fixtures/'.$name;
    }

    /**
     * @return array<string, string> relative path (with /) => full path, sorted
     */
    private static function filesIn(string $directory): array
    {
        $files = [];
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));

        foreach ($iterator as $file) {
            /** @var SplFileInfo $file */
            $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($directory) + 1));
            $files[$relative] = $file->getPathname();
        }

        ksort($files);

        return $files;
    }

    private static function copyDirectory(string $from, string $to): void
    {
        foreach (self::filesIn($from) as $relative => $path) {
            $target = $to.'/'.$relative;

            if (! is_dir(dirname($target))) {
                mkdir(dirname($target), 0777, true);
            }

            copy($path, $target);
        }
    }

    private static function removeDirectory(string $directory): void
    {
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST
        );

        foreach ($iterator as $item) {
            /** @var SplFileInfo $item */
            $item->isDir() && ! $item->isLink() ? rmdir($item->getPathname()) : unlink($item->getPathname());
        }

        rmdir($directory);
    }
}
