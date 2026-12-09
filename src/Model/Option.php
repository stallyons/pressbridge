<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Model;

use Illuminate\Database\QueryException;
use Stallyons\PressBridge\Model;
use Stallyons\PressBridge\Support\Serialization;

/**
 * A row of the WordPress options table: a site setting.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 *
 * @property int $option_id
 * @property string $option_name
 * @property string $option_value
 * @property string $autoload
 * @property-read mixed $value
 */
class Option extends Model
{
    protected $table = 'options';

    protected $primaryKey = 'option_id';

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = [
        'option_name',
        'option_value',
        'autoload',
    ];

    /** @var list<string> */
    protected $appends = ['value'];

    /**
     * The stored value, unserialized when it was serialized. Objects are
     * never instantiated.
     */
    public function getValueAttribute(): mixed
    {
        return Serialization::maybeUnserialize((string) $this->option_value);
    }

    /**
     * Create an option, storing the value the way WordPress does.
     *
     * @param  string|null  $autoload  written only when given, otherwise the column default applies
     *
     * @throws QueryException when the name already exists (unique key)
     */
    public static function add(string $key, mixed $value, ?string $autoload = null): static
    {
        $attributes = [
            'option_name' => $key,
            'option_value' => Serialization::toStorage($value),
        ];

        if ($autoload !== null) {
            $attributes['autoload'] = $autoload;
        }

        $option = static::query()->make($attributes);
        $option->save();

        return $option;
    }

    /**
     * The value of an option, or null when it does not exist.
     */
    public static function get(string $name): mixed
    {
        $option = static::query()->where('option_name', $name)->first();

        return $option === null ? null : $option->value;
    }

    /**
     * @deprecated use asArray()
     *
     * @return array<string, mixed>
     */
    public static function getAll(): array
    {
        return static::asArray();
    }

    /**
     * Option values keyed by name, for all options or only the given names.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    public static function asArray(array $keys = []): array
    {
        $query = static::query();

        if ($keys !== []) {
            $query->whereIn('option_name', $keys);
        }

        $result = [];

        foreach ($query->get() as $option) {
            $result[(string) $option->option_name] = $option->value;
        }

        return $result;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [(string) $this->option_name => $this->value];
    }
}
