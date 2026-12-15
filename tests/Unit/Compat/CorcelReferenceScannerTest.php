<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Compat;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;
use Stallyons\PressBridge\Compat\Migration\CorcelReferenceScanner;
use Stallyons\PressBridge\Compat\Migration\Finding;

/**
 * @group TC-111
 */
#[Group('TC-111')]
class CorcelReferenceScannerTest extends TestCase
{
    private const PROVIDER_REASON = "delete this entry; PressBridge's provider is auto-discovered";

    /**
     * @return array<string, array{string, string, ?string, list<string>}>
     */
    public static function cases(): array
    {
        $r = Finding::REWRITE;
        $m = Finding::MANUAL;
        $n = Finding::NOTICE;

        return [
            'use import' => [
                'app/A.php',
                "<?php\nnamespace App;\n\nuse Corcel\\Model\\Post;\n",
                "<?php\nnamespace App;\n\nuse Stallyons\\PressBridge\\Model\\Post;\n",
                [$r],
            ],
            'fully qualified static call keeps its backslash' => [
                'app/A.php',
                "<?php\nnamespace App;\n\$n = \\Corcel\\Model\\Post::published()->count();\n",
                "<?php\nnamespace App;\n\$n = \\Stallyons\\PressBridge\\Model\\Post::published()->count();\n",
                [$r],
            ],
            'new, extends, instanceof, type hints and ::class' => [
                'routes/web.php',
                "<?php\n\$p = new Corcel\\Model\\Page;\nclass P extends \\Corcel\\Model\\Post {}\n"
                ."function f(\\Corcel\\Model\\Post \$p): ?Corcel\\Model\\Page { return \$p instanceof Corcel\\Model\\Page ? \$p : null; }\n"
                ."\$c = \\Corcel\\Model\\Post::class;\n",
                "<?php\n\$p = new Stallyons\\PressBridge\\Model\\Page;\nclass P extends \\Stallyons\\PressBridge\\Model\\Post {}\n"
                ."function f(\\Stallyons\\PressBridge\\Model\\Post \$p): ?Stallyons\\PressBridge\\Model\\Page { return \$p instanceof Stallyons\\PressBridge\\Model\\Page ? \$p : null; }\n"
                ."\$c = \\Stallyons\\PressBridge\\Model\\Post::class;\n",
                [$r, $r, $r, $r, $r, $r],
            ],
            'helper import gets an alias' => [
                'app/A.php',
                "<?php\nuse Corcel\\Corcel;\n",
                "<?php\nuse Stallyons\\PressBridge\\PressBridge as Corcel;\n",
                [$r],
            ],
            'old trait name import gets an alias' => [
                'app/A.php',
                "<?php\nuse Corcel\\Traits\\HasMetaFields;\n",
                "<?php\nuse Stallyons\\PressBridge\\Concerns\\MetaFields as HasMetaFields;\n",
                [$r],
            ],
            'an existing alias is kept' => [
                'app/A.php',
                "<?php\nuse Corcel\\Model\\Post as WpPost;\n",
                "<?php\nuse Stallyons\\PressBridge\\Model\\Post as WpPost;\n",
                [$r],
            ],
            'trait use in a class body is mapped without an alias' => [
                'app/A.php',
                "<?php\nnamespace App;\nclass A { use \\Corcel\\Traits\\HasMetaFields; }\n",
                "<?php\nnamespace App;\nclass A { use \\Stallyons\\PressBridge\\Concerns\\MetaFields; }\n",
                [$r],
            ],
            'closure use is left alone' => [
                'app/A.php',
                "<?php\n\$f = function () use (\$x) { return \\Corcel\\Model\\Post::class; };\n",
                "<?php\n\$f = function () use (\$x) { return \\Stallyons\\PressBridge\\Model\\Post::class; };\n",
                [$r],
            ],
            'comma-separated imports' => [
                'app/A.php',
                "<?php\nuse Corcel\\Model\\Post, Corcel\\Corcel;\n",
                "<?php\nuse Stallyons\\PressBridge\\Model\\Post, Stallyons\\PressBridge\\PressBridge as Corcel;\n",
                [$r, $r],
            ],
            'group use' => [
                'app/A.php',
                "<?php\nuse Corcel\\Model\\{Post, Page};\n",
                "<?php\nuse Stallyons\\PressBridge\\Model\\{Post, Page};\n",
                [$r],
            ],
            'mixed group use' => [
                'app/A.php',
                "<?php\nuse Corcel\\Model\\{Post, Nonexistent};\n",
                null,
                [$m],
            ],
            'namespace-only import' => [
                'app/A.php',
                "<?php\nuse Corcel\\Model\\Meta;\n\$m = Meta\\PostMeta::find(1);\n",
                null,
                [$m],
            ],
            'class import used as a namespace prefix' => [
                'app/A.php',
                "<?php\nnamespace App;\nuse Corcel\\Model;\nclass A extends Model { function p() { return Model\\Post::find(1); } }\n",
                "<?php\nnamespace App;\nuse Stallyons\\PressBridge\\Model;\nclass A extends Model { function p() { return Model\\Post::find(1); } }\n",
                [$r],
            ],
            'import prefix that no longer lines up' => [
                'app/A.php',
                "<?php\nnamespace App;\nuse Corcel\\Model;\n\$c = Model\\Collection\\MetaCollection::class;\n",
                "<?php\nnamespace App;\nuse Stallyons\\PressBridge\\Model;\n\$c = Model\\Collection\\MetaCollection::class;\n",
                [$r, $m],
            ],
            'unaliased trait' => [
                'app/A.php',
                "<?php\nuse Corcel\\Concerns\\CustomTimestamps;\n",
                null,
                [$m],
            ],
            'acf gallery field' => [
                'app/A.php',
                "<?php\nuse Corcel\\Acf\\Field\\Gallery;\n",
                "<?php\nuse Stallyons\\PressBridge\\Acf\\Field\\Gallery;\n",
                [$r],
            ],
            'acf field factory' => [
                'app/A.php',
                "<?php\n\$f = \\Corcel\\Acf\\FieldFactory::make('x', \$post);\n",
                null,
                [$m],
            ],
            'service provider' => [
                'config/app.php',
                "<?php\nreturn ['providers' => [\n    Corcel\\Laravel\\CorcelServiceProvider::class,\n]];\n",
                null,
                [$m],
            ],
            'doc comment rewritten, plain comment untouched' => [
                'app/A.php',
                "<?php\n/** @var \\Corcel\\Model\\Post \$p */\n// Corcel\\Model\\Post\n/* \\Corcel\\Model\\Post */\n",
                "<?php\n/** @var \\Stallyons\\PressBridge\\Model\\Post \$p */\n// Corcel\\Model\\Post\n/* \\Corcel\\Model\\Post */\n",
                [$r],
            ],
            'string values are manual' => [
                'app/A.php',
                "<?php\n\$a = 'Corcel\\Model\\Post';\n\$b = \"Corcel\\\\Model\\\\Post\";\n",
                null,
                [$m, $m],
            ],
            'string array keys are notices, values manual' => [
                'app/Providers/AppServiceProvider.php',
                "<?php\nRelation::morphMap([\n    'Corcel\\Model\\Post' /* stored */ => \\App\\Models\\Event::class,\n    'post' => 'Corcel\\Model\\Post',\n]);\n",
                null,
                [$n, $m],
            ],
            'strings passed to functions are manual' => [
                'config/auth.php',
                "<?php\nreturn ['model' => env('AUTH_MODEL', 'Corcel\\Model\\User'), 'ok' => class_exists('Corcel\\X')];\n",
                null,
                [$m, $m],
            ],
            'auth driver from env() in config/auth.php is manual' => [
                'config/auth.php',
                "<?php\nreturn ['providers' => ['wp' => ['driver' => env('AUTH_DRIVER', 'corcel'), 'model' => 'App\\User']], 'name' => 'corcel'];\n",
                null,
                [$m],
            ],
            'a duplicate import is manual' => [
                'app/A.php',
                "<?php\nnamespace App;\nuse Stallyons\\PressBridge\\Model\\Post;\nuse Corcel\\Model\\Post;\nuse Corcel\\Model\\Page;\n",
                "<?php\nnamespace App;\nuse Stallyons\\PressBridge\\Model\\Post;\nuse Corcel\\Model\\Post;\nuse Stallyons\\PressBridge\\Model\\Page;\n",
                [$m, $r],
            ],
            'a duplicate in another namespace block is fine' => [
                'app/A.php',
                "<?php\nnamespace A {\nuse Stallyons\\PressBridge\\Model\\Post;\n}\nnamespace B {\nuse Corcel\\Model\\Post;\n}\n",
                "<?php\nnamespace A {\nuse Stallyons\\PressBridge\\Model\\Post;\n}\nnamespace B {\nuse Stallyons\\PressBridge\\Model\\Post;\n}\n",
                [$r],
            ],
            'names under a non-Corcel import aliased as Corcel are relative to it' => [
                'app/A.php',
                "<?php\nuse App\\Legacy as Corcel;\n\$p = new Corcel\\Model\\Post;\n/** @var Corcel\\Model\\Post \$q */\n\$r = new \\Corcel\\Model\\Page;\n",
                "<?php\nuse App\\Legacy as Corcel;\n\$p = new Corcel\\Model\\Post;\n/** @var Corcel\\Model\\Post \$q */\n\$r = new \\Stallyons\\PressBridge\\Model\\Page;\n",
                [$r],
            ],
            'auth driver in config/auth.php' => [
                'config/auth.php',
                "<?php\nreturn ['providers' => [\n    'wp' => ['driver' => 'corcel'],\n    'wp2' => [\"driver\"  =>  \"corcel\"],\n]];\n",
                "<?php\nreturn ['providers' => [\n    'wp' => ['driver' => 'pressbridge'],\n    'wp2' => [\"driver\"  =>  \"pressbridge\"],\n]];\n",
                [$r, $r],
            ],
            'auth driver elsewhere is untouched' => [
                'config/other.php',
                "<?php\nreturn ['driver' => 'corcel'];\n",
                null,
                [],
            ],
            'blade is report-only' => [
                'resources/views/a.blade.php',
                "<p>{{ \\Corcel\\Model\\Post::count() }}</p>\n",
                null,
                [$m],
            ],
            'config/corcel.php is report-only' => [
                'config/corcel.php',
                "<?php\nreturn ['connection' => 'wordpress'];\n",
                null,
                [$m],
            ],
            'composer.json is report-only' => [
                'composer.json',
                "{\n    \"require\": {\n        \"jgrossi/corcel\": \"^8.0\",\n        \"corcel/acf\": \"^4.0\"\n    }\n}\n",
                null,
                [$m, $m],
            ],
            'composer.json without corcel' => [
                'composer.json',
                "{\n    \"require\": {\n        \"laravel/framework\": \"^12.0\"\n    }\n}\n",
                null,
                [],
            ],
            'look-alike names' => [
                'app/A.php',
                "<?php\nuse App\\Corcel\\Post;\nuse CorcelExtras\\Foo;\n\$x = new \\App\\Corcel\\Post;\n/** @var \\App\\Corcel\\Post */\n",
                null,
                [],
            ],
            'qualified name relative to a namespace' => [
                'app/A.php',
                "<?php\nnamespace App;\n\$x = new Corcel\\Model\\Post;\n",
                null,
                [],
            ],
            'no reference' => [
                'app/A.php',
                "<?php\necho 'hello';\n",
                null,
                [],
            ],
        ];
    }

