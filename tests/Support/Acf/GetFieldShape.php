<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Acf;

use Illuminate\Support\Collection;
use Stallyons\PressBridge\Acf\Field\File;
use Stallyons\PressBridge\Acf\Field\Image;
use Stallyons\PressBridge\Acf\Value\Group;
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
        if ($value instanceof Group) {
            $values = array_map([self::class, 'of'], $value->toArray());

            if (method_exists($value, 'layout')) {
                return ['acf_fc_layout' => $value->layout()] + $values;
            }

            return $values;
        }

        if ($value instanceof Collection) {
            return array_map([self::class, 'of'], $value->all());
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

        if (is_array($value)) {
            return array_map([self::class, 'of'], $value);
        }

        return $value;
    }
}
