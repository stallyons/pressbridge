<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use Illuminate\Support\Facades\Artisan;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;

/**
 * The pressbridge:doctor command on an in-memory SQLite WordPress database.
 */
class DoctorCommandTest extends TestCase
{
    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    protected function defineEnvironment($app)
    {
        foreach (['wordpress' => 'wp_', 'other' => 'site_'] as $name => $prefix) {
            $app['config']->set('database.connections.'.$name, [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => $prefix,
            ]);
        }
    }

    private function createSite(string $connection, string $prefix): void
    {
        $pdo = $this->app['db']->connection($connection)->getPdo();
        WordPressSchema::create($pdo, $prefix);
        $pdo->exec("CREATE TABLE {$prefix}links (link_id INTEGER PRIMARY KEY AUTOINCREMENT)");
    }

    /**
     * @return array{int, string}
     */
    private function doctor(string $arguments = ''): array
    {
        $this->withoutMockingConsoleOutput();
        $code = $this->artisan(trim('pressbridge:doctor '.$arguments));

        return [(int) $code, Artisan::output()];
    }

    /**
     * Review Focus 4: no WooCommerce and no ACF.
     */
    public function test_a_plain_site_exits_zero_with_information_rows(): void
    {
        $this->createSite('wordpress', 'wp_');

        [$code, $output] = $this->doctor();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('Check', $output);
        $this->assertStringContainsString('Status', $output);
        $this->assertStringContainsString('Detail', $output);
        $this->assertMatchesRegularExpression('/WooCommerce\s*\|\s*INFO\s*\|\s*not installed/', $output);
        $this->assertMatchesRegularExpression('/ACF\s*\|\s*INFO\s*\|\s*no field groups found/', $output);
        $this->assertMatchesRegularExpression('/Core tables\s*\|\s*OK\s*\|\s*12 of 12 found/', $output);
    }

    public function test_the_connection_option_picks_the_connection(): void
    {
        $this->createSite('other', 'site_');

        [$code, $output] = $this->doctor('--connection=other');

        $this->assertSame(0, $code);
        $this->assertStringContainsString('other (sqlite)', $output);
    }

    public function test_a_failing_check_exits_one(): void
    {
        $this->createSite('wordpress', 'wp_');
        $this->app['db']->connection('wordpress')->getPdo()->exec('DROP TABLE wp_links');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code);
        $this->assertMatchesRegularExpression('/Core tables\s*\|\s*FAIL\s*\|\s*missing or unreadable: wp_links/', $output);
    }

    public function test_an_unknown_connection_exits_one(): void
    {
        [$code, $output] = $this->doctor('--connection=missing');

        $this->assertSame(1, $code);
        $this->assertStringContainsString('ConnectionNotConfigured: could not connect', $output);
    }
}
