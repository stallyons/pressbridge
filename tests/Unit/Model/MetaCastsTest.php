<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Model;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\MissingAttributeException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RequiresPhp;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\Casts\RecordingCast;
use Stallyons\PressBridge\Tests\Support\Enums\ChannelStatus;
use Stallyons\PressBridge\Tests\Support\Models\Channel;
use Stallyons\PressBridge\Tests\Support\Models\CloneCountingChannel;
use Stallyons\PressBridge\Tests\Support\Models\ReadmeProduct;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;
use Throwable;

class MetaCastsTest extends TestCase
{
    private Capsule $capsule;

    /** Raw meta values of post 1, by key. */
    private const RAW = [
        'price' => '9.5',
        'count' => '42',
        'flag' => '1',
        'tags' => '["news","tech"]',
        'list' => '["x","y"]',
        'launch' => '2026-12-08 10:30:00',
        'day' => '2026-12-08',
        'amount' => '3.14159',
        'json_blob' => '{"a":1,"b":[2,3]}',
        'label' => '123',
        'channel_failures' => '10',
        'secret' => 'shh',
        'channel_status' => 'live',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        Post::clearRegisteredPostTypes();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());

        for ($id = 1; $id <= 4; $id++) {
            $this->db()->table('posts')->insert(['ID' => $id, 'post_title' => "Post $id", 'post_type' => 'post']);
        }

        foreach (self::RAW as $key => $value) {
            $this->db()->table('postmeta')->insert(['post_id' => 1, 'meta_key' => $key, 'meta_value' => $value]);
        }

        // Post 2: empty strings. Post 3: no meta. Post 4: stored NULLs.
        foreach (array_keys(self::RAW) as $key) {
            $this->db()->table('postmeta')->insert(['post_id' => 2, 'meta_key' => $key, 'meta_value' => '']);
            $this->db()->table('postmeta')->insert(['post_id' => 4, 'meta_key' => $key, 'meta_value' => null]);
        }

        $this->db()->table('postmeta')->insert([
            ['post_id' => 1, 'meta_key' => 'post_title', 'meta_value' => 'Title from meta'],
            ['post_id' => 1, 'meta_key' => 'headline', 'meta_value' => 'Headline from meta'],
        ]);

