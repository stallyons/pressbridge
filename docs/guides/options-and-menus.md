---
title: Options and menus
description: Read and add site options, and read navigation menus as the nested tree visitors see, with PressBridge.
---

# Options and menus

[Back to the docs index](../index.md)

Site options and navigation menus.

## Options

```php
use Stallyons\PressBridge\Model\Option;

$url = Option::get('siteurl');                  // null when the option does not exist
$some = Option::asArray(['siteurl', 'blogname']); // name => value
Option::add('my_settings', ['enabled' => true]);   // stored the way WordPress stores it
Option::add('my_flag', 'x', 'no');                 // optional autoload value
```

Serialized values are unserialized for you; objects are never instantiated. `autoload` is written only when you pass it, so the column default applies (WordPress changed its accepted values in 6.6, so check your site's before passing one). `add()` throws `Illuminate\Database\QueryException` when the name already exists (unique key).

## Menus

```php
use Stallyons\PressBridge\Model\CustomLink;
use Stallyons\PressBridge\Model\Menu;
use Stallyons\PressBridge\Model\MenuItem;

$menu = Menu::slug('main')->first();           // by the menu's slug
$menu = Menu::location('header')->first();     // by theme location; null when nothing is assigned

$menu->items;                                  // every MenuItem, any status, in menu_order

foreach ($menu->tree() as $node) {             // what visitors see, nested
    $node->item->label();                      // the navigation label
    $node->item->instance();                   // Page, Post, Taxonomy, CustomLink or null
    $node->children;                           // the MenuNode entries below, in menu_order
}

$item = $menu->items->first();
$item->parent;                                 // the parent MenuItem, or null at the top level
$item->parent()->first();                      // the same, through the relation
MenuItem::with('parent')->get();               // eager-loaded in one query

$link = $item->instance();
if ($link instanceof CustomLink) {
    $link->url;                                // _menu_item_url
    $link->link_text;                          // the item's title
}

return $menu->tree();                          // from a controller: JSON
```

`tree()` returns `MenuNode` entries (`item`, `children` and `parentId`) and serializes to plain data, one entry per item, with no relations. `parent_id` is the entry above in the tree, so it is null for every top-level entry, including an item moved to the top level (see below). `url` is set for custom links only; it is null for post and term items, because their permalinks depend on WordPress's rewrite rules, which PressBridge does not run. Build those URLs yourself from `instance()`.

```json
[
  {
    "ID": 21, "title": "About us", "url": null,
    "type": "post_type", "object": "page", "object_id": 16,
    "parent_id": null, "menu_order": 1, "target": "", "classes": [],
    "children": [
      {
        "ID": 30, "title": "Docs", "url": "https://example.com/docs",
        "type": "custom", "object": "custom", "object_id": 30,
        "parent_id": 21, "menu_order": 6, "target": "_blank", "classes": ["external"],
        "children": []
      }
    ]
  }
]
```

- **`label()`** is the item's own title when it is not blank (a custom navigation label), otherwise the linked post's title or the linked term's name, otherwise `''`. It matches the label WordPress shows.
- **`instance()`** resolves by `_menu_item_type`:
  - `post_type` gives the post as its registered class (`Page` for pages, otherwise `Post`);
  - `taxonomy` gives the `Taxonomy` row of the term in the item's taxonomy (category, tag, a custom taxonomy, WooCommerce `product_cat`...) with its term loaded;
  - `custom` gives the item as a `CustomLink`;
  - any other type (`post_type_archive`, for example), or a target that no longer exists, gives `null`.
- **What `tree()` shows.** An item is shown when its own status is `publish` and it is a custom link, links to a post that exists and is not in the trash, or links to a term that exists. An item linking to a draft post still shows, as in WordPress. Private posts are treated the same way, but that case has not been checked against a real WordPress install. A published item of any other type (`post_type_archive`, for example) is kept; its `instance()` is null. An item whose parent is hidden, or that sits on a corrupt parent loop, moves to the top level, after the others. WordPress 4.4 still lists an item whose target page is in the trash; 4.9 and later hide it, and `tree()` hides it on every version.
- **Queries.** `tree()` runs at most 4 queries, whatever the number of items: the items, their meta, the linked posts and the linked terms. It runs 2 when the menu was loaded with its items (the default). After it, `label()`, `instance()` and `parent` on every node run no query. Reading a parent's own parent (`$item->parent->parent`) does run one, and raises Laravel's lazy-loading error under `Model::preventLazyLoading()`.
- **The `parent` relation** can be read (`$item->parent`, `parent()->first()`) and eager-loaded (`with('parent')`). Because the parent's ID is stored in meta (`_menu_item_menu_item_parent`), not in a column, query and write helpers such as `has('parent')`, `whereHas('parent')` and `parent()->associate()` do not work.
- **Coming from Corcel:** `foreach ($menu->items as $item) { $item->instance(); }` still runs one query per item. Use `tree()`, which loads every target in two batched queries.
- **`location()`** reads the active theme's `nav_menu_locations` (options `stylesheet` and `theme_mods_<stylesheet>`) when the query is built.
