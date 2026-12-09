<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Laravel;

use PHPUnit\Framework\Attributes\Group;
use Stallyons\PressBridge\Laravel\PressBridgeServiceProvider;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Tests\Unit\Concerns\Fixtures\NoteShortcode;
use Thunder\Shortcode\Parser\RegularParser;
use Thunder\Shortcode\Parser\WordpressParser;
use Thunder\Shortcode\ShortcodeFacade;

/**
 * Shortcode config inside a Laravel app, including Corcel's config file.
 */
class ShortcodeConfigTest extends TestCase
{
    /** @var array<string, mixed>|null */
    private static ?array $corcel = null;

    protected function tearDown(): void
    {
        parent::tearDown();
        self::$corcel = null;
    }

    protected function getPackageProviders($app)
    {
        return [PressBridgeServiceProvider::class];
    }

    /**
     * Runs before package providers register, like a real app's config files.
     */
    protected function resolveApplicationConfiguration($app)
    {
        parent::resolveApplicationConfiguration($app);

        if (self::$corcel !== null) {
            $app['config']->set('corcel', self::$corcel);
        }
    }

    private function postWith(string $content): Post
    {
        $post = new Post;
        $post->setRawAttributes(['post_content' => $content]);

        return $post;
    }

    /**
     * Corcel #428: the configured parser was ignored in Laravel.
     *
     * @group TC-081
     */
    #[Group('TC-081')]
    public function test_config_parser_class_is_honoured_in_laravel(): void
    {
        // A container-bound facade must not decide the parser.
        $this->app->bind(ShortcodeFacade::class, function (): ShortcodeFacade {
            $facade = new ShortcodeFacade;
            $facade->setParser(new RegularParser);

            return $facade;
        });
        config([
            'pressbridge.shortcodes' => ['note' => NoteShortcode::class],
            'pressbridge.shortcode_parser' => WordpressParser::class,
        ]);

        $this->assertSame('[ note ]', $this->postWith('[ note ]')->content);
        $this->assertSame('<aside class="info">Hi</aside>', $this->postWith('[note type="info"]Hi[/note]')->content);
    }

    /**
     * @group TC-081
     */
    #[Group('TC-081')]
    public function test_instance_parser_beats_config_in_laravel(): void
    {
        config([
            'pressbridge.shortcodes' => ['note' => NoteShortcode::class],
            'pressbridge.shortcode_parser' => WordpressParser::class,
        ]);

        $this->assertSame(
            '<aside class="plain"></aside>',
            $this->postWith('[ note ]')->setShortcodeParser(new RegularParser)->content
        );
    }

    /**
     * @group TC-080
     */
    #[Group('TC-080')]
    public function test_corcel_style_config_renders(): void
    {
        self::$corcel = [
            'shortcodes' => ['note' => NoteShortcode::class],
            'shortcode_parser' => WordpressParser::class,
        ];
        $this->refreshApplication();

        $this->assertSame('<aside class="tip">Hi</aside>', $this->postWith('[note type="tip"]Hi[/note]')->content);
        $this->assertSame('[ note ]', $this->postWith('[ note ]')->content);
    }
}
