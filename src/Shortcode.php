<?php

declare(strict_types=1);

namespace Stallyons\PressBridge;

use Thunder\Shortcode\Shortcode\ShortcodeInterface;

/**
 * A shortcode handler class for the `shortcodes` config key.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
interface Shortcode
{
    /**
     * The HTML that replaces the shortcode.
     *
     * @return string|null
     */
    public function render(ShortcodeInterface $shortcode);
}
