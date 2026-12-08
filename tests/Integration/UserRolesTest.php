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

/**
 * Roles and capabilities as WordPress answered and stored them. The seed
 * records what user_can() says in the option pb_cap_evidence
 * ([login => [capability => bool]]) and the ids of the users it added in
 * pb_user_ids. The pbassign and pbremove users were changed through
 * WordPress; their twins start from the same rows and are changed here.
 */
class UserRolesTest extends IntegrationTestCase
{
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
     * @dataProvider labels
     */
    #[DataProvider('labels')]
    public function test_capabilities_match_wordpress(string $label): void
    {
        if (! $this->connect($label)) {
            return;
        }

        $evidence = $this->option('pb_cap_evidence');
        $this->assertNotSame([], $evidence, "{$label}: capabilities were recorded");

        $superAdmins = $this->superAdmins();

        foreach ($evidence as $login => $answers) {
            // WordPress answers yes to every capability for a network super admin; that needs WordPress itself.
            if (in_array((string) $login, $superAdmins, true)) {
                continue;
            }

            $user = $this->user((string) $login);

            foreach ($answers as $capability => $expected) {
                $this->assertSame($expected, $user->hasCapability((string) $capability), "{$label}: {$login} {$capability}");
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
        if (! $this->connect($label)) {
            return;
        }

        $this->db()->beginTransaction();
        $this->user('pbassign_twin')->assignRole('author');

        $this->assertSame($this->rows('pbassign'), $this->rows('pbassign_twin'), $label);
        $this->assertSame('2', $this->rows('pbassign_twin')['level'], "{$label}: user_level");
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
        if (! $this->connect($label)) {
            return;
        }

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
    public function test_role_scope_matches_sql(string $label): void
    {
        if (! $this->connect($label)) {
            return;
        }

        $key = $this->prefix().'capabilities';
        $expected = $this->db()->table('usermeta')
            ->join('users', 'users.ID', '=', 'usermeta.user_id')
            ->where('usermeta.meta_key', $key)
            ->whereRaw($this->db()->getQueryGrammar()->wrap('usermeta.meta_value').' LIKE BINARY ?', ['%s:6:"editor";b:1;%'])
            ->pluck('users.user_login')
            ->map(static fn ($login): string => (string) $login)
            ->sort()
            ->values()
            ->all();

        $actual = User::role('editor')->pluck('user_login')->map(static fn ($login): string => (string) $login)->sort()->values()->all();

        $this->assertNotSame([], $expected, "{$label}: editors exist");
        $this->assertSame($expected, $actual, $label);
    }

    /**
     * Connects to the fixture; false (the test is skipped) when it has no
     * role evidence.
     */
    private function connect(string $label): bool
    {
        $fixture = $this->fixture($label);
        Post::clearRegisteredPostTypes();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        $this->connected = true;

        if ($this->db()->table('options')->where('option_name', 'pb_cap_evidence')->doesntExist()) {
            $this->markTestSkipped("{$label} has no role evidence.");
        }

        return true;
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
        if (! $this->db()->getSchemaBuilder()->hasTable('sitemeta')) {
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
