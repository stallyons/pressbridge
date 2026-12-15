---
title: Taxonomies
description: Read categories, tags and custom taxonomies, walk category trees, filter posts and write terms with PressBridge.
---

# Taxonomies

[Back to the docs index](../index.md)

Categories, tags, custom taxonomies, category trees and writing terms.

## Taxonomies

```php
use Stallyons\PressBridge\Model\Category;
use Stallyons\PressBridge\Model\Tag;
use Stallyons\PressBridge\Model\Taxonomy;
use Stallyons\PressBridge\Model\Term;

$news = Category::slug('news')->first();        // a term_taxonomy row, constrained to "category"
$news->name;                                    // "News" (name, slug and term_group read through the term)
$news->posts;                                   // posts in the category (registered post types load as their classes)
$news->meta;                                    // term meta

Tag::query()->get();                            // every post_tag
Taxonomy::category()->slug('news')->first();    // the same row through the base model
Taxonomy::name('genre')->get();                 // any taxonomy, custom ones included
Taxonomy::menu()->get();                        // nav_menu rows
Term::where('slug', 'news')->first()?->taxonomy;

$post = Post::find(1);
$post->taxonomies;                              // every Taxonomy row of the post (pivot: term_order)
$post->taxonomies()->category()->get();         // the scopes work through the relation
$post->terms;                                   // ['category' => ['news' => 'News'], 'tag' => ['php' => 'PHP']]
$post->hasTerm('category', 'news');             // true ("tag" and "post_tag" both name tags)
$post->keywords;                                // ['News', 'PHP']
$post->keywords_str;                            // "News,PHP"
```

A custom taxonomy gets its own class, constrained to its rows the way `Category` and `Tag` are:

```php
class Genre extends Taxonomy
{
    protected $taxonomy = 'genre';
}

Genre::slug('fiction')->first();                // only genre rows
Genre::query()->withoutGlobalScope(Taxonomy::SCOPE)->get(); // every taxonomy

$genre = new Genre;
$genre->term_id = 7;
$genre->save();                                 // the taxonomy column is filled with "genre"
```