    /**
     * @dataProvider cases
     *
     * @param  list<string>  $kinds
     */
    #[DataProvider('cases')]
    public function test_scans_a_file(string $path, string $input, ?string $expected, array $kinds): void
    {
        $scan = (new CorcelReferenceScanner)->scan($input, $path);

        $this->assertNull($scan->error());
        $this->assertSame($expected, $scan->newContent());
        $this->assertSame($kinds, array_map(static fn (Finding $f): string => $f->kind(), $scan->findings()));

        foreach ($scan->findings() as $finding) {
            $this->assertSame($path, $finding->file());
        }
    }

    public function test_reports_line_numbers_found_text_and_replacements(): void
    {
        $input = "<?php\n\nuse Corcel\\Model\\Post;\nuse Corcel\\Corcel;\n\n/**\n * @return \\Corcel\\Model\\Page\n */\nfunction f() { return 'Corcel\\Model\\Page'; }\n";

        $findings = (new CorcelReferenceScanner)->scan($input, 'app/A.php')->findings();

        $this->assertSame(
            [
                [Finding::REWRITE, 3, 'Corcel\\Model\\Post', 'Stallyons\\PressBridge\\Model\\Post'],
                [Finding::REWRITE, 4, 'Corcel\\Corcel', 'Stallyons\\PressBridge\\PressBridge as Corcel'],
                [Finding::REWRITE, 7, '\\Corcel\\Model\\Page', '\\Stallyons\\PressBridge\\Model\\Page'],
                [Finding::MANUAL, 9, 'Corcel\\Model\\Page', 'Stallyons\\PressBridge\\Model\\Page'],
            ],
            array_map(static fn (Finding $f): array => [$f->kind(), $f->line(), $f->found(), $f->replacement()], $findings),
        );
    }

