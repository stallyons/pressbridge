<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Integration;

use Illuminate\Database\Capsule\Manager as Capsule;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Option;

class OptionTest extends IntegrationTestCase
{
    /**
     * @return array<string, array{string}>
     */
    public static function labels(): array
    {
        return AllFixturesTest::labels();
    }

    private bool $connected = false;

    private function connectTo(string $label): void
    {
        $fixture = $this->fixture($label);
        Database::reset();
        Database::connect($this->connectionParams($fixture));
        Capsule::connection('wordpress')->beginTransaction();
        $this->connected = true;
    }

    protected function tearDown(): void
    {
        if ($this->connected && Capsule::connection('wordpress')->transactionLevel() > 0) {
            Capsule::connection('wordpress')->rollBack();
        }

        Database::reset();
        parent::tearDown();
    }

    /**
     * @group TC-086
     *
     * @dataProvider labels
     */
    #[Group('TC-086')]
    #[DataProvider('labels')]
    public function test_reads_seeded_options(string $label): void
    {
        $fixture = $this->fixture($label);
        $this->connectTo($label);

        $stmt = $fixture->pdo()->query('SELECT option_value FROM `'.$fixture->prefix().'options` WHERE option_name = \'siteurl\'');
        $this->assertNotFalse($stmt);

        $this->assertSame($stmt->fetchColumn(), Option::get('siteurl'));
        $this->assertSame('pb option value', Option::get('pb_scalar_option'));
        $this->assertSame(['enabled' => true, 'items' => ['one', 'two'], 'count' => 3], Option::get('pb_array_option'));

        $both = Option::asArray(['pb_scalar_option', 'pb_array_option']);
        $this->assertEqualsCanonicalizing(['pb_scalar_option', 'pb_array_option'], array_keys($both));
        $this->assertSame('pb option value', $both['pb_scalar_option']);
        $this->assertSame(['enabled' => true, 'items' => ['one', 'two'], 'count' => 3], $both['pb_array_option']);
    }

    /**
     * @group TC-086
     */
    #[Group('TC-086')]
    public function test_add_array_reads_back_and_rolls_back(): void
    {
        $this->connectTo('7.1');

        Option::add('pb_added_option', ['a' => [1, 2]]);

        $this->assertSame(['a' => [1, 2]], Option::get('pb_added_option'));
        $this->assertSame(serialize(['a' => [1, 2]]), Capsule::connection('wordpress')->table('options')->where('option_name', 'pb_added_option')->value('option_value'));

        Capsule::connection('wordpress')->rollBack();

        $this->assertNull(Option::get('pb_added_option'));
    }
}
