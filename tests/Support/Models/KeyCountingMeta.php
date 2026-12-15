<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Tests\Support\Models;

use Stallyons\PressBridge\Model\Meta\PostMeta;

/**
 * A post meta row that counts how often any row's meta_key is read.
 */
final class KeyCountingMeta extends PostMeta
{
    public static int $keyReads = 0;

    public static function make(string $key, string $value): self
    {
        $meta = new self;
        $meta->setRawAttributes(['meta_key' => $key, 'meta_value' => $value], true);

        return $meta;
    }

    /**
     * @param  string  $key
     */
    public function getAttribute($key): mixed
    {
        if ($key === 'meta_key') {
            self::$keyReads++;
        }

        return parent::getAttribute($key);
    }
}