        RecordingCast::$calls = [];
    }

    protected function tearDown(): void
    {
        Model::preventAccessingMissingAttributes(false);
        Database::reset();
        parent::tearDown();
    }

    private function db(): Connection
    {
        /** @var Connection $connection */
        $connection = $this->capsule->getConnection('wordpress');

        return $connection;
    }

    private function channel(int $id = 1): Channel
    {
        $channel = Channel::query()->findOrFail($id);
        $this->assertInstanceOf(Channel::class, $channel);

        return $channel;
    }

    /**
     * What Laravel gives for this raw value under this cast on a plain model.
     */
    private function laravel(string $type, mixed $raw): mixed
    {
        $model = new class extends Model
        {
            protected $guarded = [];
        };
        $model->mergeCasts(['value' => $type]);
        $model->setRawAttributes(['value' => $raw]);

        return $model->getAttribute('value');
    }

    private function startCounting(): void
    {
        $this->db()->flushQueryLog();
        $this->db()->enableQueryLog();
    }

    private function queries(): int
    {
        return count($this->db()->getQueryLog());
    }

    /**
     * @param  array<string, string>  $casts
     */
    private function setMetaCasts(Post $post, array $casts): void
    {
        (function () use ($casts): void {
            $this->metaCasts = $casts;
        })->call($post);
    }

    private function assertThrowsWith(string $class, callable $read, string ...$needles): void
    {
        try {
            $read();
        } catch (Throwable $e) {
            $this->assertInstanceOf($class, $e);

            foreach ($needles as $needle) {
                $this->assertStringContainsString($needle, $e->getMessage());
            }

            return;
        }

        $this->fail("Expected $class.");
    }

    /**
     * @group TC-038
     */
    #[Group('TC-038')]
    public function test_meta_casts_and_aliases(): void
    {
        $channel = $this->channel();
        $casts = [
            'price' => 'float',
            'count' => 'int',
            'flag' => 'bool',
            'tags' => 'array',
            'list' => 'collection',
            'launch' => 'datetime',
            'day' => 'date:Y-m-d',
            'amount' => 'decimal:2',
            'json_blob' => 'json',
            'label' => 'string',
        ];

        foreach ($casts as $key => $type) {
            $expected = $this->laravel($type, self::RAW[$key]);
            $actual = $channel->{$key};

            if (is_object($expected)) {
                $this->assertInstanceOf(get_class($expected), $actual, $key);
                $this->assertEquals($expected, $actual, $key);
            } else {
                $this->assertSame($expected, $actual, $key);
            }
        }

        $this->assertSame(9.5, $channel->price);
        $this->assertSame(42, $channel->count);
        $this->assertTrue($channel->flag);
        $this->assertSame(['news', 'tech'], $channel->tags);
        $this->assertEquals(new Collection(['x', 'y']), $channel->list);
        $this->assertInstanceOf(Carbon::class, $channel->launch);
        $this->assertSame('2026-12-08 10:30:00', $channel->launch->format('Y-m-d H:i:s'));
        $this->assertSame('3.14', $channel->amount);
        $this->assertSame(['a' => 1, 'b' => [2, 3]], $channel->json_blob);
        $this->assertSame('123', $channel->label);

        $this->assertSame(9.5, $channel->cost);
        $this->assertSame($channel->price, $channel->cost);
    }

    /**
     * Corcel issue 569: $casts and $aliases on meta keys.
     */
    public function test_corcel_style_casts_and_aliases_on_meta(): void
    {
        $channel = $this->channel();

        $this->assertSame(10, $channel->channel_failures);
        $this->assertSame(10, $channel->failures);
        $this->assertNull($channel->secret);
    }

    public function test_get_meta_resolves_aliases_and_casts(): void
    {
        $channel = $this->channel();

        $this->assertSame(9.5, $channel->getMeta('cost'));
        $this->assertSame(9.5, $channel->getMeta('price'));
        $this->assertSame(10, $channel->getMeta('channel_failures'));
        $this->assertSame(10, $channel->getMeta('failures'));
        $this->assertSame('9.5', $channel->getRawMeta('price'));
        $this->assertNull($channel->getRawMeta('cost'));
    }

    public function test_meta_collection_stays_raw(): void
    {
        $channel = $this->channel();

        $this->assertSame('9.5', $channel->meta->price);
        $this->assertSame('10', $channel->meta->channel_failures);
        $this->assertNull($channel->meta->cost);
    }

    public function test_isset_agrees_with_alias_reads(): void
    {
        $channel = $this->channel();

        $this->assertTrue(isset($channel->cost));
        $this->assertTrue(isset($channel->price));
        $this->assertTrue(isset($channel->failures));
        $this->assertTrue(isset($channel->channel_failures));
        $this->assertFalse(empty($channel->failures));

        $empty = $this->channel(3);

        $this->assertFalse(isset($empty->cost));
        $this->assertFalse(isset($empty->failures));
        $this->assertTrue(empty($empty->cost));
        $this->assertNull($empty->cost);
        $this->assertNull($empty->failures);
    }

    public function test_null_stays_null_for_every_cast(): void
    {
        $keys = ['price', 'count', 'flag', 'tags', 'list', 'launch', 'day', 'amount', 'json_blob', 'label', 'cost', 'channel_failures', 'failures'];

        foreach ([3, 4] as $id) {
            $channel = $this->channel($id);

            foreach ($keys as $key) {
                $this->assertNull($channel->{$key}, "$key on post $id");
                $this->assertNull($channel->getMeta($key), "getMeta($key) on post $id");
            }
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function badCastTypes(): array
    {
        return [
            'unknown' => ['nope'],
            'encrypted' => ['encrypted'],
            'encrypted array' => ['encrypted:array'],
            'hashed' => ['hashed'],
            'missing class' => ['App\\Casts\\Missing'],
        ];
    }

    /**
     * @dataProvider badCastTypes
     */
    #[DataProvider('badCastTypes')]
    public function test_bad_meta_cast_type_throws_on_every_read(string $type): void
    {
        foreach ([1, 3] as $id) {
            $channel = $this->channel($id);
            $this->setMetaCasts($channel, ['x' => $type, 'price' => $type]);

            foreach (['x', 'price', 'cost'] as $key) {
                $needle = $key === 'cost' ? 'price' : $key;
                $this->assertThrowsWith(InvalidArgumentException::class, fn () => $channel->{$key}, $needle, $type);
                $this->assertThrowsWith(InvalidArgumentException::class, fn () => isset($channel->{$key}), $needle, $type);
                $this->assertThrowsWith(InvalidArgumentException::class, fn () => empty($channel->{$key}), $needle, $type);
                $this->assertThrowsWith(InvalidArgumentException::class, fn () => $channel->getMeta($key), $needle, $type);
            }
        }
    }

    public function test_meta_alias_shadowing_a_column_or_alias_throws(): void
    {
        $column = new class extends Post
        {
            /** @var array<string, string> */
            protected static $metaAliases = ['post_title' => 'headline'];
        };
        $alias = new class extends Post
        {
            /** @var array<string, string> */
            protected static $metaAliases = ['title' => 'headline'];
        };
        $empty = new class extends Post
        {
            /** @var array<string, string> */
            protected static $metaAliases = ['kicker' => ''];
        };
        $self = new class extends Post
        {
            /** @var array<string, string> */
            protected static $metaAliases = ['kicker' => 'kicker'];
        };

        foreach ([[$column, 'post_title'], [$alias, 'title'], [$empty, 'kicker'], [$self, 'kicker']] as [$model, $name]) {
            $post = $model->newQuery()->findOrFail(1);

            $this->assertThrowsWith(LogicException::class, fn () => $post->{$name}, $name);
            $this->assertThrowsWith(LogicException::class, fn () => isset($post->{$name}), $name);
            $this->assertThrowsWith(LogicException::class, fn () => $post->getMeta($name), $name);
            $this->assertThrowsWith(LogicException::class, fn () => $post->getMeta('headline'), $name);
        }
    }

    public function test_class_cast_receives_model_key_and_value_once(): void
    {
        $post = (new class extends Post
        {
            /** @var array<string, string> */
            protected $metaCasts = ['price' => RecordingCast::class];
        })->newQuery()->findOrFail(1);

        $this->assertSame(['cast' => '9.5'], $post->price);
        $this->assertCount(1, RecordingCast::$calls);
        [$model, $key, $value, $attributes] = RecordingCast::$calls[0];
        $this->assertSame($post, $model);
        $this->assertSame('price', $key);
        $this->assertSame('9.5', $value);
        $this->assertSame($post->getAttributes(), $attributes);
        $this->assertArrayNotHasKey('price', $post->getAttributes());
    }

    public function test_class_cast_from_corcel_style_casts_runs_once(): void
    {
        $post = (new class extends Post
        {
            /** @var array<string, string> */
            protected $casts = ['price' => RecordingCast::class];

            /** @var array<string, string> */
            protected static $aliases = ['amount_paid' => 'price'];
        })->newQuery()->findOrFail(1);

        $this->assertSame(['cast' => '9.5'], $post->price);
        $this->assertCount(1, RecordingCast::$calls);
        $this->assertSame($post, RecordingCast::$calls[0][0]);

        $this->assertSame(['cast' => '9.5'], $post->amount_paid);
        $this->assertCount(2, RecordingCast::$calls);
        $this->assertSame('price', RecordingCast::$calls[1][1]);
    }

    /**
     * @requires PHP >= 8.1.0
     */
    #[RequiresPhp('>= 8.1.0')]
    public function test_backed_enum_cast(): void
    {
        $post = (new class extends Post
        {
            /** @var array<string, string> */
            protected $metaCasts = ['channel_status' => ChannelStatus::class];
        })->newQuery()->findOrFail(1);

        $this->assertSame(ChannelStatus::Live, $post->channel_status);
        $this->assertSame(ChannelStatus::Live, $post->getMeta('channel_status'));
        $this->assertSame('live', $post->meta->channel_status);
    }

    public function test_columns_are_never_redirected_to_meta(): void
    {
        $model = new class extends Post
        {
            /** @var array<string, string> */
            protected $casts = ['post_title' => 'string'];

            /** @var array<string, string> */
            protected static $aliases = ['headline' => 'post_title'];
        };

        $post = $model->newQuery()->select('ID')->firstOrFail();
        $this->startCounting();

        $this->assertNull($post->post_title);
        $this->assertNull($post->headline);
        $this->assertFalse(isset($post->post_title));
        $this->assertFalse(isset($post->headline));
        $this->assertSame(0, $this->queries());
        $this->assertFalse($post->relationLoaded('meta'));

        $plain = Post::query()->select('ID')->firstOrFail();
        $this->startCounting();
        $this->assertNull($plain->post_title);
        $this->assertNull($plain->post_content);
        $this->assertSame(0, $this->queries());
    }

    public function test_empty_string_casts_like_laravel(): void
    {
        $channel = $this->channel(2);

        foreach (['count' => 'int', 'price' => 'float', 'flag' => 'bool', 'label' => 'string'] as $key => $type) {
            $this->assertSame($this->laravel($type, ''), $channel->{$key}, $key);
        }

        // Laravel 10 and later throw on '' under a decimal cast (Laravel 9 gives '0.00'): the meta read does the same.
        try {
            $expected = $this->laravel('decimal:2', '');
        } catch (Throwable $e) {
            $expected = $e;
        }

        try {
            $actual = $channel->amount;
        } catch (Throwable $e) {
            $actual = $e;
        }

        $this->assertSame(is_object($expected) ? get_class($expected) : $expected, is_object($actual) ? get_class($actual) : $actual);

        $this->assertSame(0, $channel->count);
        $this->assertSame(0.0, $channel->price);
        $this->assertFalse($channel->flag);
        $this->assertSame(0, $channel->channel_failures);
    }

    public function test_serialized_arrays_with_array_casts(): void
    {
        $this->db()->table('postmeta')->where('post_id', 1)->whereIn('meta_key', ['tags', 'list', 'json_blob'])->delete();
        $this->db()->table('postmeta')->insert([
            ['post_id' => 1, 'meta_key' => 'tags', 'meta_value' => serialize(['news', 'tech'])],
            ['post_id' => 1, 'meta_key' => 'list', 'meta_value' => serialize(['a' => 1.0, 'b' => ['c' => 'd']])],
            ['post_id' => 1, 'meta_key' => 'json_blob', 'meta_value' => serialize(['k' => 'v'])],
        ]);

        $channel = $this->channel();

        $this->assertSame(['news', 'tech'], $channel->tags);
        $this->assertInstanceOf(Collection::class, $channel->list);
        $this->assertSame(['a' => 1.0, 'b' => ['c' => 'd']], $channel->list->all());
        $this->assertSame(['k' => 'v'], $channel->json_blob);
        $this->assertSame(['news', 'tech'], $channel->getMeta('tags'));
    }

    public function test_casts_do_not_leak_between_reads(): void
    {
        $channel = $this->channel();
        $attributes = $channel->getAttributes();
        $casts = $channel->getCasts();

        $this->assertSame(9.5, $channel->price);
        $this->assertSame(42, $channel->count);
        $this->assertSame(10, $channel->failures);
        $this->assertSame(9.5, $channel->cost);
        $this->assertSame('123', $channel->label);
        $this->assertSame(9.5, $channel->price);

        $this->assertSame($attributes, $channel->getAttributes());
        $this->assertSame($casts, $channel->getCasts());
        $this->assertFalse($channel->isDirty());
        $this->assertArrayNotHasKey('price', $channel->getCasts());

        $other = $this->channel();
        $this->assertSame(42, $other->count);
        $this->assertSame($casts, $other->getCasts());
    }

    public function test_casts_and_aliases_work_with_partial_meta(): void
    {
        $this->startCounting();
        $channel = Channel::withMeta(['price'])->findOrFail(1);
        $this->assertInstanceOf(Channel::class, $channel);
        $this->assertSame(2, $this->queries());

        $this->assertSame(9.5, $channel->price);
        $this->assertSame(9.5, $channel->cost);
        $this->assertSame(9.5, $channel->getMeta('cost'));
        $this->assertSame(2, $this->queries());

        $other = Channel::withMeta(['count'])->findOrFail(1);
        $this->assertInstanceOf(Channel::class, $other);
        $this->assertSame(4, $this->queries());
        $this->assertSame(9.5, $other->cost);
        $this->assertSame(5, $this->queries());
        $this->assertSame(10, $other->failures);
        $this->assertSame(42, $other->count);
        $this->assertSame(5, $this->queries());
    }

    public function test_strict_mode_throws_for_every_kind_of_missing_meta_key(): void
    {
        if (! method_exists(Model::class, 'preventAccessingMissingAttributes')
            || ! method_exists(Model::class, 'throwMissingAttributeExceptionIfApplicable')) {
            $this->markTestSkipped('Strict attribute mode needs illuminate/database 9.35 or later.');
        }

        Model::preventAccessingMissingAttributes(true);
        $empty = $this->channel(3);
        $full = $this->channel();

        // A plain key, a $metaAliases name, a $metaCasts key, an $aliases-to-meta name and a meta-eligible $casts key.
        foreach (['nothing_here', 'cost', 'price', 'failures', 'channel_failures'] as $key) {
            $this->assertThrowsWith(MissingAttributeException::class, fn () => $empty->{$key}, $key);
            $this->assertFalse(isset($empty->{$key}), $key);
        }

        $this->assertSame(9.5, $full->cost);
        $this->assertSame(9.5, $full->price);
        $this->assertSame(10, $full->failures);
        $this->assertSame(10, $full->channel_failures);
    }

    public function test_the_alias_cast_wins_over_the_target_cast(): void
    {
        $post = (new class extends Post
        {
            /** @var array<string, string> */
            protected $metaCasts = ['price' => 'float', 'cost' => 'string', 'failures' => 'float'];

            /** @var array<string, string> */
            protected static $metaAliases = ['cost' => 'price'];

            /** @var array<string, string> */
            protected $casts = ['channel_failures' => 'int'];

            /** @var array<string, string> */
            protected static $aliases = ['failures' => 'channel_failures'];
        })->newQuery()->findOrFail(1);

        $this->assertSame('9.5', $post->cost);
        $this->assertSame('9.5', $post->getMeta('cost'));
        $this->assertSame(9.5, $post->price);
        $this->assertSame(10.0, $post->failures);
        $this->assertSame(10.0, $post->getMeta('failures'));
        $this->assertSame(10, $post->channel_failures);
    }

    public function test_the_readme_example_works_as_written(): void
    {
        foreach (['price' => '9.5', 'stock' => '7', 'featured' => '1', 'sizes' => serialize(['S', 'M']), 'launch' => '2026-12-08 10:30:00', 'stock_status' => 'live', 'failures' => '3'] as $key => $value) {
            $this->db()->table('postmeta')->insert(['post_id' => 5, 'meta_key' => $key, 'meta_value' => $value]);
        }

        $this->db()->table('posts')->insert(['ID' => 5, 'post_title' => 'Product', 'post_type' => 'post', 'post_status' => 'publish']);
        $product = ReadmeProduct::query()->findOrFail(5);
        $this->assertInstanceOf(ReadmeProduct::class, $product);

        $this->assertSame(9.5, $product->price);
        $this->assertSame(9.5, $product->cost);
        $this->assertSame(9.5, $product->getMeta('cost'));
        $this->assertSame('9.5', $product->getRawMeta('price'));
        $this->assertSame('9.5', $product->meta->price);
        $this->assertSame(7, $product->stock);
        $this->assertTrue($product->featured);
        $this->assertSame(['S', 'M'], $product->sizes);
        $this->assertInstanceOf(Carbon::class, $product->launch);
        $this->assertSame('publish', $product->status);

        if (PHP_VERSION_ID >= 80100) {
            $this->assertSame(ChannelStatus::Live, $product->stock_status);
        }

        // A $metaCasts entry named like an attribute alias only applies through getMeta().
        $this->db()->table('postmeta')->insert(['post_id' => 5, 'meta_key' => 'status', 'meta_value' => '5']);
        $shadowed = (new class extends Post
        {
            /** @var array<string, string> */
            protected $metaCasts = ['status' => 'int'];
        })->newQuery()->findOrFail(5);
        $this->assertSame('publish', $shadowed->status);
        $this->assertSame(5, $shadowed->getMeta('status'));

        // The Corcel-style example: $casts and $aliases on a meta key.
        $corcel = (new class extends Post
        {
            /** @var array<string, string> */
            protected $casts = ['failures' => 'int'];

            /** @var array<string, string> */
            protected static $aliases = ['fail_count' => 'failures'];
        })->newQuery()->findOrFail(5);
        $this->assertSame(3, $corcel->failures);
        $this->assertSame(3, $corcel->fail_count);
    }

    /**
     * @return array<string, string>
     */
    private static function dateCastTypes(): array
    {
        return [
            'd_date' => 'date',
            'd_datetime' => 'datetime',
            'd_date_format' => 'date:Y-m-d',
            'd_datetime_format' => 'datetime:Y-m-d H:i',
            'd_immutable_date' => 'immutable_date',
            'd_immutable_datetime' => 'immutable_datetime',
            'd_immutable_date_format' => 'immutable_date:Y-m-d',
            'd_immutable_datetime_format' => 'immutable_datetime:Y-m-d H:i',
            'd_timestamp' => 'timestamp',
        ];
    }

    private function postWithMetaCasts(int $id, array $casts): Post
    {
        $post = Post::query()->findOrFail($id);
        $this->setMetaCasts($post, $casts);

        return $post;
    }

    public function test_empty_dates_read_as_null(): void
    {
        foreach (array_keys(self::dateCastTypes()) as $key) {
            $this->db()->table('postmeta')->insert(['post_id' => 2, 'meta_key' => $key, 'meta_value' => '']);
            $this->db()->table('postmeta')->insert(['post_id' => 1, 'meta_key' => $key, 'meta_value' => '2026-12-08 10:30:00']);
        }

        $empty = $this->postWithMetaCasts(2, self::dateCastTypes());
        $full = $this->postWithMetaCasts(1, self::dateCastTypes());

        foreach (self::dateCastTypes() as $key => $type) {
            $this->assertNull($empty->{$key}, $type);
            $this->assertNull($empty->getMeta($key), $type);
            $this->assertFalse(isset($empty->{$key}), $type);
            $this->assertSame('', $empty->getRawMeta($key), $type);
            $this->assertNotNull($full->{$key}, $type);
        }

        // Channel's own date casts too.
        $this->assertNull($this->channel(2)->launch);
        $this->assertNull($this->channel(2)->day);
    }

    /**
     * @requires PHP >= 8.1.0
     */
    #[RequiresPhp('>= 8.1.0')]
    public function test_empty_enum_reads_as_null(): void
    {
        $empty = $this->postWithMetaCasts(2, ['channel_status' => ChannelStatus::class]);

        $this->assertNull($empty->channel_status);
        $this->assertNull($empty->getMeta('channel_status'));
        $this->assertFalse(isset($empty->channel_status));
        $this->assertSame(ChannelStatus::Live, $this->postWithMetaCasts(1, ['channel_status' => ChannelStatus::class])->channel_status);
    }

    public function test_empty_dates_count_as_missing_in_strict_mode(): void
    {
        if (! method_exists(Model::class, 'throwMissingAttributeExceptionIfApplicable')) {
            $this->markTestSkipped('Strict attribute mode needs illuminate/database 9.35 or later.');
        }

        Model::preventAccessingMissingAttributes(true);
        $channel = $this->channel(2);

        $this->assertThrowsWith(MissingAttributeException::class, fn () => $channel->launch, 'launch');
        $this->assertFalse(isset($channel->launch));
        $this->assertSame(0, $channel->count);
    }

    /**
     * @param  mixed  $query
     * @return list<int>
     */
    private function ids($query): array
    {
        return array_values(array_map('intval', $query->orderBy('ID')->pluck('ID')->all()));
    }

    public function test_meta_aliases_work_in_meta_query_scopes(): void
    {
        $this->assertSame([1], $this->ids(Channel::hasMeta('cost', '9.5')));
        $this->assertSame([1], $this->ids(Channel::hasMeta(['cost' => '9.5'])));
        $this->assertSame([1, 2, 4], $this->ids(Channel::hasMeta(['cost'])));
        $this->assertSame([1], $this->ids(Channel::hasMeta('cost', 5, '>', 'NUMERIC')));
        $this->assertSame([3], $this->ids(Channel::doesntHaveMeta('cost')));
        $this->assertSame([3], $this->ids(Channel::doesntHaveMeta(['cost'])));

        $order = Channel::query()->orderByMeta('cost', 'desc', 'NUMERIC');
        $this->assertContains('price', $order->getBindings());
        $this->assertNotContains('cost', $order->getBindings());
        $this->assertSame(1, (int) $order->firstOrFail()->ID);

        // LIKE keys may be patterns: they are left alone.
        $this->assertSame([], $this->ids(Channel::hasMetaLike('cost', '9%')));
        $this->assertSame([1], $this->ids(Channel::hasMetaLike('pri%', '9%')));
    }

    public function test_with_meta_resolves_meta_aliases(): void
    {
        $this->startCounting();
        $channel = Channel::withMeta(['cost'])->findOrFail(1);
        $this->assertInstanceOf(Channel::class, $channel);
        $this->assertSame(2, $this->queries());
        $this->assertSame(['price'], $channel->meta->loadedKeys());

        $this->assertSame(9.5, $channel->cost);
        $this->assertSame(9.5, $channel->price);
        $this->assertSame(2, $this->queries());

        $both = Channel::withMeta(['cost', 'price', 'count'])->findOrFail(1);
        $this->assertSame(['price', 'count'], $both->meta->loadedKeys());
    }

    public function test_meta_reads_do_cast_work_only_when_a_cast_applies(): void
    {
        $this->db()->table('postmeta')->insert(['post_id' => 1, 'meta_key' => 'subtitle', 'meta_value' => 'Hello']);
        $channel = CloneCountingChannel::query()->with('meta')->findOrFail(1);
        $this->assertInstanceOf(CloneCountingChannel::class, $channel);

        // Warm up: the first read of each cast type may check it once.
        foreach (['subtitle', 'price', 'cost', 'channel_failures', 'failures', 'missing'] as $key) {
            $channel->{$key};
        }

        $clones = function (string $key) use ($channel): int {
            CloneCountingChannel::$clones = 0;
            $channel->{$key};
            $channel->getMeta($key);

            return CloneCountingChannel::$clones;
        };

        $this->assertSame(0, $clones('subtitle'));
        $this->assertSame(0, $clones('missing'));
        $this->assertSame(2, $clones('price'));
        $this->assertSame(2, $clones('cost'));
        $this->assertSame(2, $clones('channel_failures'));
        $this->assertSame(2, $clones('failures'));

        // A $metaCasts change on the instance applies to the next read.
        $this->setMetaCasts($channel, ['price' => 'string']);
        $this->assertSame('9.5', $channel->price);
        $this->setMetaCasts($channel, ['price' => 'nope']);
        $this->assertThrowsWith(InvalidArgumentException::class, fn () => $channel->price, 'price', 'nope');
    }
}
