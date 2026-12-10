<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Concerns;

use Closure;
use Exception;
use Illuminate\Container\Container;
use InvalidArgumentException;
use Stallyons\PressBridge\Shortcode;
use Stallyons\PressBridge\Support\ContainerConfig;
use Thunder\Shortcode\Parser\ParserInterface;
use Thunder\Shortcode\Parser\RegularParser;
use Thunder\Shortcode\Shortcode\ProcessedShortcode;
use Thunder\Shortcode\Shortcode\ShortcodeInterface;
use Thunder\Shortcode\ShortcodeFacade;

/**
 * Processes shortcodes in post content with registered handlers.
 *
 * Handlers come from the `shortcodes` config key first, then from
 * addShortcode(), which wins for the same tag. Shortcodes without a handler
 * are left as written.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
trait Shortcodes
{
    /**
     * Handlers added at runtime, shared by the class and its subclasses for
     * the life of the process.
     *
     * @var array<string, callable>
     */
    protected static $shortcodes = [];

    private ?ParserInterface $shortcodeParser = null;

    /** @var (Closure(string): string)|null passed each handler's output while set */
    private ?Closure $shortcodeOutputFilter = null;

    /**
     * Registers a handler for a shortcode tag. It receives the parsed
     * shortcode and returns the replacement HTML.
     */
    public static function addShortcode(string $tag, callable $handler): void
    {
        self::$shortcodes[$tag] = $handler;
    }

    /**
     * Drops the runtime handler for a tag. A handler for it in the
     * `shortcodes` config applies again; with none, the tag is left as written.
     */
    public static function removeShortcode(string $tag): void
    {
        unset(self::$shortcodes[$tag]);
    }

    /**
     * The parser this model uses, over the `shortcode_parser` config key.
     */
    public function setShortcodeParser(ParserInterface $parser): static
    {
        $this->shortcodeParser = $parser;

        return $this;
    }

    /**
     * Runs $callback with the output of each shortcode no handler encloses
     * passed through $filter. A shortcode inside one that has a handler is
     * not filtered: its output is part of the content that handler receives
     * and transforms. One inside a shortcode without a handler (left as
     * written) is filtered like a top-level one.
     *
     * @internal used by the content pipeline to keep shortcode output away
     *           from the paragraph step
     *
     * @template T
     *
     * @param  Closure(string): string  $filter
     * @param  callable(): T  $callback
     * @return T
     */
    public function withShortcodeOutputFilter(Closure $filter, callable $callback): mixed
    {
        $previous = $this->shortcodeOutputFilter;
        $this->shortcodeOutputFilter = $filter;

        try {
            return $callback();
        } finally {
            $this->shortcodeOutputFilter = $previous;
        }
    }

    /**
     * Replaces every shortcode that has a handler with the handler's output.
     * Despite the name (kept from Corcel), it processes shortcodes rather
     * than removing them. Content that is not valid UTF-8 and that the
     * parser rejects is returned unprocessed.
     */
    public function stripShortcodes(string $content): string
    {
        // Content without a bracket has no shortcodes: build nothing.
        if (! str_contains($content, '[')) {
            return $content;
        }

        $handlers = array_merge(self::configShortcodes(), self::$shortcodes);

        if ($handlers === [] || ! self::mentionsShortcode($content, array_map('strval', array_keys($handlers)))) {
            return $content;
        }

        $parser = $this->shortcodeParser ?? self::configShortcodeParser();

        // Content that is not valid UTF-8 may make the parser fail: it is
        // then returned unprocessed. Only the parser runs in this check, so
        // a handler's exception is never swallowed.
        if (! mb_check_encoding($content, 'UTF-8')) {
            try {
                $parser->parse($content);
            } catch (Exception $e) {
                return $content;
            }
        }

        $facade = new ShortcodeFacade;
        $facade->setParser($parser);

        $filter = $this->shortcodeOutputFilter;

        foreach ($handlers as $tag => $handler) {
            $facade->addHandler($tag, $filter === null ? $handler : static function (ShortcodeInterface $shortcode) use ($handler, $filter, $handlers): ?string {
                $output = $handler($shortcode);

                if ($output === null) {
                    return null;
                }

                return self::insideHandledShortcode($shortcode, $handlers) ? (string) $output : $filter((string) $output);
            });
        }

        return (string) $facade->process($content);
    }

    /**
     * Removes, without running anything, every shortcode that has a handler
     * or is named in $tags, together with the text it encloses. Other
     * shortcodes stay as written.
     *
     * @internal used by excerpt()
     *
     * @param  list<string>  $tags
     */
    public function removeShortcodes(string $content, array $tags = []): string
    {
        if (! str_contains($content, '[')) {
            return $content;
        }

        $configured = ContainerConfig::repository()?->get('pressbridge.shortcodes');
        $names = array_merge(
            $tags,
            is_array($configured) ? array_map('strval', array_keys($configured)) : [],
            array_map('strval', array_keys(self::$shortcodes))
        );

        if (! self::mentionsShortcode($content, $names)) {
            return $content;
        }

        $facade = new ShortcodeFacade;
        $facade->setParser($this->shortcodeParser ?? self::configShortcodeParser());

        foreach (array_unique($names) as $name) {
            $facade->addHandler($name, static fn (): string => '');
        }

        return (string) $facade->process($content);
    }

    /**
     * Whether $content may hold one of the named shortcodes: an opening or
     * closing bracket followed by one of the names, allowing any whitespace
     * the parser allows (Unicode spaces such as the no-break space included)
     * and any case. A cheap check that never misses one the parser would
     * find; when it fails the parser, whose time grows fast with the number
     * of brackets, is skipped. Names that are not valid UTF-8 are always
     * left to the parser.
     *
     * @param  list<string>  $names
     */
    private static function mentionsShortcode(string $content, array $names): bool
    {
        $names = array_values(array_filter(array_unique($names), static fn (string $name): bool => $name !== ''));

        if ($names === []) {
            return false;
        }

        foreach ($names as $name) {
            if (! mb_check_encoding($name, 'UTF-8')) {
                return true;
            }
        }

        $alternatives = implode('|', array_map(static fn (string $name): string => preg_quote($name, '/'), $names));

        $pattern = '/\[\s*\/?\s*(?:'.$alternatives.')/i';
        $found = preg_match($pattern.'u', $content);

        // Content that is not valid UTF-8 (the parser rejects it): checked
        // byte by byte, so content without a name is returned as written.
        return ($found === false ? preg_match($pattern, $content) : $found) === 1;
    }

    /**
     * Whether any shortcode enclosing $shortcode has a handler.
     *
     * @param  array<string, callable>  $handlers
     */
    private static function insideHandledShortcode(ShortcodeInterface $shortcode, array $handlers): bool
    {
        $parent = $shortcode instanceof ProcessedShortcode ? $shortcode->getParent() : null;

        while ($parent !== null) {
            if (isset($handlers[$parent->getName()])) {
                return true;
            }

            $parent = $parent->getParent();
        }

        return false;
    }

    /**
     * @return array<string, callable>
     */
    private static function configShortcodes(): array
    {
        $configured = ContainerConfig::repository()?->get('pressbridge.shortcodes');

        if (! is_array($configured)) {
            return [];
        }

        $handlers = [];

        foreach ($configured as $tag => $handler) {
            $handlers[(string) $tag] = self::shortcodeHandler((string) $tag, $handler);
        }

        return $handlers;
    }

    private static function shortcodeHandler(string $tag, mixed $handler): callable
    {
        if (is_string($handler) && class_exists($handler)) {
            $instance = Container::getInstance()->make($handler);

            if (! $instance instanceof Shortcode) {
                throw new InvalidArgumentException(sprintf(
                    'The handler class for shortcode "%s", %s, must implement %s.',
                    $tag,
                    $handler,
                    Shortcode::class
                ));
            }

            return [$instance, 'render'];
        }

        if ($handler instanceof Shortcode) {
            return [$handler, 'render'];
        }

        if (is_callable($handler)) {
            return $handler;
        }

        throw new InvalidArgumentException(sprintf(
            'The handler for shortcode "%s" must be a class implementing %s or a callable; got %s.',
            $tag,
            Shortcode::class,
            self::describeShortcodeValue($handler)
        ));
    }

    private static function configShortcodeParser(): ParserInterface
    {
        $parser = ContainerConfig::repository()?->get('pressbridge.shortcode_parser');

        if ($parser === null || $parser === '' || $parser === RegularParser::class) {
            return new RegularParser;
        }

        if (is_string($parser) && class_exists($parser)) {
            $parser = Container::getInstance()->make($parser);
        }

        if ($parser instanceof ParserInterface) {
            return $parser;
        }

        throw new InvalidArgumentException(sprintf(
            'pressbridge.shortcode_parser must be a class implementing %s or an instance of one; got %s.',
            ParserInterface::class,
            self::describeShortcodeValue($parser)
        ));
    }

    private static function describeShortcodeValue(mixed $value): string
    {
        return is_string($value) ? '"'.$value.'"' : get_debug_type($value);
    }
}
