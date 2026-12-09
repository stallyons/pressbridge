<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Orchestra\Testbench\TestCase;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Tests\Support\LaravelGlobals;
use Stallyons\PressBridge\Tests\Support\UsesTestDatabase;

/**
 * pressbridge:doctor against the WordPress fixtures. Extra users are added
 * inside a transaction that is rolled back afterwards.
 */
class DoctorCommandTest extends TestCase
{
    use UsesTestDatabase;

    /** One user per format the fixtures lack, added for the run. */
    private const EXTRA_USERS = [
        'pbdoc_phpass' => '$P$BnHBQpRgRDNQUbJA8z0Js0hZ8PaZtV/',
        'pbdoc_bcrypt' => '$2y$10$Q0D5vT8iE0bZsq0xmh2a2eQ7.9Q1Xf5mG9Q3m9d0vFh3u6E0y7m3W',
        'pbdoc_md5' => '5f4dcc3b5aa765d61d8327deb882cf99',
        'pbdoc_argon' => '$argon2id$v=19$m=65536,t=4,p=1$cGJkb2NzYWx0$cGJkb2NoYXNoaGFzaGhhc2g',
        'pbdoc_empty' => '',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->requireTestDatabase();
    }

    protected function tearDown(): void
    {
        if ($this->app !== null && array_key_exists('wordpress', $this->app['db']->getConnections())) {
            $db = $this->db();

            while ($db->transactionLevel() > 0) {
                $db->rollBack();
            }

            $this->app['db']->purge('wordpress');
        }

        parent::tearDown();

        LaravelGlobals::forgetPaginationResolvers();
    }

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->app['db']->connection('wordpress');

        return $connection;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    private function useFixture(string $label, array $overrides = []): void
    {
        $this->app['config']->set('database.connections.wordpress', array_merge($this->connectionParams($this->fixture($label)), $overrides));
    }

    /**
     * @return array{int, string}
     */
    private function doctor(): array
    {
        $this->withoutMockingConsoleOutput();
        $code = $this->artisan('pressbridge:doctor');

        return [(int) $code, Artisan::output()];
    }

    /**
     * The format the doctor puts a stored hash in, worked out here in PHP.
     */
    private static function format(string $hash): string
    {
        if ($hash === '') {
            return 'empty';
        }

        foreach (['$wp$' => 'wp-bcrypt', '$2y$' => 'bcrypt', '$2a$' => 'bcrypt', '$2b$' => 'bcrypt', '$P$' => 'phpass', '$H$' => 'phpass', '$argon2' => 'argon2'] as $prefix => $format) {
            if (str_starts_with($hash, $prefix)) {
                return $format;
            }
        }

        return strlen($hash) === 32 && ! str_starts_with($hash, '$') ? 'md5 (legacy)' : 'other';
    }

    /**
     * @group TC-011
     */
    #[Group('TC-011')]
    public function test_the_doctor_reports_a_woocommerce_hpos_store_without_secrets(): void
    {
        $this->useFixture('woo-hpos');
        $db = $this->db();
        $db->beginTransaction();

        foreach (self::EXTRA_USERS as $login => $pass) {
            $db->table('users')->insert([
                'user_login' => $login,
                'user_pass' => $pass,
                'user_nicename' => $login,
                'user_email' => $login.'@doctor.pressbridge.test',
                'user_url' => '',
                'user_registered' => '2026-01-01 00:00:00',
                'user_activation_key' => '',
                'user_status' => 0,
                'display_name' => $login,
            ]);
        }

        $rows = $db->table('users')->get(['user_pass', 'user_email']);
        $counts = array_fill_keys(['wp-bcrypt', 'bcrypt', 'phpass', 'argon2', 'md5 (legacy)', 'empty', 'other'], 0);

        foreach ($rows as $row) {
            $counts[self::format((string) $row->user_pass)]++;
        }

        $this->assertGreaterThan(0, $counts['wp-bcrypt'], 'The fixture holds $wp$ hashes.');

        $expected = implode(', ', array_map(static fn (string $format, int $count): string => $format.' '.$count, array_keys($counts), $counts));

        [$code, $output] = $this->doctor();

        $this->assertSame(0, $code, $output);
        $this->assertMatchesRegularExpression('/Connection\s*\|\s*OK\s*\|\s*wordpress \(mysql\), /', $output);
        $this->assertMatchesRegularExpression('/Table prefix\s*\|\s*INFO\s*\|\s*wp_\s*\|/', $output);
        $this->assertMatchesRegularExpression('/Core tables\s*\|\s*OK\s*\|\s*12 of 12 found/', $output);
        $this->assertStringContainsString('orders detected: hpos; configured: auto', $output);
        $this->assertMatchesRegularExpression('/Password hashes\s*\|\s*WARN\s*\|\s*'.preg_quote($expected, '/').'/', $output);

        foreach ($rows as $row) {
            if ((string) $row->user_pass !== '') {
                $this->assertStringNotContainsString((string) $row->user_pass, $output);
            }

            if ((string) $row->user_email !== '') {
                $this->assertStringNotContainsString((string) $row->user_email, $output);
            }
        }
    }

    /**
     * Review Focus 3: a sub-site prefix finds the users and network tables
     * at the base prefix.
     *
     * @group TC-011
     */
    #[Group('TC-011')]
    public function test_the_doctor_on_a_multisite_sub_site_prefix(): void
    {
        $this->useFixture('multisite', ['prefix' => 'wp_2_']);

        [$code, $output] = $this->doctor();

        $this->assertSame(0, $code, $output);
        $this->assertStringContainsString('wp_2_ (sub-site; users and network tables use wp_)', $output);
        $this->assertMatchesRegularExpression('/Core tables\s*\|\s*OK\s*\|\s*12 of 12 found/', $output);
        $this->assertStringContainsString('yes (network tables: 6 of 6 found)', $output);
        $this->assertStringNotContainsString('FAIL', $output);
    }

    /**
     * Review Focus 5.
     *
     * @group TC-012
     */
    #[Group('TC-012')]
    public function test_a_wrong_password_fails_without_printing_the_credentials(): void
    {
        $password = 'pb-wrong-'.bin2hex(random_bytes(6));
        $this->useFixture('woo-hpos', ['password' => $password]);
        $params = $this->app['config']->get('database.connections.wordpress');

        [$code, $output] = $this->doctor();

        $this->assertSame(1, $code);
        $this->assertMatchesRegularExpression('/Connection\s*\|\s*FAIL\s*\|\s*[A-Za-z]+( \(code [A-Za-z0-9]+\))?: could not connect/', $output);
        $this->assertStringNotContainsString($password, $output);
        $this->assertStringNotContainsString((string) $params['username'], $output);
        $this->assertStringNotContainsString((string) $params['host'], $output);
        $this->assertStringNotContainsString((string) $params['database'], $output);
    }
}
