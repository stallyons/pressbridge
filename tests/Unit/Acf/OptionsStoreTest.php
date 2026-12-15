<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Acf;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Acf\Acf;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\FieldDefinitions;
use Stallyons\PressBridge\Acf\Store\OptionsStore;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Acf\Value\Row;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Option;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

/**
 * The options value store behind Acf::options(): the post_id prefix rule,
 * value and reference rows, the layout meta name, one query per reader,
 * and the post_ids it refuses.
 */
class OptionsStoreTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();
        Acf::resetTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
        FieldDefinitions::ignoreDatabaseFor((new Post)->getConnectionName());
        Acf::registerFieldGroup(['key' => 'group_opt', 'fields' => [
            ['key' => 'field_opt_text', 'name' => 'text', 'type' => 'text'],
            ['key' => 'field_opt_team', 'name' => 'team', 'type' => 'repeater', 'sub_fields' => [
                ['key' => 'field_opt_team_photo', 'name' => 'photo', 'type' => 'image'],
            ]],
            ['key' => 'field_opt_flex', 'name' => 'flex', 'type' => 'flexible_content', 'layouts' => [
                ['key' => 'layout_opt_a', 'name' => 'a', 'label' => 'A', 'sub_fields' => [
                    ['key' => 'field_opt_flex_a_t', 'name' => 't', 'type' => 'text'],
                ]],
            ]],
        ]]);
    }

    protected function tearDown(): void
    {
        Acf::resetTypes();
        Acf::forgetFieldGroups();
        FieldDefinitions::ignoreDatabaseFor(null);
        Database::reset();
        parent::tearDown();
    }

    private function db(string $name = 'wordpress'): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection($name);

        return $connection;
    }

    /**
     * @param  array<string, string>  $rows
     */
    private function options(array $rows, string $connection = 'wordpress'): void
    {
        foreach ($rows as $name => $value) {
            $this->db($connection)->table('options')->insert(['option_name' => $name, 'option_value' => $value, 'autoload' => 'off']);
        }
    }

    private static function store(string $postId = 'options'): OptionsStore
    {
        return new OptionsStore(new Option, $postId);
    }

    /**
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_prefix_rule(): void
    {
        $this->assertSame('options_', OptionsStore::prefixFor('options'));
        $this->assertSame('options_', OptionsStore::prefixFor('option'));
        $this->assertSame('pbp_custom_', OptionsStore::prefixFor('pbp_custom'));
        $this->assertSame('acme-settings_', OptionsStore::prefixFor('acme-settings'));
    }

    /**
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_reads_and_references(): void
    {
        $this->options([
            'options_t' => 'v', '_options_t' => 'field_t',
            'options_arr' => 'a:1:{i:0;s:1:"5";}',
            'options_plain' => 'p', '_options_plain' => 'not a key',
            'siteurl' => 'https://example.test',
        ]);
        $store = self::store();

        $this->assertSame('v', $store->raw('t'));
        $this->assertSame('field_t', $store->raw('_t'));
        $this->assertSame(['5'], $store->raw('arr'));
        $this->assertNull($store->raw('absent'));
        $this->assertNull($store->raw('_absent'));
        $this->assertSame(['t'], iterator_to_array($store->referenceNames(), false));
        $this->assertSame(5, $store->size());
    }

    /**
     * The layout meta of a flexible field `f` is stored as
     * `{prefix}_f_layout_meta` (`options__f_layout_meta`), not
     * `_{prefix}f_layout_meta` as a reference row would be.
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_layout_meta_name(): void
    {
        $this->options([
            'options__f_layout_meta' => serialize(['disabled' => [1], 'renamed' => []]),
            'pbp_custom__f_layout_meta' => serialize(['disabled' => [0], 'renamed' => []]),
        ]);

        $this->assertSame(['disabled' => [1], 'renamed' => []], self::store()->raw('_f_layout_meta'));
        $this->assertSame(['disabled' => [0], 'renamed' => []], self::store('pbp_custom')->raw('_f_layout_meta'));
    }

    /**
     * LIKE treats `_` as any one character: names that only match that way
     * are not read.
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_like_wildcards_do_not_leak(): void
    {
        $this->options([
            'optionsXt' => 'leak', '_optionsXt' => 'field_leak',
            'XoptionsXt' => 'leak',
            'options_t' => 'v', '_options_t' => 'field_t',
        ]);
        $store = self::store();

        $this->assertNull($store->raw('Xt'));
        $this->assertSame(['t'], iterator_to_array($store->referenceNames(), false));
        $this->assertSame(2, $store->size());
        $this->assertSame('v', $store->raw('t'));
    }

    /**
     * The `_` and `-` a post_id may hold are matched literally in SQL (the
     * LIKE patterns are escaped), so the query can use the option_name
     * index and rows of look-alike post_ids are not loaded.
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_post_id_is_matched_literally_in_sql(): void
    {
        $this->options([
            'a_b_t' => 'v', '_a_b_t' => 'field_t',
            'axb_t' => 'leak', '_axb_t' => 'field_leak',
            'a_bx_t' => 'leak too',
            'xa_b_t' => 'leak', 'a%b_t' => 'leak',
        ]);
        $this->db()->enableQueryLog();

        $store = self::store('a_b');

        $this->assertSame('v', $store->raw('t'));
        $this->assertSame(2, $store->size());
        $log = $this->db()->getQueryLog();
        $this->assertCount(1, $log);
        $this->assertSame(2, substr_count(strtolower($log[0]['query']), "like ? escape '!'"));
        $this->assertSame(['a!_b!_%', '!_a!_b!_%'], $log[0]['bindings']);

        // Every row the query returned is one the store keeps.
        $names = array_column($this->db()->select("select option_name from wp_options where option_name like 'a!_b!_%' escape '!' or option_name like '!_a!_b!_%' escape '!'"), 'option_name');
        $this->assertEqualsCanonicalizing(['a_b_t', '_a_b_t'], $names);
    }

    /**
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_one_query_per_reader(): void
    {
        $this->options(['options_text' => 'PB t', '_options_text' => 'field_opt_text']);
        $acf = Acf::options();
        $this->db()->enableQueryLog();

        $this->assertSame('PB t', $acf->text);
        $this->assertSame('PB t', $acf->raw('text'));
        $this->assertTrue($acf->has('text'));

        $this->assertCount(1, $this->db()->getQueryLog());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function invalidPostIds(): array
    {
        return [
            'empty' => [''],
            'space' => ['a b'],
            'quote' => ["o'k"],
            'percent' => ['opt%'],
            'numeric' => ['12'],
            'term' => ['term_3'],
            'user' => ['user_1'],
            'post' => ['post_9'],
            'comment' => ['comment_4'],
            'taxonomy term' => ['category_5'],
        ];
    }

    /**
     * @group TC-138
     *
     * @dataProvider invalidPostIds
     */
    #[Group('TC-138')]
    #[DataProvider('invalidPostIds')]
    public function test_invalid_post_ids(string $postId): void
    {
        $this->expectException(InvalidArgumentException::class);

        Acf::options($postId);
    }

    /**
     * @group TC-138
     */
    #[Group('TC-138')]
    public function test_numeric_post_ids_point_at_the_model_readers(): void
    {
        try {
            AdvancedCustomFields::forOptions('term_3');
            $this->fail('term_3 was accepted');
        } catch (InvalidArgumentException $e) {
            $this->assertStringContainsString('$term->acf', $e->getMessage());
            $this->assertStringContainsString('$post->acf', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        OptionsStore::prefixFor('a b');
    }

    /**
     * Options values are typed like meta values: a flexible field's hidden
     * row is left out (its layout meta read under the options name), a
     * repeater's images load in one query per type, and the values
     * survive serialize().
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_typed_values_hidden_rows_and_prefetch(): void
    {
        $pdo = $this->db()->getPdo();
        $pdo->exec("INSERT INTO wp_posts (ID, post_type, guid) VALUES (7, 'attachment', 'https://example.test/7.jpg'), (8, 'attachment', 'https://example.test/8.jpg')");
        $rows = [
            'options_flex' => serialize(['a', 'a', 'a']), '_options_flex' => 'field_opt_flex',
            'options__flex_layout_meta' => serialize(['disabled' => [1], 'renamed' => []]),
            'options_flex_0_t' => 'PB a0', '_options_flex_0_t' => 'field_opt_flex_a_t',
            'options_flex_1_t' => 'PB a1', '_options_flex_1_t' => 'field_opt_flex_a_t',
            'options_flex_2_t' => 'PB a2', '_options_flex_2_t' => 'field_opt_flex_a_t',
            'options_team' => '4', '_options_team' => 'field_opt_team',
        ];
        for ($i = 0; $i < 4; $i++) {
            $rows["options_team_{$i}_photo"] = (string) (7 + $i % 2);
            $rows["_options_team_{$i}_photo"] = 'field_opt_team_photo';
        }
        $this->options($rows);
        $acf = Acf::options('option');

        $flex = $acf->flex;
        $this->assertInstanceOf(Collection::class, $flex);
        $this->assertSame([0, 2], $flex->keys()->all());
        $this->assertContainsOnlyInstancesOf(Layout::class, $flex);
        $this->assertSame(['PB a0', 'PB a2'], $flex->pluck('t')->values()->all());

        $this->db()->enableQueryLog();
        $team = $acf->team;

        // attachments, attachment meta: the option rows are loaded already.
        $this->assertCount(2, $this->db()->getQueryLog());
        $this->assertInstanceOf(Collection::class, $team);
        $this->assertCount(4, $team);
        $this->assertInstanceOf(Row::class, $team[3]);
        $this->assertInstanceOf(Image::class, $team[3]->photo);
        $this->assertSame('https://example.test/8.jpg', $team[3]->photo->url);
        $this->assertSame(['flex', 'team'], array_keys($acf->all()));

        $copy = unserialize(serialize($team));
        $this->assertInstanceOf(Collection::class, $copy);
        $this->assertSame('https://example.test/8.jpg', $copy[3]->photo->url);
        $flexCopy = unserialize(serialize($flex));
        $this->assertSame('PB a2', $flexCopy[2]->t);
    }

    /**
     * A named connection reads its own options table and loads the
     * targets from its own table prefix.
     *
     * @group TC-097
     */
    #[Group('TC-097')]
    public function test_named_connection_and_prefix(): void
    {
        Database::connect(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_2_'], 'site2');
        WordPressSchema::create($this->db('site2')->getPdo(), 'wp_2_');
        FieldDefinitions::ignoreDatabaseFor('site2');
        $this->db('site2')->getPdo()->exec("INSERT INTO wp_2_posts (ID, post_type, guid) VALUES (7, 'attachment', 'https://site2.test/7.jpg')");
        $this->options(['options_text' => 'PB main', '_options_text' => 'field_opt_text']);
        $this->options([
            'options_text' => 'PB site2', '_options_text' => 'field_opt_text',
            'options_team' => '1', '_options_team' => 'field_opt_team',
            'options_team_0_photo' => '7', '_options_team_0_photo' => 'field_opt_team_photo',
        ], 'site2');

        $acf = Acf::options('options', 'site2');

        $this->assertSame('site2', $acf->owner()->getConnectionName());
        $this->assertSame('PB site2', $acf->text);
        $team = $acf->team;
        $this->assertInstanceOf(Collection::class, $team);
        $this->assertInstanceOf(Image::class, $team[0]->photo);
        $this->assertSame('https://site2.test/7.jpg', $team[0]->photo->url);
        $this->assertSame('PB main', Acf::options()->text);
    }
}
