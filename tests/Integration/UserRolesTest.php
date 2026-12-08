<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Support\RuntimeCapabilities;

/**
 * Roles and capabilities as WordPress answered and stored them. The seed
 * records what user_can() says in the option pb_cap_evidence
 * ([login => [capability => bool]]) and the ids of the users it added in
 * pb_user_ids. The pbassign and pbremove users were changed through
 * WordPress; their twins start from the same rows and are changed here.
 */
class UserRolesTest extends IntegrationTestCase
{
    /** The users seeded before the role evidence (section 12 adds pb_user_ids). */
    private const EARLIER_LOGINS = ['admin', 'editor1', 'author1', 'subscriber1', 'multi'];

    private bool $connected = false;

    protected function tearDown(): void
    {
        if ($this->connected && $this->db()->transactionLevel() > 0) {
            $this->db()->rollBack();
        }

        Post::clearRegisteredPostTypes();
        Database::reset();
        parent::tearDown();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        $dirs = glob(dirname(__DIR__).'/fixtures/wp/*', GLOB_ONLYDIR);
        $cases = [];

        foreach ($dirs === false ? [] : $dirs as $dir) {
            $cases[basename($dir)] = [basename($dir)];
        }

        ksort($cases);

        return $cases;
    }

    /**
     * A run where every fixture lacks the evidence would skip every test
     * above and still look green.
     */
    public function test_some_fixture_carries_role_evidence(): void
    {
        $withEvidence = [];

        foreach (array_keys(self::labels()) as $label) {
            $this->open($label);

            if ($this->db()->table('options')->where('option_name', 'pb_cap_evidence')->exists()) {
                $withEvidence[] = $label;
            }
        }

        $this->assertNotSame([], $withEvidence, 'no fixture has pb_cap_evidence; rebuild the fixtures');
    }

    /**
     * WordPress decides the runtime-mapped capabilities (and, on a network,
     * the user, plugin, theme and core ones) from its configuration, which
     * is not in the database: there PressBridge may deny what WordPress
     * grants, never grant what it denies. Every other answer is equal.
     *
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_capabilities_match_wordpress(string $label): void
    {
        $this->connect($label);

        $evidence = $this->option('pb_cap_evidence');
        $this->assertNotSame([], $evidence, "{$label}: capabilities were recorded");

        $superAdmins = $this->superAdmins();
        $denyOnly = array_merge(RuntimeCapabilities::ALWAYS_DENIED, RuntimeCapabilities::RUNTIME);

        if ($this->isNetwork()) {
            $denyOnly = array_merge($denyOnly, RuntimeCapabilities::MULTISITE_DENIED);
        }

        foreach ($evidence as $login => $answers) {
            // WordPress answers yes to every capability for a network super admin; that needs WordPress itself.
            if (in_array((string) $login, $superAdmins, true)) {
                continue;
            }

            $user = $this->user((string) $login);

            foreach ($answers as $capability => $expected) {
                $actual = $user->hasCapability((string) $capability);

                if (in_array((string) $capability, $denyOnly, true)) {
                    $this->assertFalse($actual && ! $expected, "{$label}: {$login} {$capability} granted where WordPress denies");
                } else {
                    $this->assertSame($expected, $actual, "{$label}: {$login} {$capability}");
                }
            }

            // A role is only listed while its definition exists, so only defined roles are compared.
            foreach (['editor', 'author'] as $role) {
                $this->assertSame($answers[$role], $user->hasRole($role), "{$label}: {$login} hasRole({$role})");
            }
        }
    }

    /**
     * @group TC-054
     *
     * @dataProvider labels
     */
    #[Group('TC-054')]
    #[DataProvider('labels')]
    public function test_assign_role_matches_wordpress_rows(string $label): void
    {
        $this->connect($label);

        $this->db()->beginTransaction();
        $this->user('pbassign_twin')->assignRole('author');

        $this->assertSame($this->rows('pbassign'), $this->rows('pbassign_twin'), $label);
        $this->assertSame('2', $this->rows('pbassign_twin')['level'], "{$label}: user_level");
    }

    /**
     * The user's own level_8 counts towards user_level next to the role.
     *
     * @group TC-054
     *
     * @dataProvider labels
     */
    #[Group('TC-054')]
    #[DataProvider('labels')]
    public function test_assign_role_with_own_level_matches_wordpress_rows(string $label): void
    {
        $this->connect($label);

        $this->db()->beginTransaction();
        $this->user('pblevel_twin')->assignRole('author');

        $this->assertSame($this->rows('pblevel'), $this->rows('pblevel_twin'), $label);
        $this->assertSame('8', $this->rows('pblevel_twin')['level'], "{$label}: user_level");
    }

