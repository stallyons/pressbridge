<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model\Builder;

use Stallyons\PressBridge\Model\Builder\PostBuilder;

/**
 * Query scopes for WooCommerce products. type() and typeIn() stay the
 * post-type filters of every post query; the product type (simple,
 * variable...) is filtered with productType() and productTypeIn().
 *
 * @template TModel of \Stallyons\PressBridge\WooCommerce\Model\Product
 *
 * @extends PostBuilder<TModel>
 */
class ProductBuilder extends PostBuilder
{
    /** The taxonomy that holds the product type. */
    private const PRODUCT_TYPE = 'product_type';

    /**
     * Products of the product type with this slug ("simple", "variable",
     * "grouped", "external"...).
     *
     * @return $this
     */
    public function productType(string $slug): static
    {
        return $this->taxonomy(self::PRODUCT_TYPE, $slug);
    }

    /**
     * Products of any of the product types. An empty list matches nothing.
     *
     * @param  array<array-key, string>  $slugs
     * @return $this
     */
    public function productTypeIn(array $slugs): static
    {
        return $this->taxonomy(self::PRODUCT_TYPE, array_values($slugs));
    }
}