    public function test_manual_findings_carry_the_guide_reason(): void
    {
        $input = "<?php\nuse Corcel\\Concerns\\CustomTimestamps;\n"
            ."use Corcel\\Laravel\\CorcelServiceProvider;\n"
            ."\$f = \\Corcel\\Acf\\FieldFactory::class;\n"
            ."use Corcel\\Model\\Meta;\n"
            ."use Corcel\\WooCommerce\\Traits\\AddressesTrait;\n"
            ."use Corcel\\Model\\{Post, Nonexistent};\n";

        $findings = (new CorcelReferenceScanner)->scan($input, 'app/A.php')->findings();

        $this->assertCount(6, $findings);
        $this->assertSame([2, 3, 4, 5, 6, 7], array_map(static fn (Finding $f): int => $f->line(), $findings));
        foreach ($findings as $finding) {
            $this->assertSame(Finding::MANUAL, $finding->kind());
            $this->assertNull($finding->replacement());
        }
        $this->assertStringContainsString('CustomTimestamps', $findings[0]->reason());
        $this->assertSame(self::PROVIDER_REASON, $findings[1]->reason());
        $this->assertStringContainsString('$post->acf', $findings[2]->reason());
        $this->assertStringContainsString('namespace', $findings[3]->reason());
        $this->assertStringContainsString('AddressesTrait', $findings[4]->reason());
        $this->assertSame('Corcel\\Model\\{Post, Nonexistent}', $findings[5]->found());
        $this->assertStringContainsString('Corcel\\Model\\Nonexistent', $findings[5]->reason());
    }

