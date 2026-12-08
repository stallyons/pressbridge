<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Media;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use Stallyons\PressBridge\Model;

/**
 * Builds public URLs for files in the uploads folder.
 *
 * @internal
 */
final class UploadUrl
{
    private const DEFAULT_PATH = '/wp-content/uploads';

    /** @var array<string, array<string, string>> */
    private static array $options = [];

    private static ?string $globalOverride = null;

    /** @var array<string, string> */
    private static array $connectionOverrides = [];

    /**
     * The full URL of a file path relative to the uploads folder.
     */
    public static function for(Model $model, string $file): string
    {
        if (preg_match('#^https?://#i', $file) === 1) {
            return $file;
        }

        return rtrim(self::base($model), '/').'/'.ltrim($file, '/');
    }

    public static function base(Model $model): string
    {
        $connection = self::connectionName($model);

        $configured = self::$connectionOverrides[$connection] ?? self::$globalOverride ?? self::configured($connection);

        if ($configured !== null) {
            return $configured;
        }

        $options = self::options($model, $connection);

        $urlPath = $options['upload_url_path'] ?? '';
        if ($urlPath !== '') {
            return $urlPath;
        }

        $siteUrl = rtrim($options['siteurl'] ?? '', '/');
        $path = $options['upload_path'] ?? '';

        if ($path !== ''
            && $path !== 'wp-content/uploads'
            && ! str_starts_with($path, '/')
            && preg_match('#^[A-Za-z]:#', $path) !== 1
        ) {
            return $siteUrl.'/'.ltrim(str_replace('\\', '/', $path), '/');
        }

        return $siteUrl.self::DEFAULT_PATH;
    }

    /**
     * Set the uploads base URL by hand. A null connection applies to every
     * connection; a null URL clears that scope.
     */
    public static function override(?string $url, ?string $connection = null): void
    {
        $url = $url === '' ? null : $url;

        if ($connection === null) {
            self::$globalOverride = $url;

            return;
        }

        if ($url === null) {
            unset(self::$connectionOverrides[$connection]);

            return;
        }

        self::$connectionOverrides[$connection] = $url;
    }

    /**
     * Forget the site options read so far.
     */
    public static function flush(): void
    {
        self::$options = [];
    }

    /**
     * Forget every override (global and per connection) and the site
     * options read so far.
     *
     * @internal For test suites.
     */
    public static function reset(): void
    {
        self::$globalOverride = null;
        self::$connectionOverrides = [];
        self::$options = [];
    }

    private static function connectionName(Model $model): string
    {
        $name = $model->getConnectionName();

        if ($name === null) {
            $name = $model->getConnection()->getName() ?? '';
        }

        return $name;
    }

    private static function configured(string $connection): ?string
    {
        $container = Container::getInstance();

        if (! $container->bound('config')) {
            return null;
        }

        /** @var mixed $config */
        $config = $container->make('config');

        if (! $config instanceof Repository) {
            return null;
        }

        $value = $config->get('pressbridge.media.base_url');

        if (is_array($value)) {
            $value = $value[$connection] ?? null;
        }

        return is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * @return array<string, string>
     */
    private static function options(Model $model, string $connection): array
    {
        $key = implode("\0", [$connection, $model->getTablePrefix(), (string) $model->getConnection()->getDatabaseName()]);

        if (! isset(self::$options[$key])) {
            // A new query from the model's base query keeps the model's own
            // table prefix (a per-model prefix swaps the query grammar).
            $rows = $model->newModelQuery()->getQuery()->newQuery()->from('options')
                ->whereIn('option_name', ['siteurl', 'upload_url_path', 'upload_path'])
                ->get(['option_name', 'option_value']);

            $found = [];
            foreach ($rows as $row) {
                $found[(string) $row->option_name] = trim((string) $row->option_value);
            }

            self::$options[$key] = $found;
        }

        return self::$options[$key];
    }
}
