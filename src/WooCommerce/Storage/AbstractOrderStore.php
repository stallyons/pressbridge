<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Storage;

use InvalidArgumentException;

/**
 * What both order stores share: the site's price decimals and the lookup in
 * their field map.
 *
 * @internal
 */
abstract class AbstractOrderStore implements OrderStore
{
    /** @var array<string, FieldLocation>|null */
    private ?array $locations = null;

    public function __construct(private int $priceDecimals) {}

    public function priceDecimals(): int
    {
        return $this->priceDecimals;
    }

    public function field(string $public): FieldLocation
    {
        $this->locations ??= $this->map();

        if (! isset($this->locations[$public])) {
            throw new InvalidArgumentException('Unknown order field "'.$public.'"; expected one of: '.implode(', ', self::FIELDS).'.');
        }

        return $this->locations[$public];
    }

    /**
     * Where this store keeps each of FIELDS.
     *
     * @return array<string, FieldLocation>
     */
    abstract protected function map(): array;
}