    public function test_the_provider_is_manual_in_any_form(): void
    {
        $input = "<?php\nreturn [\n    \\Corcel\\Laravel\\CorcelServiceProvider::class,\n    'Corcel\\Laravel\\CorcelServiceProvider',\n];\n";

        $scan = (new CorcelReferenceScanner)->scan($input, 'bootstrap/providers.php');

        $this->assertNull($scan->newContent());
        $this->assertSame(
            [[Finding::MANUAL, 3, self::PROVIDER_REASON], [Finding::MANUAL, 4, self::PROVIDER_REASON]],
            array_map(static fn (Finding $f): array => [$f->kind(), $f->line(), $f->reason()], $scan->findings()),
        );
    }

    public function test_blade_gives_the_replacement_as_a_hint(): void
    {
        $input = "<div>\n  {{ \\Corcel\\Model\\Post::count() }}\n</div>\n";

        $scan = (new CorcelReferenceScanner)->scan($input, 'resources/views/posts/index.blade.php');

        $this->assertNull($scan->newContent());
        $finding = $scan->findings()[0];
        $this->assertSame(Finding::MANUAL, $finding->kind());
        $this->assertSame(2, $finding->line());
        $this->assertSame('\\Corcel\\Model\\Post', $finding->found());
        $this->assertSame('\\Stallyons\\PressBridge\\Model\\Post', $finding->replacement());
    }

