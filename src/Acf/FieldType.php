<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Acf;

use Illuminate\Database\Eloquent\Model;

/**
 * A custom ACF field type: turns a stored value into what `$model->acf`
 * returns. Register it with `Acf::registerType('table', TableType::class)`.
 */
interface FieldType
{
    /**
     * The typed value.
     *
     * @param  mixed  $raw  the stored meta value, already unserialized safely, or null when the row is missing
     * @param  array<array-key, mixed>|null  $field  the field definition, or null when none was found
     * @param  Model  $owner  the post, term, user or comment the value belongs to
     */
    public function cast(mixed $raw, ?array $field, Model $owner, AdvancedCustomFields $reader): mixed;
}
