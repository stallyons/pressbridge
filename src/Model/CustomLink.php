<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

/**
 * A custom link of a navigation menu: a menu item that points at a URL
 * rather than at a post or a term. MenuItem::instance() returns one for
 * items of type "custom".
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read string|null $url The link's URL (meta _menu_item_url).
 * @property-read string $link_text The link's text (post_title).
 */
class CustomLink extends Post
{
    /**
     * The link's URL (meta _menu_item_url), or null when it has none.
     */
    public function getUrlAttribute(): ?string
    {
        $url = $this->getRawMeta('_menu_item_url');

        return is_scalar($url) ? (string) $url : null;
    }

    /**
     * The link's text (post_title).
     */
    public function getLinkTextAttribute(): string
    {
        return (string) $this->getAttributeFromArray('post_title');
    }

    /**
     * The navigation label: the link's title, or '' when the title is blank.
     */
    public function label(): string
    {
        $title = $this->getLinkTextAttribute();

        return trim($title) === '' ? '' : $title;
    }
}