    public function test_report_only_files_give_their_instructions(): void
    {
        $scanner = new CorcelReferenceScanner;

        $config = $scanner->scan("<?php\nreturn [];\n", 'config/corcel.php')->findings();
        $this->assertCount(1, $config);
        $this->assertSame('copy your values into config/pressbridge.php, then delete it', $config[0]->reason());

        $composer = $scanner->scan("{\n  \"require\": {\n    \"php\": \"^8.2\",\n    \"jgrossi/corcel\": \"^8.0\"\n  },\n  \"require-dev\": {\n    \"corcel/woocommerce\": \"^3.0\"\n  }\n}\n", 'composer.json')->findings();
        $this->assertSame(
            [[4, 'jgrossi/corcel', 'composer remove jgrossi/corcel'], [7, 'corcel/woocommerce', 'composer remove corcel/woocommerce']],
            array_map(static fn (Finding $f): array => [$f->line(), $f->found(), $f->reason()], $composer),
        );
    }

    public function test_string_reasons_name_the_class_to_use(): void
    {
        $findings = (new CorcelReferenceScanner)->scan(
            "<?php\n\$a = 'Corcel\\Model\\Post';\n\$b = ['Corcel\\Model\\Post' => 1];\n\$c = 'Corcel\\Nope';\n",
            'app/A.php'
        )->findings();

        $this->assertSame('use \\Stallyons\\PressBridge\\Model\\Post::class; keep the string only if database rows store it', $findings[0]->reason());
        $this->assertSame(Finding::NOTICE, $findings[1]->kind());
        $this->assertStringContainsString('Relation::morphMap()', $findings[1]->reason());
        $this->assertSame(Finding::MANUAL, $findings[2]->kind());
        $this->assertNull($findings[2]->replacement());
        $this->assertStringContainsString('keep the string only if database rows store it', $findings[2]->reason());
    }

    public function test_a_duplicate_import_says_to_delete_the_line(): void
    {
        $findings = (new CorcelReferenceScanner)->scan(
            "<?php\nuse Corcel\\Model\\Post;\nuse Stallyons\\PressBridge\\Model\\Post;\n",
            'app/A.php'
        )->findings();

        $this->assertCount(1, $findings);
        $this->assertSame([Finding::MANUAL, 2, 'already imported; delete this line'], [$findings[0]->kind(), $findings[0]->line(), $findings[0]->reason()]);
    }

    public function test_crlf_and_bom_are_kept(): void
    {
        $input = "\u{FEFF}<?php\r\nuse Corcel\\Model\\Post;\r\n\r\n\$p = new Post;\r\n";

        $scan = (new CorcelReferenceScanner)->scan($input, 'app/A.php');

        $this->assertSame("\u{FEFF}<?php\r\nuse Stallyons\\PressBridge\\Model\\Post;\r\n\r\n\$p = new Post;\r\n", $scan->newContent());
        $this->assertSame(2, $scan->findings()[0]->line());
    }

    public function test_a_file_that_does_not_parse_is_skipped(): void
    {
        $scan = (new CorcelReferenceScanner)->scan("<?php\nuse Corcel\\Model\\Post;\nclass {\n", 'app/A.php');

        $this->assertNotNull($scan->error());
        $this->assertNull($scan->newContent());
        $this->assertSame([], $scan->findings());

        $this->assertNotNull((new CorcelReferenceScanner)->scan('<?php class {', 'app/B.php')->error());
    }
}
