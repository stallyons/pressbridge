<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An item of a WordPress navigation menu (post type "nav_menu_item"). What
 * it links to is stored in its meta: _menu_item_type ("post_type",
 * "taxonomy", "custom"...), _menu_item_object (the post type or taxonomy)
 * and _menu_item_object_id. Its meta loads with it.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property-read int|null $menu_item_parent_id The parent item's ID (meta _menu_item_menu_item_parent), null for a top-level item.
 * @property-read MenuItem|null $parent
 */
class MenuItem extends Post
{
    /** @var string|null */
    protected $postType = 'nav_menu_item';

    /** @var list<string> */
    protected $with = ['meta'];

    /** Whether instance() has been worked out (it may be null). */
    private bool $instanceResolved = false;

    private Post|Taxonomy|null $resolvedInstance = null;

    /**
     * The parent menu item. $item->parent gives it, or null for a top-level
     * item (without a query). Corcel's parent() returned the model; here it
     * is the relation, so it can be eager-loaded with with('parent'). The
     * related model is always a MenuItem; the relation is typed as Post::parent()
     * declares it.
     *
     * @return BelongsTo<Post, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::parentClass(), 'menu_item_parent_id', 'ID');
    }

    /**
     * The class parent items load as, under the type Post::parent() fixes.
     * It exists only because PHPStan treats BelongsTo's related-model type as invariant.
     *
     * @return class-string<Post>
     */
    private static function parentClass(): string
    {
        return MenuItem::class;
    }

    /**
     * The parent item's ID from meta _menu_item_menu_item_parent, or null
     * when the item is at the top level ("0", "" or no value).
     */
    public function getMenuItemParentIdAttribute(): ?int
    {
        $id = (int) $this->menuMeta('_menu_item_menu_item_parent');

        return $id > 0 ? $id : null;
    }

    /**
     * A top-level item's parent is null without a query, so reading it never
     * counts as lazy loading.
     *
     * @param  string  $key
     * @return mixed
     */
    public function getRelationValue($key)
    {
        // Nothing is stored, so a later change to the parent meta is seen.
        if ($key === 'parent' && ! $this->relationLoaded('parent') && $this->getMenuItemParentIdAttribute() === null) {
            return null;
        }

        return parent::getRelationValue($key);
    }

    /**
     * New raw attributes (refresh(), a reload) forget the worked-out instance().
     *
     * @param  array<string, mixed>  $attributes
     * @param  bool  $sync
     * @return $this
     */
    public function setRawAttributes(array $attributes, $sync = false)
    {
        $this->instanceResolved = false;
        $this->resolvedInstance = null;

        return parent::setRawAttributes($attributes, $sync);
    }

    /**
     * A copy of the item with no relations except its loaded meta (and its
     * worked-out instance()), so it serializes without walking parents.
     *
     * @internal Called by Menu::tree() for the parent relation.
     */
    public function withoutRelationsButMeta(): static
    {
        $copy = $this->withoutRelations();

        if ($this->relationLoaded('meta')) {
            $copy->setRelation('meta', $this->getRelation('meta'));
        }

        return $copy;
    }

    /**
     * What the item links to, by its _menu_item_type:
     * - "post_type": the post with ID _menu_item_object_id, as the class
     *   registered for its post type (else Page for a page, Post otherwise);
     * - "taxonomy": the Taxonomy row of term _menu_item_object_id in the
     *   taxonomy _menu_item_object, with its term loaded;
     * - "custom": the item itself as a CustomLink;
     * - any other type: null.
     *
     * A target that does not exist gives null. The result is kept on the item;
     * Menu::tree() works it out for every item in two queries at most.
     */
    public function instance(): Post|Taxonomy|null
    {
        if (! $this->instanceResolved) {
            self::resolveInstances([$this]);
        }

        return $this->resolvedInstance;
    }

    /**
     * The navigation label: the item's own title when it is not blank, else
     * the title of the linked post or the name of the linked term, else ''.
     */
    public function label(): string
    {
        $title = (string) $this->getAttributeFromArray('post_title');

        if (trim($title) !== '') {
            return $title;
        }

        $instance = $this->instance();

        if ($instance instanceof CustomLink) {
            return '';
        }

        if ($instance instanceof Post) {
            return (string) $instance->getAttributeFromArray('post_title');
        }

        if ($instance instanceof Taxonomy) {
            return (string) $instance->name;
        }

        return '';
    }

    /**
     * The item's _menu_item_type ("post_type", "taxonomy", "custom"...), or
     * '' when it has none.
     */
    public function menuItemType(): string
    {
        return $this->menuMeta('_menu_item_type');
    }

