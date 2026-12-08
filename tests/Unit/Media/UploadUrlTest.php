<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Media;

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Database;
use Stallyons\PressBridge\Media\UploadUrl;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Support\WordPressSchema;
use Stallyons\PressBridge\Tests\TestCase;

class UploadUrlTest extends TestCase
{
    private Capsule $capsule;

    protected function setUp(): void
    {
        parent::setUp();

        UploadUrl::reset();
        Database::reset();
        $this->capsule = Database::connect(['driver' => 'sqlite', 'database' => ':memory:']);
        WordPressSchema::create($this->db()->getPdo());
    }

    protected function tearDown(): void
    {
        UploadUrl::reset();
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
     * @param  array<string, string>  $options
     */
    private function options(array $options, string $connection = 'wordpress'): void
    {
        foreach ($options as $name => $value) {
            $this->db($connection)->table('options')->insert(['option_name' => $name, 'option_value' => $value]);
        }
    }

    private function model(string $connection = 'wordpress'): Post
    {
        return (new Post)->setConnection($connection);
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_default_base_from_siteurl(): void
    {
        $this->options(['siteurl' => 'http://example.test', 'upload_path' => '', 'upload_url_path' => '']);

        $this->assertSame('http://example.test/wp-content/uploads/2024/05/a.jpg', UploadUrl::for($this->model(), '2024/05/a.jpg'));
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_upload_url_path_wins(): void
    {
        $this->options(['siteurl' => 'http://example.test', 'upload_path' => 'files', 'upload_url_path' => 'https://cdn.example/media']);

        $this->assertSame('https://cdn.example/media/a.jpg', UploadUrl::for($this->model(), 'a.jpg'));
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_relative_upload_path(): void
    {
        $this->options(['siteurl' => 'http://example.test', 'upload_path' => 'files']);

        $this->assertSame('http://example.test/files/a.jpg', UploadUrl::for($this->model(), 'a.jpg'));
    }

    /**
     * @group TC-041
     *
     * @dataProvider ignoredUploadPaths
     */
    #[Group('TC-041')]
    #[DataProvider('ignoredUploadPaths')]
    public function test_ignored_upload_paths_give_the_default(string $path): void
    {
        $this->options(['siteurl' => 'http://example.test', 'upload_path' => $path]);

        $this->assertSame('http://example.test/wp-content/uploads/a.jpg', UploadUrl::for($this->model(), 'a.jpg'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function ignoredUploadPaths(): array
    {
        return [
            'default folder' => ['wp-content/uploads'],
            'absolute unix' => ['/var/www/up'],
            'windows drive' => ['C:\\up'],
        ];
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_override_skips_options_query(): void
    {
        UploadUrl::override('https://cdn.example');
        $this->db()->enableQueryLog();

        $this->assertSame('https://cdn.example/a.jpg', UploadUrl::for($this->model(), 'a.jpg'));
        $this->assertCount(0, $this->db()->getQueryLog());
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_per_connection_override_beats_global(): void
    {
        UploadUrl::override('https://global.example');
        UploadUrl::override('https://shop.example', 'shop');

        $this->assertSame('https://shop.example', UploadUrl::base($this->model('shop')));
        $this->assertSame('https://global.example', UploadUrl::base($this->model()));
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_absolute_file_unchanged(): void
    {
        UploadUrl::override('https://cdn.example');

        $this->assertSame('https://s3.test/b/a.jpg', UploadUrl::for($this->model(), 'https://s3.test/b/a.jpg'));
        $this->assertSame('HTTP://s3.test/a.jpg', UploadUrl::for($this->model(), 'HTTP://s3.test/a.jpg'));
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_missing_siteurl_gives_relative_base(): void
    {
        $this->assertSame('/wp-content/uploads', UploadUrl::base($this->model()));
        $this->assertSame('/wp-content/uploads/a.jpg', UploadUrl::for($this->model(), 'a.jpg'));
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_options_are_queried_once_per_connection(): void
    {
        $this->options(['siteurl' => 'http://example.test']);
        $this->db()->enableQueryLog();

        UploadUrl::for($this->model(), 'a.jpg');
        UploadUrl::for($this->model(), 'b.jpg');
        $this->assertCount(1, $this->db()->getQueryLog());

        UploadUrl::flush();
        UploadUrl::for($this->model(), 'c.jpg');
        $this->assertCount(2, $this->db()->getQueryLog());
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_slashes_are_joined_once(): void
    {
        $this->options(['siteurl' => 'http://example.test//']);
        $this->assertSame('http://example.test/wp-content/uploads/a.jpg', UploadUrl::for($this->model(), '/a.jpg'));

        UploadUrl::flush();
        $this->db()->table('options')->truncate();
        $this->options(['siteurl' => 'http://example.test', 'upload_url_path' => 'https://cdn.example/media/']);
        $this->assertSame('https://cdn.example/media/a.jpg', UploadUrl::for($this->model(), '/a.jpg'));
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_bases_are_per_connection(): void
    {
        $this->capsule->addConnection(['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => 'wp_'], 'shop');
        WordPressSchema::create($this->db('shop')->getPdo());
        $this->options(['siteurl' => 'http://one.test']);
        $this->options(['siteurl' => 'http://two.test'], 'shop');

        $this->assertSame('http://one.test/wp-content/uploads', UploadUrl::base($this->model()));
        $this->assertSame('http://two.test/wp-content/uploads', UploadUrl::base($this->model('shop')));

        UploadUrl::override('https://cdn.shop', 'shop');
        $this->assertSame('https://cdn.shop', UploadUrl::base($this->model('shop')));
        $this->assertSame('http://one.test/wp-content/uploads', UploadUrl::base($this->model()));
    }

    /**
     * @group TC-041
     */
    #[Group('TC-041')]
    public function test_bases_follow_the_model_table_prefix(): void
    {
        WordPressSchema::create($this->db()->getPdo(), 'wp_2_');
        $this->options(['siteurl' => 'http://one.test']);
        $this->db()->statement("INSERT INTO wp_2_options (option_name, option_value) VALUES ('siteurl', 'http://two.test')");

        $this->assertSame('http://one.test/wp-content/uploads', UploadUrl::base($this->model()));
        $this->assertSame('http://two.test/wp-content/uploads', UploadUrl::base($this->model()->setTablePrefix('wp_2_')));
        $this->assertSame('http://one.test/wp-content/uploads', UploadUrl::base($this->model()->setTablePrefix('wp_')));
    }

    public function test_reset_clears_overrides_and_options(): void
    {
        $this->options(['siteurl' => 'http://example.test']);
        UploadUrl::for($this->model(), 'a.jpg');
        UploadUrl::override('https://global.example');
        UploadUrl::override('https://wordpress.example', 'wordpress');

        UploadUrl::reset();
        $this->db()->enableQueryLog();

        $this->assertSame('http://example.test/wp-content/uploads', UploadUrl::base($this->model()));
        $this->assertCount(1, $this->db()->getQueryLog());

        UploadUrl::override('https://wordpress.example', 'wordpress');
        UploadUrl::reset();
        $this->assertSame('http://example.test/wp-content/uploads', UploadUrl::base($this->model()));
    }
}
