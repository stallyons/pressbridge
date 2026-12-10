<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Model\Builder;

use Illuminate\Database\Connection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use Stallyons\PressBridge\Model\Builder\PostBuilder;
use Stallyons\PressBridge\Support\ContainerConfig;
use Stallyons\PressBridge\Support\RuntimeCapabilities;
use Stallyons\PressBridge\WooCommerce\Model\Product;
use WeakMap;

/**
 * Query scopes for WooCommerce products. type() and typeIn() stay the
 * post-type filters of every post query; the product type (simple,
 * variable...) is filtered with productType() and productTypeIn().
 *
 * priceBetween(), inStock(), stockStatus() and onSale() read WooCommerce's
 * product lookup table (wc_product_meta_lookup, WooCommerce 3.6+) when the
 * site has it, and the product meta otherwise. The table holds what
 * WooCommerce saved with the product: a scheduled sale that started or
 * ended since then shows there as it was. The meta path applies sale
 * schedules at the current time. withoutLookupTable() or the setting
 * pressbridge.woocommerce.lookup_table = false picks the meta path.
 *
 * @template TModel of \Stallyons\PressBridge\WooCommerce\Model\Product
 *
 * @extends PostBuilder<TModel>
 */
class ProductBuilder extends PostBuilder
{
    /** The taxonomy that holds the product type. */
    private const PRODUCT_TYPE = 'product_type';

    /** WooCommerce's product lookup table, without the prefix. */
    private const LOOKUP_TABLE = 'wc_product_meta_lookup';

    private const CONFIG_KEY = 'pressbridge.woocommerce.lookup_table';

    /**
     * Whether the lookup table exists, per connection and table prefix.
     *
     * @var WeakMap<Connection, array<string, bool>>|null
     */
    private static ?WeakMap $lookupTables = null;

    /** False once withoutLookupTable() is called. */
    private bool $lookupTable = true;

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

    /**
     * The price filters below read the product meta, even when the site has
     * the lookup table. Call it before them: each filter picks its source
     * when it is added.
     *
     * @return $this
     */
    public function withoutLookupTable(): static
    {
        $this->lookupTable = false;

        return $this;
    }

    /**
     * Products whose price range overlaps $min to $max (both included). A
     * simple product's range is its current price; a variable or grouped
     * product's runs from its lowest to its highest current price. Products
     * without a price never match. Bounds are numbers or numeric strings.
     *
     * @return $this
     *
     * @throws InvalidArgumentException when a bound is not a finite number or $min > $max
     */
    public function priceBetween(int|float|string $min, int|float|string $max): static
    {
        $low = self::bound($min, 'min');
        $high = self::bound($max, 'max');

        if ($low > $high) {
            throw new InvalidArgumentException("priceBetween(): the minimum ({$low}) is above the maximum ({$high}).");
        }

        $postKey = $this->getModel()->qualifyColumn('ID');

        if ($this->usesLookupTable()) {
            return $this->whereExists(static function (QueryBuilder $query) use ($postKey, $low, $high): void {
                $query->selectRaw('1')
                    ->from(self::LOOKUP_TABLE)
                    ->whereColumn(self::LOOKUP_TABLE.'.product_id', $postKey)
                    ->where(self::LOOKUP_TABLE.'.max_price', '>=', $low)
                    ->where(self::LOOKUP_TABLE.'.min_price', '<=', $high);
            });
        }

        // WooCommerce keeps one _price row per distinct price on a variable
        // or grouped product, so their lowest and highest are the range.
        return $this->whereExists(static function (QueryBuilder $query) use ($postKey, $low, $high): void {
            $value = self::number($query, 'postmeta.meta_value');

            $query->selectRaw('1')
                ->from('postmeta')
                ->whereColumn('postmeta.post_id', $postKey)
                ->where('postmeta.meta_key', '_price')
                ->whereRaw(self::filled($query, 'postmeta.meta_value'))
                ->groupBy('postmeta.post_id')
                ->havingRaw("MIN({$value}) <= (? + 0)", [$high])
                ->havingRaw("MAX({$value}) >= (? + 0)", [$low]);
        });
    }