- Taxonomy queries are `TaxonomyBuilder` instances, which add the `category()`, `menu()`, `name()`, `slug()`, `term()` and `childrenOf()` scopes.
- The constraint is a global scope named `taxonomy` (`Taxonomy::SCOPE`), so it also applies through relations and eager loading.
- `Taxonomy::slug('news')` and `Taxonomy::query()->term('news')` filter by term slug. Call `term()` on a query, not statically: `Taxonomy::term(...)` would call the `term()` relation, as it does in Corcel.
- `$taxonomy->parent` is the `parent` column (the parent term's `term_id`, `0` at the top). The parent model is `$taxonomy->parent()->first()`, or `$taxonomy->getRelation('parent')` after `with('parent')`. Eager-loading `parent` puts the model under the `parent` key of `toArray()`, as in Laravel.
- A `term_taxonomy` row whose term was deleted never breaks a read: its `term`, `name` and `slug` are null, `slug()` never matches it, and `terms`, `hasTerm()` and `keywords` skip it.
- `terms`, `keywords` and `keywords_str` are not part of `toArray()` / JSON, so serializing posts never loads taxonomies. Add them with `$post->append('terms', 'keywords')` (or `$posts->each->append('terms')`) when you need them.
- When looping over many posts, use `Post::with('taxonomies')`: the whole result's taxonomies and terms load in 2 extra queries, and `terms`, `hasTerm()` and `keywords` cost no further queries.
- Rows read through `Taxonomy` come back as `Taxonomy`, not as `Category` or `Tag`.
- Relations keep a model's table prefix, the `term_relationships` pivot included, so `(new Post)->setTablePrefix('wp_2_')` reads site 2's terms.

### Category trees, term queries and post filters

```php
$news = Category::slug('news')->first();

$news->parent()->first();                       // the parent category, or null at the top
$news->children;                                // the direct child categories
$news->ancestors();                             // parent, grandparent... up to the top
$news->descendants();                           // every category below, level by level

Taxonomy::childrenOf($news)->get();             // the children of a row, in its taxonomy only
Category::childrenOf(12)->get();                // the children of term_id 12
Taxonomy::name(['category', 'genre'])->get();   // rows of several taxonomies

Term::whereMeta('color', 'blue')->get();        // terms by meta (same arguments as hasMeta())
Term::inTaxonomy(['category', 'genre'])->whereMeta('color', 'blue')->get();

$post->main_category;                           // "News": the name of the post's first category

Post::inCategories(['news', 7])->get();         // in at least one of them (a slug or a term_id)
Post::inCategories('news', includeChildren: true)->get();
Post::notInCategories('sport')->get();          // in none of them
Post::published()->byAuthors([1, 2])->notByAuthors(3)->get();
```

- The tree follows the `parent` column, which holds the parent term's `term_id`. `parent()` and `children()` stay in the row's taxonomy and return the row's class, so a `Category` has `Category` children. They can be eager-loaded (`Category::with('children')`). `parent()` returns a `TaxonomyParent` (a Laravel `BelongsTo`) and `children()` a `TaxonomyChildren` (a `HasMany`); both match on the taxonomy as well as the `term_id`.
- `ancestors()` and `descendants()` run one query per level and return a collection of the row's class. They stop at a cycle, a missing parent, or after 100 levels.
- `childrenOf()` given a model matches only that model's taxonomy. Given an `int` (a `term_id`), it matches children in **every** taxonomy, because a term can sit in several; chain `category()` or start from a taxonomy class to narrow it.
- `whereMeta()` is another name for `hasMeta()`, on posts and terms. `Term::inTaxonomy()` takes one taxonomy or a list; a term in several of them appears once.
- `main_category` is the name of the post's first category: the lowest `term_order`, then the lowest `term_taxonomy_id`. Tags and other taxonomies are never used. A post with no category gives `"Uncategorized"`. It uses the loaded `taxonomies` relation, so `Post::with('taxonomies')` makes it free for a list of posts. It is not part of `toArray()` / JSON by default; add it with `$post->append('main_category')`, or put it in `$appends` of your own `Post` subclass, to get Corcel's old behaviour.
- `inCategories()` and `notInCategories()` take one category or a list. An `int` is a `term_id` and a `string` is a slug, so `"2024"` is a slug. Only `category` rows match; a tag with the same slug does not.
- An unknown category matches nothing: `inCategories(['nope'])` returns no posts, and `notInCategories(['nope'])` excludes none. Neither throws.
- Without `includeChildren`, the categories are matched inside the query, so applying the scope runs no query. With `includeChildren: true`, the categories and every category below them are read when the scope is applied: one query for the categories, then one per level below them, all branches at once. A query built now and run later uses the tree as it was when the scope was applied.
- `byAuthors()` and `notByAuthors()` take one user ID or a list.
- All of these combine with the other scopes, and they read the post's connection and table prefix.

### Writing terms

```php
$post = Post::find(1);

$post->attachTerms('category', 'news');                         // by slug
$post->attachTerms('tag', ['PHP', 7, $laravelTerm]);            // by name, term_id or Term model ("tag" = post_tag)
$post->attachTerms('category', ['Laravel News'], create: true); // creates the term when it is missing

$post->detachTerms('tag', 'php');                               // some terms
$post->detachTerms('tag');                                      // every tag of the post

$post->syncTerms('category', ['news', 'sport']);                // exactly these categories; tags are left alone
$post->syncTerms('tag', []);                                    // no tags (null does the same)

$post->attachTerms('category', 'news')->detachTerms('tag');     // the methods return the post
```

- A term is an `int` (its `term_id`), a `string` (its slug, else its name), a `Term` model, or a `Taxonomy` model (a `term_taxonomy` row, which must be in that taxonomy). Pass one or a list. A numeric string such as `"2024"` is a slug or name, not an ID.
- Names are compared case-insensitively. When two terms of the taxonomy have the same name, the one with the lowest `term_id` is used.
- A name is also compared in the form WordPress stores it: HTML tags removed and `&` written `&amp;`, so `Arts & Crafts <b>bold</b>` finds the term stored as `Arts &amp; Crafts bold`. A name with `<` or `>` also matches its fully HTML-escaped form (`&lt;Code&gt;`), which other tools may have written.
- A case-variant name can fail to match for the few characters whose lowercase form has a different length, such as the Turkish `İ`. Pass the slug for those.
- A term that is not found throws `Stallyons\PressBridge\Exceptions\TermNotFound` (an `InvalidArgumentException`). `$e->missing()` lists every missing item, and nothing is written.
- With `create: true`, a missing **string** becomes a new term in that taxonomy, stored and slugged the way WordPress 4.4 to 7.1 store a name passed to them:
  - HTML tags are removed and `&` is written `&amp;` (`Arts & Crafts <b>bold</b>` is stored as `Arts &amp; Crafts bold`). A tag is a `<`, an optional `/` and a letter, up to the next `>`. An `&amp;` already in the name is kept, not escaped twice. A `<` or `>` that is not part of a tag is stored as typed (`Size<10`, `1 < 2`). Other characters (`@`, quotes, accents, non-Latin scripts) are stored as typed.
  - The slug is made from the name without its tags (`Laravel News` → `laravel-news`, `Arts & Crafts <b>bold</b>` → `arts-crafts-bold`, `Email @ Work` → `email-work`, `Café Crème` → `cafe-creme`), then `-2`, `-3`... when the slug is taken in the taxonomy. Names in non-Latin scripts get a URL-encoded slug (`خبر` → `%d8%ae%d8%a8%d8%b1`). A slug is cut, between whole characters, to fit the 200-character slug column.
  - A name longer than 200 characters as stored (the name column's size; each `&` counts as the five characters of `&amp;`), or left empty once its tags are removed, throws an `InvalidArgumentException` and nothing is written.
  - A term ID, or a `Term` with no row in the taxonomy, cannot be created and still throws `TermNotFound`.
- Term counts are kept the way WordPress stores them. Only the terms whose links changed are recounted, and only published posts count, of any post type. Attachments do not count, even under a published post, and neither do draft menu items. The attachment rule was observed for the core taxonomies (tags); a taxonomy that WordPress registers on attachments may count them differently, and PressBridge cannot see how a taxonomy is registered. Linking a draft writes the link but leaves the count as it is, as WordPress does. Saving a post whose status, post type or parent changed (publishing a draft, for example) recounts the terms linked to it and to its attachments.
- `link_category` counts every linked object, as WordPress does for it.
- Taxonomy names are not validated: custom taxonomies are registered in WordPress's PHP code, which PressBridge never loads. A misspelt taxonomy has no terms, so it throws `TermNotFound`, unless `create: true` is set, which creates the terms in it.
- Finding the terms, creating them, writing the links and updating the counts run in one transaction on the post's connection and table prefix. The post must be saved (`LogicException` otherwise), and `Term` / `Taxonomy` models must come from the same connection and prefix (`InvalidArgumentException` otherwise). The post's loaded `taxonomies` relation is cleared, so `$post->terms` reads the new terms.
- The term rows whose counts change are locked until the transaction ends, so two processes writing links to the same term at the same moment keep its count right. As in WordPress, two processes creating the same new term at the same moment can create it twice, because `terms.slug` has no unique index.
