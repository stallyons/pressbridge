<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\WooCommerce\Storage;

use DateTimeZone;
use InvalidArgumentException;

/**
 * What both order stores share: the site's price decimals and timezone,
 * the qualified columns and the lookup in their field map.
 *
 * @internal
 */
abstract class AbstractOrderStore implements OrderStore
{
    /** @var array<string, FieldLocation>|null */
    private ?array $locations = null;

    private DateTimeZone $timezone;

    /**
     * @param  DateTimeZone|null  $timezone  the site's timezone; null means UTC
     */
    public function __construct(private int $priceDecimals, ?DateTimeZone $timezone = null)
    {
        $this->timezone = $timezone ?? new DateTimeZone('UTC');
    }

    public function priceDecimals(): int
    {
        return $this->priceDecimals;
    }

    public function timezone(): DateTimeZone
    {
        return $this->timezone;
    }

    public function qualifiedKeyName(): string
    {
        return $this->table().'.'.$this->keyName();
    }

    public function qualifiedStatusColumn(): string
    {
        return $this->table().'.'.$this->statusColumn();
    }

    public function qualifiedDateCreatedColumn(): string
    {
        return $this->table().'.'.$this->dateCreatedColumn();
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
