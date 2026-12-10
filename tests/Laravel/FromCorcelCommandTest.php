<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use FilesystemIterator;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Group;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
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
        ['app/Providers/AppServiceProvider.php', 13, 'notice'],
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

        $this->assertStringContainsString('14 references in 8 files; 5 to change by hand; 1 notice', $output);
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
        $this->assertStringContainsString('6 references in 6 files; 5 to change by hand; 1 notice', $output);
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