    /**
     * Products whose stock status is "instock". "onbackorder" does not
     * count, as with the in_stock attribute.
     *
     * @return $this
     */
    public function inStock(): static
    {
        return $this->stockStatus('instock');
    }

    /**
     * Products with any of these stock statuses ("instock", "outofstock",
     * "onbackorder"...). An empty list matches nothing.
     *
     * @param  string|array<array-key, string>  $status
     * @return $this
     *
     * @throws InvalidArgumentException when a status is empty
     */
    public function stockStatus(string|array $status): static
    {
        $statuses = [];

        foreach ((array) $status as $value) {
            if ($value === '') {
                throw new InvalidArgumentException('stockStatus(): a status cannot be empty.');
            }

            $statuses[] = $value;
        }

        $postKey = $this->getModel()->qualifyColumn('ID');

        if ($this->usesLookupTable()) {
            return $this->whereExists(static function (QueryBuilder $query) use ($postKey, $statuses): void {
                $query->selectRaw('1')
                    ->from(self::LOOKUP_TABLE)
                    ->whereColumn(self::LOOKUP_TABLE.'.product_id', $postKey)
                    ->whereIn(self::LOOKUP_TABLE.'.stock_status', $statuses);
            });
        }

        return $this->whereExists(static function (QueryBuilder $query) use ($postKey, $statuses): void {
            $query->selectRaw('1')
                ->from('postmeta')
                ->whereColumn('postmeta.post_id', $postKey)
                ->where('postmeta.meta_key', '_stock_status')
                ->whereIn('postmeta.meta_value', $statuses);
        });
    }

    /**
     * Products on sale. A variable product is on sale when one of its
     * published variations is.
     *
     * From the lookup table: the product's row, or a published variation's
     * row, is marked on sale. From the meta: the rule of the on_sale
     * attribute, at the time Product::saleTime() gives (the sale price is
     * below the regular price, compared as numbers, and now is inside the
     * schedule when there is one; a variable product without a regular
     * price of its own is on sale when a published variation is).
     *
     * @return $this
     */
    public function onSale(): static
    {
        $postKey = $this->getModel()->qualifyColumn('ID');

        if ($this->usesLookupTable()) {
            return $this->where(static function (self $query) use ($postKey): void {
                $query->whereExists(static function (QueryBuilder $sub) use ($postKey): void {
                    $sub->selectRaw('1')
                        ->from(self::LOOKUP_TABLE)
                        ->whereColumn(self::LOOKUP_TABLE.'.product_id', $postKey)
                        ->where(self::LOOKUP_TABLE.'.onsale', 1);
                })->orWhere(static function (self $variable) use ($postKey): void {
                    $variable->productType('variable')
                        ->whereExists(static function (QueryBuilder $sub) use ($postKey): void {
                            self::publishedVariations($sub, $postKey)
                                ->join(self::LOOKUP_TABLE, self::LOOKUP_TABLE.'.product_id', '=', 'variations.ID')
                                ->where(self::LOOKUP_TABLE.'.onsale', 1);
                        });
                });
            });
        }

        $now = Product::saleTime();

        return $this->where(static function (self $query) use ($postKey, $now): void {
            $query->where(static function (self $own) use ($postKey, $now): void {
                self::onSaleByMeta($own->getQuery(), $postKey, $now);
            })->orWhere(static function (self $variable) use ($postKey, $now): void {
                $variable->productType('variable')
                    ->whereNotExists(static function (QueryBuilder $sub) use ($postKey): void {
                        $sub->selectRaw('1')
                            ->from('postmeta')
                            ->whereColumn('postmeta.post_id', $postKey)
                            ->where('postmeta.meta_key', '_regular_price')
                            ->whereRaw(self::filled($sub, 'postmeta.meta_value'));
                    })
                    ->whereExists(static function (QueryBuilder $sub) use ($postKey, $now): void {
                        self::publishedVariations($sub, $postKey);
                        self::onSaleByMeta($sub, 'variations.ID', $now);
                    });
            });
        });
    }

    /**
     * Forgets which sites have the lookup table, for tests or after
     * WooCommerce creates the table.
     */
    public static function forgetLookupTables(): void
    {
        self::$lookupTables = null;
    }

