<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Model\Builder\TaxonomyBuilder;
use Stallyons\PressBridge\Support\Serialization;
use Stallyons\PressBridge\Support\SiteOptions;

/**
 * A WordPress navigation menu: a term of the nav_menu taxonomy. Its term
 * and its items (with their meta) load with it.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read EloquentCollection<int, MenuItem> $items
 *
 * @method static TaxonomyBuilder<static> location(string $location)
 */
class Menu extends Taxonomy
{
    /** @var string|null */
    protected $taxonomy = 'nav_menu';

    /** @var list<string> */
    protected $with = ['term', 'items'];

    /**
     * Every item of the menu, whatever its status (as in Corcel), in
     * menu_order. tree() gives what visitors see.
     *
     * @return BelongsToMany<MenuItem, $this>
     */
    public function items(): BelongsToMany
    {
        $relation = $this->belongsToMany(MenuItem::class, 'term_relationships', 'term_taxonomy_id', 'object_id');
        $related = $relation->getRelated();

        return $relation
            ->orderBy($related->qualifyColumn('menu_order'))
            ->orderBy($related->getQualifiedKeyName());
    }

    /**
     * The menu assigned to a theme location ("header", "primary"...): the
     * nav_menu_locations theme mod of the active theme (option stylesheet,
     * then option theme_mods_<stylesheet>). Reads those two options when the
     * query is built. When an option, the location or its menu is missing,
     * the query matches nothing.
     *
     * @param  Builder<static>  $query
     */
    public function scopeLocation(Builder $query, string $location): void
    {
        $termId = self::locationTermId($query->getModel(), $location);

        if ($termId === null) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->where($query->getModel()->qualifyColumn('term_id'), $termId);
    }

    /**
     * The items visitors see, as a tree: the top-level entries in
     * menu_order, each with its children in menu_order.
     *
     * - An item is shown when its own status is "publish" and it is a
     *   custom link, links to a post that exists and is not in the trash
     *   (a draft or private post still shows), links to a term that exists
     *   in the item's taxonomy, or has another type (its instance() is null).
     * - An item whose parent is not shown, or that sits on a parent cycle,
     *   becomes a top-level entry, after the others in menu_order.
     *
     * Runs at most four queries whatever the number of items (items, their
     * meta, the linked posts and the linked terms); two when the items are
     * loaded; none when no item is published (unpublished items' targets are
     * never looked up). Afterwards instance(), label() and parent on every
     * shown item need no query. The parent relation of an item whose parent
     * is not in this menu is set to null.
     * A parent's own parent is not loaded: reading it runs a query, and
     * under preventLazyLoading it raises a lazy-loading error.
     *
     * @return Collection<int, MenuNode>
     */
    public function tree(): Collection
    {
        $this->loadMissing('items');

        /** @var EloquentCollection<int, MenuItem> $loaded */
        $loaded = $this->getRelation('items');
        $items = [];

        foreach ($loaded as $item) {
            $items[(int) $item->getKey()] = $item;
        }

        if ($items === []) {
            return new Collection;
        }

        // Only published items can show, so only their targets are looked up.
        $published = array_filter($items, static fn (MenuItem $item): bool => $item->getAttributeFromArray('post_status') === 'publish');

        if ($published === []) {
            return new Collection;
        }

        MenuItem::resolveInstances($published);

        foreach ($items as $item) {
            $parentId = $item->menu_item_parent_id;

            // A copy without relations, so serializing an item never walks a
            // parent cycle or repeats its ancestors. A top-level item needs
            // no entry: its parent reads null without a query.
            if ($parentId !== null && ! $item->relationLoaded('parent')) {
                $item->setRelation('parent', isset($items[$parentId]) ? $items[$parentId]->withoutRelationsButMeta() : null);
            }
        }

        $shown = array_filter($published, static fn (MenuItem $item): bool => self::shows($item));
        $parents = [];

        foreach ($shown as $id => $item) {
            $parentId = $item->menu_item_parent_id;
            $parents[$id] = $parentId !== null && isset($shown[$parentId]) ? $parentId : null;
        }

        $parents = self::breakCycles($parents);
        $top = [];
        $promoted = [];
        $children = [];

        foreach ($shown as $id => $item) {
            if ($parents[$id] !== null) {
                $children[$parents[$id]][] = $item;
            } elseif ($item->menu_item_parent_id === null) {
                $top[] = $item;
            } else {
                $promoted[] = $item;
            }
        }

        return self::nodes(array_merge(self::sorted($top), self::sorted($promoted)), $children);
    }

    /**
     * Whether visitors see the item (see tree()).
     */
    private static function shows(MenuItem $item): bool
    {
        if ($item->getAttributeFromArray('post_status') !== 'publish') {
            return false;
        }

        $instance = $item->instance();

        return match ($item->menuItemType()) {
            'custom' => true,
            'post_type' => $instance instanceof Post && $instance->getAttributeFromArray('post_status') !== 'trash',
            'taxonomy' => $instance !== null,
            default => true,
        };
    }

    /**
     * Makes every item on a parent cycle a top-level item.
     *
     * @param  array<int, int|null>  $parents  item ID => parent item ID
     * @return array<int, int|null>
     */
    private static function breakCycles(array $parents): array
    {
        $onCycle = [];

        foreach ($parents as $id => $parentId) {
            $seen = [$id => true];
            $current = $parentId;

            while ($current !== null) {
                if ($current === $id) {
                    $onCycle[] = $id;

                    break;
                }

                if (isset($seen[$current])) {
                    break;
                }

                $seen[$current] = true;
                $current = $parents[$current] ?? null;
            }
        }

        foreach ($onCycle as $id) {
            $parents[$id] = null;
        }

        return $parents;
    }

    /**
     * @param  list<MenuItem>  $items
     * @param  array<int, list<MenuItem>>  $children  parent item ID => its children
     * @param  int|null  $parentId  the tree parent of these items, null at the top level
     * @return Collection<int, MenuNode>
     */
    private static function nodes(array $items, array $children, ?int $parentId = null): Collection
    {
        $nodes = [];

        foreach ($items as $item) {
            $below = self::sorted($children[(int) $item->getKey()] ?? []);
            $nodes[] = new MenuNode($item, self::nodes($below, $children, (int) $item->getKey()), $parentId);
        }

        return new Collection($nodes);
    }

    /**
     * Items in menu_order, then ID.
     *
     * @param  list<MenuItem>  $items
     * @return list<MenuItem>
     */
    private static function sorted(array $items): array
    {
        usort($items, static fn (MenuItem $a, MenuItem $b): int => [(int) $a->getAttribute('menu_order'), (int) $a->getKey()]
            <=> [(int) $b->getAttribute('menu_order'), (int) $b->getKey()]);

        return $items;
    }

    /**
     * The term_id of the menu at a theme location, or null.
     */
    private static function locationTermId(Model $context, string $location): ?int
    {
        $stylesheet = SiteOptions::get($context, 'stylesheet');

        if ($stylesheet === null || $stylesheet === '') {
            return null;
        }

        $raw = SiteOptions::get($context, 'theme_mods_'.$stylesheet);
        $mods = $raw === null ? null : Serialization::maybeUnserialize($raw);
        $locations = is_array($mods) ? ($mods['nav_menu_locations'] ?? null) : null;
        $id = is_array($locations) ? ($locations[$location] ?? null) : null;

        if (is_string($id) && ctype_digit($id)) {
            $id = (int) $id;
        }

        return is_int($id) && $id > 0 ? $id : null;
    }
}