    /**
     * @group TC-054
     *
     * @dataProvider labels
     */
    #[Group('TC-054')]
    #[DataProvider('labels')]
    public function test_remove_role_matches_wordpress_rows(string $label): void
    {
        $this->connect($label);

        $this->db()->beginTransaction();
        $this->user('pbremove_twin')->removeRole('editor');

        $this->assertSame($this->rows('pbremove'), $this->rows('pbremove_twin'), $label);
    }

    /**
     * @group TC-055
     *
     * @dataProvider labels
     */
    #[Group('TC-055')]
    #[DataProvider('labels')]
    public function test_role_scope_matches_wordpress(string $label): void
    {
        $this->connect($label);

        $evidence = $this->option('pb_cap_evidence');
        $logins = array_merge(self::EARLIER_LOGINS, array_map('strval', array_keys($this->option('pb_user_ids'))));
        sort($logins);
        $answered = array_map('strval', array_keys($evidence));
        sort($answered);
        $this->assertSame($logins, $answered, "{$label}: WordPress answered for every seeded user");

        // user_can() answers yes to a role name for the holders of that defined role (and for super admins, left out).
        $superAdmins = $this->superAdmins();
        $expected = [];

        foreach ($evidence as $login => $answers) {
            if (($answers['editor'] ?? null) === true && ! in_array((string) $login, $superAdmins, true)) {
                $expected[] = (string) $login;
            }
        }

        sort($expected);

        /** @var list<string> $actual */
        $actual = User::role('editor')->whereIn('user_login', array_values(array_diff($logins, $superAdmins)))
            ->pluck('user_login')->map(static fn ($login): string => (string) $login)->sort()->values()->all();

        $this->assertNotSame([], $expected, "{$label}: editors exist");
        $this->assertSame($expected, $actual, $label);

        if ($label === '7.1') {
            $this->assertSame(['editor1', 'multi', 'pbremove_twin'], $actual);
        }
    }

    /**
     * Connects to the fixture; the test is skipped when it has no role
     * evidence.
     */
    private function connect(string $label): void
    {
        $this->open($label);

        if ($this->db()->table('options')->where('option_name', 'pb_cap_evidence')->doesntExist()) {
            $this->markTestSkipped("{$label} has no role evidence.");
        }
    }

    private function open(string $label): void
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;
    }

    /**
     * Whether the fixture is a network (WordPress keeps network data in
     * sitemeta).
     */
    private function isNetwork(): bool
    {
        return $this->db()->getSchemaBuilder()->hasTable('sitemeta');
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = Capsule::connection('wordpress');

        return $connection;
    }

    private function prefix(): string
    {
        return $this->db()->getTablePrefix();
    }

    /**
     * @return array<array-key, mixed>
     */
    private function option(string $name): array
    {
        $value = $this->db()->table('options')->where('option_name', $name)->value('option_value');
        $this->assertIsString($value, "option {$name} exists");
        $data = unserialize($value, ['allowed_classes' => false]);
        $this->assertIsArray($data);

        return $data;
    }

    /**
     * The logins of the network super admins (none outside a network).
     *
     * @return list<string>
     */
    private function superAdmins(): array
    {
        if (! $this->isNetwork()) {
            return [];
        }

        $value = $this->db()->table('sitemeta')->where('meta_key', 'site_admins')->value('meta_value');
        $logins = is_string($value) ? unserialize($value, ['allowed_classes' => false]) : [];

        return is_array($logins) ? array_map('strval', array_values($logins)) : [];
    }

    private function user(string $login): User
    {
        $user = User::query()->where('user_login', $login)->first();
        $this->assertInstanceOf(User::class, $user, "user {$login} exists");

        return $user;
    }

    /**
     * The stored capabilities value and user_level row of a user, with null
     * for a row that does not exist.
     *
     * @return array{capabilities: ?string, level: ?string}
     */
    private function rows(string $login): array
    {
        $id = (int) $this->option('pb_user_ids')[$login];
        $meta = fn (string $key): ?string => ($value = $this->db()->table('usermeta')
            ->where('user_id', $id)->where('meta_key', $this->prefix().$key)->value('meta_value')) === null ? null : (string) $value;

        return ['capabilities' => $meta('capabilities'), 'level' => $meta('user_level')];
    }
}
