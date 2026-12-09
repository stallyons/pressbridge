<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Config\Repository;
use Illuminate\Container\Container;
use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Hashing\HashFormat;
use Stallyons\PressBridge\Model\User;
use Stallyons\PressBridge\Tests\Support\Models\ProbedApplicationPasswordUser;

/**
 * Recording application password use on a real fixture (6.8, editor1's
 * item). Every test runs in a transaction that is rolled back.
 *
 * @group TC-076
 */
#[Group('TC-076')]
class ApplicationPasswordWriteTest extends IntegrationTestCase
{
    private const KEY = '_application_passwords';

    protected function setUp(): void
    {
        parent::setUp();

        $fixture = $this->fixture('6.8');
        HashFormat::flush();
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        Capsule::connection('wordpress')->beginTransaction();
        Container::getInstance()->instance('config', new Repository([
            'pressbridge' => ['auth' => ['application_passwords' => ['update_last_used' => true]]],
        ]));
    }

    protected function tearDown(): void
    {
        if (Capsule::connection('wordpress')->transactionLevel() > 0) {
            Capsule::connection('wordpress')->rollBack();
        }

        $container = Container::getInstance();

        if ($container->bound('config')) {
            $container->forgetInstance('config');
            unset($container['config']);
        }

        HashFormat::flush();
        Database::reset();
        parent::tearDown();
    }

    private function editorId(): int
    {
        return (int) Capsule::connection('wordpress')->table('users')->where('user_login', 'editor1')->value('ID');
    }

    private function storedValue(int $userId): string
    {
        return (string) Capsule::connection('wordpress')->table('usermeta')
            ->where('user_id', $userId)->where('meta_key', self::KEY)
            ->orderBy('umeta_id')->value('meta_value');
    }

    public function test_recording_writes_last_used_and_last_ip(): void
    {
        $id = $this->editorId();

        $this->assertNotNull(User::findOrFail($id)->checkApplicationPassword('PBfi xtur eApp Pass word 0001', '203.0.113.9'));

        $items = unserialize($this->storedValue($id));
        $this->assertIsArray($items);
        $this->assertSame('203.0.113.9', $items[0]['last_ip']);
        $this->assertEqualsWithDelta(time(), $items[0]['last_used'], 5);
    }

    public function test_a_change_in_case_only_is_not_overwritten(): void
    {
        $id = $this->editorId();
        $original = $this->storedValue($id);
        $items = unserialize($original);
        $this->assertIsArray($items);
        $name = (string) $items[0]['name'];
        $items[0]['name'] = strtolower($name) === $name ? strtoupper($name) : strtolower($name);
        $changed = serialize($items);
        $this->assertNotSame($original, $changed);
        $this->assertSame(strtolower($original), strtolower($changed));

        $user = ProbedApplicationPasswordUser::findOrFail($id);
        $user->change = static function () use ($id, $changed): void {
            Capsule::connection('wordpress')->table('usermeta')
                ->where('user_id', $id)->where('meta_key', self::KEY)
                ->update(['meta_value' => $changed]);
        };

        $matched = $user->checkApplicationPassword('PBfixtureAppPassword0001', '203.0.113.9');

        $this->assertSame('0b1c5e2a-7f3d-4c1e-9a2b-5d6e7f8a9b0c', $matched['uuid'] ?? null);
        $this->assertSame(1, $user->writes);
        $this->assertSame($changed, $this->storedValue($id));
    }
}