    /**
     * Works out instance() for every item given that has not been worked out
     * yet: one query for all linked posts and one for all linked terms.
     *
     * @internal Called by Menu::tree() and instance().
     *
     * @param  iterable<MenuItem>  $items
     */
    public static function resolveInstances(iterable $items): void
    {
        $pending = [];
        $postIds = [];
        $termIds = [];

        foreach ($items as $item) {
            if ($item->instanceResolved) {
                continue;
            }

            $pending[] = $item;
            $id = $item->objectId();

            if ($id === null) {
                continue;
            }

            $type = $item->menuItemType();

            if ($type === 'post_type') {
                $postIds[$id] = $id;
            } elseif ($type === 'taxonomy') {
                $termIds[$id] = $id;
            }
        }

        if ($pending === []) {
            return;
        }

        $context = $pending[0];
        $posts = $postIds === [] ? [] : $context->linkedPosts(array_values($postIds));
        $terms = $termIds === [] ? [] : $context->linkedTerms(array_values($termIds));

        foreach ($pending as $item) {
            $id = $item->objectId();

            $item->resolvedInstance = match ($item->menuItemType()) {
                'post_type' => $id === null ? null : ($posts[$id] ?? null),
                'taxonomy' => $id === null ? null : ($terms[$id.'|'.$item->menuMeta('_menu_item_object')] ?? null),
                'custom' => $item->asCustomLink(),
                default => null,
            };
            $item->instanceResolved = true;
        }
    }

    /**
     * The linked object's ID (_menu_item_object_id), or null when it has none.
     */
    private function objectId(): ?int
    {
        $id = (int) $this->menuMeta('_menu_item_object_id');

        return $id > 0 ? $id : null;
    }

    /**
     * A meta value of the item as a string ('' when it is missing or not scalar).
     */
    private function menuMeta(string $key): string
    {
        $value = $this->getRawMeta($key);

        return is_scalar($value) ? (string) $value : '';
    }

    /**
     * The posts with these IDs, of any post type, by ID. A post type with a
     * registered class loads as that class; otherwise a page loads as Page.
     *
     * @param  list<int>  $ids
     * @return array<int, Post>
     */
    private function linkedPosts(array $ids): array
    {
        $model = $this->newRelatedInstance(Post::class);
        $posts = [];

        foreach ($model->newQuery()->whereIn($model->getQualifiedKeyName(), $ids)->get() as $post) {
            if (get_class($post) === Post::class && $post->getAttributeFromArray('post_type') === 'page') {
                $post = $this->newRelatedInstance(Page::class)->newFromBuilder($post->getAttributes(), $post->getConnectionName());
            }

            $posts[(int) $post->getKey()] = $post;
        }

        return $posts;
    }

    /**
     * The taxonomy rows of these term IDs, keyed "term_id|taxonomy", each with
     * its term set from the same query (term_taxonomy joined with terms). A
     * row whose term is missing is left out.
     *
     * @param  list<int>  $ids
     * @return array<string, Taxonomy>
     */
    private function linkedTerms(array $ids): array
    {
        $taxonomy = $this->newRelatedInstance(Taxonomy::class);
        $term = $this->newRelatedInstance(Term::class);
        $columns = ['name' => 'pb_term_name', 'slug' => 'pb_term_slug', 'term_group' => 'pb_term_group'];
        $select = [$taxonomy->getTable().'.*'];

        foreach ($columns as $column => $alias) {
            $select[] = $term->qualifyColumn($column).' as '.$alias;
        }

        $rows = $taxonomy->newQuery()
            ->without('term')
            ->join($term->getTable(), $term->qualifyColumn('term_id'), '=', $taxonomy->qualifyColumn('term_id'))
            ->whereIn($taxonomy->qualifyColumn('term_id'), $ids)
            ->select($select)
            ->get();

        $found = [];

        foreach ($rows as $row) {
            $attributes = $row->getAttributes();
            $termAttributes = ['term_id' => $attributes['term_id'] ?? null];

            foreach ($columns as $column => $alias) {
                $termAttributes[$column] = $attributes[$alias] ?? null;
                unset($attributes[$alias]);
            }

            $row->setRawAttributes($attributes, true);
            $row->setRelation('term', $term->newFromBuilder($termAttributes, $row->getConnectionName()));
            $found[(int) $row->getAttribute('term_id').'|'.(string) $row->getAttribute('taxonomy')] = $row;
        }

        return $found;
    }

    /**
     * This item as a CustomLink: the same row and loaded meta, no query.
     */
    private function asCustomLink(): CustomLink
    {
        $link = $this->newRelatedInstance(CustomLink::class);
        $attributes = array_filter(
            $this->getAttributes(),
            static fn (string $key): bool => ! str_starts_with($key, 'pivot_'),
            ARRAY_FILTER_USE_KEY
        );

        $link->exists = true;
        $link->setRawAttributes($attributes, true);

        if ($this->relationLoaded('meta')) {
            $link->setRelation('meta', $this->getRelation('meta'));
        }

        return $link;
    }
}
