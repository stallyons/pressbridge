<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Unit\Compat;

use Composer\InstalledVersions;
use Corcel\Corcel;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Stallyons\PressBridge\Acf\AdvancedCustomFields;
use Stallyons\PressBridge\Acf\Exception\MissingFieldNameException;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Gallery;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Compat\CorcelAliases;
use Stallyons\PressBridge\Concerns\AdvancedCustomFields as AdvancedCustomFieldsConcern;
use Stallyons\PressBridge\Concerns\Aliases;
use Stallyons\PressBridge\Concerns\MetaFields;
use Stallyons\PressBridge\Concerns\OrderScopes;
use Stallyons\PressBridge\Concerns\Shortcodes;
use Stallyons\PressBridge\Laravel\Auth\AuthUserProvider;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\Meta\MetaCollection;
use Stallyons\PressBridge\Model\Meta\PostMeta;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\PressBridge;
use Stallyons\PressBridge\Tests\TestCase;
use Stallyons\PressBridge\Tests\Unit\Compat\Fixtures\LegacyMetaModel;
use Stallyons\PressBridge\Tests\Unit\Compat\Fixtures\LegacyPost;
use Stallyons\PressBridge\Tests\Unit\Compat\Fixtures\LegacyTraitMetaModel;
use Stallyons\PressBridge\WooCommerce\Model\Order;

