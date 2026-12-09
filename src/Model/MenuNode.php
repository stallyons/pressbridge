<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Support\Collection;
use JsonSerializable;

/**
 * One entry of Menu::tree(): a menu item and the entries below it, in
 * menu_order. Returned from a controller, a tree serializes to JSON with
 * the keys listed in toArray().
 *
 * @implements Arrayable<string, mixed>
 */
class MenuNode implements Arrayable, JsonSerializable
{
    /** The item of this entry. */
    public MenuItem $item;

    /** @var Collection<int, MenuNode> The entries below this one, in menu_order. */
    public Collection $children;

    /** The ID of the item this entry sits under in the tree, null at the top level. */
    public ?int $parentId;

    /**
     * @param  Collection<int, MenuNode>|null  $children
     * @param  int|null  $parentId  the item this entry sits under in the tree
     */
    public function __construct(MenuItem $item, ?Collection $children = null, ?int $parentId = null)
    {
        $this->item = $item;
        $this->children = $children ?? new Collection;
        $this->parentId = $parentId;
    }

    /**
     * The entry as plain data. No relations are included, so it can never
     * recurse:
     * - ID, menu_order: the item's row;
     * - title: label();
     * - url: _menu_item_url for a custom link, null otherwise;
     * - type, object, object_id: _menu_item_type, _menu_item_object and
     *   _menu_item_object_id (null when missing);
     * - parent_id: the ID of the entry above in the tree, null at the top
     *   level (also for an item moved there because its stored parent is
     *   hidden or on a loop; $item->parent still gives the stored parent);
     * - target: _menu_item_target ('' when unset);
     * - classes: the CSS classes of _menu_item_classes (empty when unset);
     * - children: the entries below, in the same form.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $item = $this->item;
        $type = $this->meta('_menu_item_type');
        $objectId = $this->meta('_menu_item_object_id');

        return [
            'ID' => (int) $item->getKey(),
            'title' => $item->label(),
            'url' => $type === 'custom' ? $this->meta('_menu_item_url') : null,
            'type' => $type,
            'object' => $this->meta('_menu_item_object'),
            'object_id' => is_numeric($objectId) ? (int) $objectId : null,
            'parent_id' => $this->parentId,
            'menu_order' => (int) $item->getAttribute('menu_order'),
            'target' => $this->meta('_menu_item_target'),
            'classes' => $this->classes(),
            'children' => $this->children->map(static fn (MenuNode $node): array => $node->toArray())->values()->all(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }

    private function meta(string $key): string
    {
        $value = $this->item->getRawMeta($key);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The non-empty class names of _menu_item_classes (a stored list, or a
     * space-separated string).
     *
     * @return list<string>
     */
    private function classes(): array
    {
        $value = $this->item->getRawMeta('_menu_item_classes');

        if (is_string($value)) {
            $value = preg_split('/\s+/', $value) ?: [];
        }

        if (! is_array($value)) {
            return [];
        }

        $classes = [];

        foreach ($value as $class) {
            if (is_scalar($class) && trim((string) $class) !== '') {
                $classes[] = trim((string) $class);
            }
        }

        return $classes;
    }
}
