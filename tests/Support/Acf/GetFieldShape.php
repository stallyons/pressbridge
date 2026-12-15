<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Acf;

use Illuminate\Support\Collection;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\Value\Group;
use Stallyons\PressBridge\Acf\Value\Layout;
use Stallyons\PressBridge\Model\Post;
use Stallyons\PressBridge\Model\Term;
use Stallyons\PressBridge\Model\User;

/**
 * Turns a PressBridge ACF value into the shape get_field() returns, as the
 * acf-pro fixture manifest records it:
 *
 * - a flexible layout (a Group with layout()) → ['acf_fc_layout' => name] + values;
 * - a row or group → its values;
 * - a Collection (rows, layouts, gallery items, models) → array, keys kept;
 * - an image or file → the attachment ID;
 * - a post, term or user → ['class' => 'WP_Post'|'WP_Term'|'WP_User', 'id' => ...];
 * - an int or float → string (get_field() returns stored numbers as strings).
 */
final class GetFieldShape
{
    public static function of(mixed $value): mixed
    {
        $shape = self::shallow($value);

        return self::holdsValues($value) && is_array($shape) ? array_map([self::class, 'of'], $shape) : $shape;
    }

    /**
     * Whether the value holds other values to shape (a row, group, layout,
     * Collection or array), as opposed to a value shaped whole.
     */
    public static function holdsValues(mixed $value): bool
    {
        return $value instanceof Group || $value instanceof Collection || is_array($value);
    }

    /**
     * The shape of the value itself. The values a row, group, Collection or
     * array holds are left as they are (of() shapes every level).
     */
    public static function shallow(mixed $value): mixed
    {
        if ($value instanceof Layout) {
            return ['acf_fc_layout' => $value->layout()] + $value->toArray();
        }

        if ($value instanceof Group) {
            return $value->toArray();
        }

        if ($value instanceof Collection) {
            return $value->all();
        }

        if ($value instanceof Image || $value instanceof File) {
            return (int) $value->attachment->getKey();
        }

        if ($value instanceof Post) {
            return ['class' => 'WP_Post', 'id' => (int) $value->getKey()];
        }

        if ($value instanceof Term) {
            return ['class' => 'WP_Term', 'id' => (int) $value->getKey()];
        }

        if ($value instanceof User) {
            return ['class' => 'WP_User', 'id' => (int) $value->getKey()];
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return $value;
    }
}