class CorcelAliasesTest extends TestCase
{
    protected function tearDown(): void
    {
        CorcelAliases::detectUsing(null);
        parent::tearDown();
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function mappedClasses(): array
    {
        return [
            'helper' => ['Corcel\\Corcel', PressBridge::class],
            'service provider' => ['Corcel\\Laravel\\CorcelServiceProvider', PressBridgeServiceProvider::class],
            'meta collection' => ['Corcel\\Model\\Collection\\MetaCollection', MetaCollection::class],
            'aliases concern' => ['Corcel\\Concerns\\Aliases', Aliases::class],
            'meta concern' => ['Corcel\\Concerns\\MetaFields', MetaFields::class],
            'order concern' => ['Corcel\\Concerns\\OrderScopes', OrderScopes::class],
            'shortcodes concern' => ['Corcel\\Concerns\\Shortcodes', Shortcodes::class],
            'legacy aliases trait' => ['Corcel\\Traits\\AliasesTrait', Aliases::class],
            'legacy meta trait' => ['Corcel\\Traits\\HasMetaFields', MetaFields::class],
            'legacy order trait' => ['Corcel\\Traits\\OrderedTrait', OrderScopes::class],
            'legacy shortcodes trait' => ['Corcel\\Traits\\ShortcodesTrait', Shortcodes::class],
            'model by prefix' => ['Corcel\\Model\\Post', Post::class],
            'meta by prefix' => ['Corcel\\Model\\Meta\\PostMeta', PostMeta::class],
            'auth by prefix' => ['Corcel\\Laravel\\Auth\\AuthUserProvider', AuthUserProvider::class],
            'woocommerce by prefix' => ['Corcel\\WooCommerce\\Model\\Order', Order::class],
            'acf concern' => ['Corcel\\Concerns\\AdvancedCustomFields', AdvancedCustomFieldsConcern::class],
            'legacy acf trait' => ['Corcel\\Traits\\HasAcfFields', AdvancedCustomFieldsConcern::class],
            'acf reader by prefix' => ['Corcel\\Acf\\AdvancedCustomFields', AdvancedCustomFields::class],
            'acf image field' => ['Corcel\\Acf\\Field\\Image', Image::class],
            'acf file field' => ['Corcel\\Acf\\Field\\File', File::class],
            'acf gallery field' => ['Corcel\\Acf\\Field\\Gallery', Gallery::class],
            'acf missing field name exception' => ['Corcel\\Acf\\Exception\\MissingFieldNameException', MissingFieldNameException::class],
            'leading backslash' => ['\\Corcel\\Model\\Post', Post::class],
        ];
    }

    /**
     * @dataProvider mappedClasses
     */
    #[DataProvider('mappedClasses')]
    public function test_maps_a_corcel_class_to_its_pressbridge_class(string $corcel, string $expected): void
    {
        $this->assertSame($expected, CorcelAliases::map($corcel));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function unmappedClasses(): array
    {
        return [
            'timestamps concern not built' => ['Corcel\\Concerns\\CustomTimestamps'],
            'timestamps trait not built' => ['Corcel\\Traits\\TimestampsTrait'],
            'woo addresses trait' => ['Corcel\\WooCommerce\\Traits\\AddressesTrait'],
            'woo relations trait' => ['Corcel\\WooCommerce\\Traits\\HasRelationsThroughMeta'],
            'unknown model' => ['Corcel\\Model\\Nope'],
            'not corcel' => ['App\\Models\\Post'],
            'similar prefix' => ['CorcelExtra\\Model\\Post'],
            'bare namespace' => ['Corcel'],
        ];
    }

    /**
     * @dataProvider unmappedClasses
     */
    #[DataProvider('unmappedClasses')]
    public function test_does_not_map_a_class_without_a_pressbridge_target(string $corcel): void
    {
        $this->assertNull(CorcelAliases::map($corcel));
    }

    public function test_corcel_is_not_installed_in_this_repository(): void
    {
        $this->assertFalse(CorcelAliases::corcelInstalled());
    }

    /**
     * @param  list<string>  $packages
     */
    private static function pretendInstalled(array $packages): void
    {
        $versions = [];
        foreach ($packages as $package) {
            $versions[$package] = ['pretty_version' => '9.0.0', 'version' => '9.0.0.0', 'reference' => null, 'type' => 'library', 'install_path' => '', 'aliases' => [], 'dev_requirement' => false];
        }

        InstalledVersions::reload([
            'root' => ['name' => 'app/app', 'pretty_version' => '1.0.0', 'version' => '1.0.0.0', 'reference' => null, 'type' => 'project', 'install_path' => '', 'aliases' => [], 'dev' => true],
            'versions' => $versions,
        ]);
    }

    private static function vendorDirWith(string $package): string
    {
        $vendor = sys_get_temp_dir().'/pressbridge-vendor-'.bin2hex(random_bytes(6));
        mkdir($vendor.'/'.$package, 0777, true);

        return $vendor;
    }

    /**
     * @runInSeparateProcess
     */
    #[RunInSeparateProcess]
    public function test_corcel_counts_as_installed_when_composer_reports_jgrossi_corcel(): void
    {
        self::pretendInstalled(['jgrossi/corcel']);

        $this->assertTrue(CorcelAliases::corcelInstalled());
        $this->assertFalse(CorcelAliases::register());
    }

    /**
     * @runInSeparateProcess
     */
    #[RunInSeparateProcess]
    public function test_the_old_corcel_corcel_path_does_not_count(): void
    {
        self::pretendInstalled(['corcel/corcel']);

        $this->assertFalse(CorcelAliases::corcelInstalled());
    }

    public function test_the_vendor_folder_fallback_looks_for_jgrossi_corcel(): void
    {
        $current = self::vendorDirWith('jgrossi/corcel');
        $old = self::vendorDirWith('corcel/corcel');

        try {
            $this->assertTrue(CorcelAliases::installedInVendorDir($current));
            $this->assertFalse(CorcelAliases::installedInVendorDir($old));
        } finally {
            foreach ([$current.'/jgrossi/corcel', $current.'/jgrossi', $current, $old.'/corcel/corcel', $old.'/corcel', $old] as $dir) {
                rmdir($dir);
            }
        }
    }

    public function test_the_detector_seam_overrides_detection_until_reset(): void
    {
        CorcelAliases::detectUsing(static fn (): bool => true);
        $this->assertTrue(CorcelAliases::corcelInstalled());

        CorcelAliases::detectUsing(null);
        $this->assertFalse(CorcelAliases::corcelInstalled());
    }

    /**
     * @group TC-009
     *
     * @runInSeparateProcess
     */
    #[Group('TC-009')]
    #[RunInSeparateProcess]
    public function test_corcel_model_names_resolve_to_pressbridge_classes(): void
    {
        $this->assertFalse(class_exists('Corcel\\Model\\Post'));

        $this->assertTrue(CorcelAliases::register());

        $post = new \Corcel\Model\Post;

        $this->assertInstanceOf(Post::class, $post);
        $this->assertSame(Post::class, get_class($post));
        $this->assertSame('Corcel\\Model\\Post', \Corcel\Model\Post::class);
        $this->assertSame(Post::class, (new \ReflectionClass(\Corcel\Model\Post::class))->getName());
        $this->assertTrue(Corcel::isLaravel() === PressBridge::isLaravel());
    }

    /**
     * @group TC-009
     *
     * @runInSeparateProcess
     */
    #[Group('TC-009')]
    #[RunInSeparateProcess]
    public function test_user_classes_written_for_corcel_still_work(): void
    {
        CorcelAliases::register();

        $this->assertContains(MetaFields::class, class_uses(LegacyMetaModel::class));
        $this->assertTrue(method_exists(new LegacyMetaModel, 'getMeta'));

        // Corcel before 7.0 named its traits Corcel\Traits\...
        $this->assertContains(MetaFields::class, class_uses(LegacyTraitMetaModel::class));
        $this->assertTrue(method_exists(new LegacyTraitMetaModel, 'getMeta'));

        $legacy = new LegacyPost;
        $this->assertInstanceOf(Post::class, $legacy);
        $this->assertInstanceOf(\Corcel\Model\Post::class, $legacy);
    }

    /**
     * @group TC-009
     *
     * @runInSeparateProcess
     */
    #[Group('TC-009')]
    #[RunInSeparateProcess]
    public function test_classes_without_a_target_stay_undefined(): void
    {
        CorcelAliases::register();

        $this->assertFalse(trait_exists('Corcel\\Traits\\TimestampsTrait'));
        $this->assertFalse(trait_exists('Corcel\\Concerns\\CustomTimestamps'));
        $this->assertFalse(trait_exists('Corcel\\WooCommerce\\Traits\\AddressesTrait'));
    }

    /**
     * @runInSeparateProcess
     */
    #[RunInSeparateProcess]
    public function test_registration_is_idempotent(): void
    {
        $before = count(spl_autoload_functions());

        $this->assertTrue(CorcelAliases::register());
        $this->assertTrue(CorcelAliases::register());

        $this->assertCount($before + 1, spl_autoload_functions());
    }

    /**
     * @group TC-010
     *
     * @runInSeparateProcess
     */
    #[Group('TC-010')]
    #[RunInSeparateProcess]
    public function test_nothing_is_registered_when_corcel_is_installed(): void
    {
        $before = spl_autoload_functions();
        CorcelAliases::detectUsing(static fn (): bool => true);

        $this->assertFalse(CorcelAliases::register());

        $this->assertSame($before, spl_autoload_functions());
        $this->assertFalse(class_exists('Corcel\\Model\\Post'));
    }
}