    /**
     * Whether the filters read the lookup table: not turned off here or in
     * the setting, and the table exists on the model's connection and
     * prefix (checked once per connection and prefix).
     */
    private function usesLookupTable(): bool
    {
        if (! $this->lookupTable) {
            return false;
        }

        $config = ContainerConfig::repository();
        /** @var mixed $setting */
        $setting = $config?->get(self::CONFIG_KEY);

        if ($setting !== null && ! (bool) $setting) {
            return false;
        }

        $model = $this->getModel();
        $connection = $model->getConnection();
        $prefix = $model->getTablePrefix();

        self::$lookupTables ??= new WeakMap;
        $known = self::$lookupTables[$connection] ?? [];

        if (! isset($known[$prefix])) {
            $known[$prefix] = RuntimeCapabilities::tableExists($connection, $prefix.self::LOOKUP_TABLE);
            self::$lookupTables[$connection] = $known;
        }

        return $known[$prefix];
    }

    /**
     * The meta rule of a product's or variation's own sale, added to the
     * query: the sale price is below the regular price (both filled in),
     * and no schedule date excludes $now.
     */
    private static function onSaleByMeta(QueryBuilder $query, string $postKey, int $now): void
    {
        $query->whereExists(static function (QueryBuilder $sub) use ($postKey): void {
            $sub->selectRaw('1')
                ->from('postmeta as sale')
                ->join('postmeta as regular', 'regular.post_id', '=', 'sale.post_id')
                ->whereColumn('sale.post_id', $postKey)
                ->where('sale.meta_key', '_sale_price')
                ->where('regular.meta_key', '_regular_price')
                ->whereRaw(self::filled($sub, 'sale.meta_value'))
                ->whereRaw(self::filled($sub, 'regular.meta_value'))
                ->whereRaw(self::number($sub, 'sale.meta_value').' < '.self::number($sub, 'regular.meta_value'));
        });

        foreach (['_sale_price_dates_from' => '>', '_sale_price_dates_to' => '<'] as $key => $outside) {
            $query->whereNotExists(static function (QueryBuilder $sub) use ($postKey, $key, $outside, $now): void {
                $sub->selectRaw('1')
                    ->from('postmeta as schedule')
                    ->whereColumn('schedule.post_id', $postKey)
                    ->where('schedule.meta_key', $key)
                    ->whereRaw(self::filled($sub, 'schedule.meta_value'))
                    ->whereRaw(self::number($sub, 'schedule.meta_value')." {$outside} ?", [$now]);
            });
        }
    }

    /**
     * Selects the published variations of the product in $postKey,
     * aliased "variations".
     */
    private static function publishedVariations(QueryBuilder $query, string $postKey): QueryBuilder
    {
        return $query->selectRaw('1')
            ->from('posts as variations')
            ->whereColumn('variations.post_parent', $postKey)
            ->where('variations.post_type', 'product_variation')
            ->where('variations.post_status', 'publish');
    }

    /**
     * SQL that reads a stored value as a number (MySQL, MariaDB and SQLite
     * all convert a numeric string this way).
     *
     * @return literal-string&non-falsy-string
     */
    private static function number(QueryBuilder $query, string $column): string
    {
        // Grammar-wrapped column names only; values stay in the bindings.
        /** @var literal-string&non-falsy-string $sql */
        $sql = '('.$query->getGrammar()->wrap($column).' + 0)';

        return $sql;
    }

    /**
     * SQL that is true when a stored value is not empty.
     *
     * @return literal-string&non-falsy-string
     */
    private static function filled(QueryBuilder $query, string $column): string
    {
        // Grammar-wrapped column names only; values stay in the bindings.
        /** @var literal-string&non-falsy-string $sql */
        $sql = 'TRIM('.$query->getGrammar()->wrap($column).") <> ''";

        return $sql;
    }

    /**
     * A price bound as a number.
     */
    private static function bound(int|float|string $value, string $name): int|float
    {
        if (is_string($value)) {
            $value = trim($value);

            if (! is_numeric($value)) {
                throw new InvalidArgumentException("priceBetween(): the {$name} must be a number, got \"{$value}\".");
            }

            $value = $value + 0;
        }

        if (is_float($value) && ! is_finite($value)) {
            throw new InvalidArgumentException("priceBetween(): the {$name} must be a finite number.");
        }

        return $value;
    }
}
