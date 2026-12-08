<?php

declare(strict_types=1);

namespace Stallyons\PressBridge;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model as Eloquent;
use Illuminate\Database\Query\Builder as QueryBuilder;
use InvalidArgumentException;
use Stallyons\PressBridge\Exceptions\ConnectionNotConfigured;
use Stallyons\PressBridge\Support\PrefixedConnections;

/**
 * Base class of every PressBridge model.
 *
 * Portions adapted from Corcel (MIT), see THIRD_PARTY_NOTICES.md
 */
abstract class Model extends Eloquent
{
    /** The connection used when neither the model nor the config names one. */
    public const DEFAULT_CONNECTION = 'wordpress';

    /**
     * Table prefix for this model, when it differs from the connection's prefix.
     */
    protected ?string $tablePrefix = null;

    /**
     * The model's own $connection, else pressbridge.connection (null there
     * means the app's default connection, as in Corcel), else "wordpress".
     *
     * @return string|null
     */
    public function getConnectionName()
    {
        if (is_string($this->connection) && $this->connection !== '') {
            return $this->connection;
        }

        $config = self::config();

        if ($config !== null && $config->has('pressbridge.connection')) {
            $name = $config->get('pressbridge.connection');

            return is_string($name) && $name !== '' ? $name : null;
        }

        return self::DEFAULT_CONNECTION;
    }

    /**
     * @return Connection
     */
    public function getConnection()
    {
        $name = $this->getConnectionName();

        try {
            $connection = static::resolveConnection($name);
        } catch (InvalidArgumentException $e) {
            if (str_starts_with($e->getMessage(), 'Database connection [')) {
                throw new ConnectionNotConfigured($name ?? 'default', $e);
            }

            throw $e;
        }

        return $connection;
    }

    /**
     * Queries run on the model's connection; a model with its own table prefix
     * only swaps in a grammar that writes that prefix.
     *
     * @return QueryBuilder
     */
    protected function newBaseQueryBuilder()
    {
        $connection = $this->getConnection();

        if ($this->tablePrefix === null || $this->tablePrefix === $connection->getTablePrefix()) {
            return $connection->query();
        }

        return new QueryBuilder(
            $connection,
            PrefixedConnections::grammar($connection, $this->tablePrefix),
            $connection->getPostProcessor()
        );
    }

    /**
     * The table prefix this model's queries use.
     */
    public function getTablePrefix(): string
    {
        return $this->tablePrefix ?? $this->getConnection()->getTablePrefix();
    }

    /**
     * Use another table prefix for this model (null: the connection's prefix).
     * Set it on the class ($tablePrefix) for it to reach related models and
     * queued jobs; a prefix set here applies to this instance and the models
     * it loads.
     *
     * @return $this
     */
    public function setTablePrefix(?string $prefix): static
    {
        $this->tablePrefix = $prefix;

        return $this;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @param  bool  $exists
     * @return static
     */
    public function newInstance($attributes = [], $exists = false)
    {
        $model = parent::newInstance($attributes, $exists);
        $model->setTablePrefix($this->tablePrefix);

        return $model;
    }

    /**
     * Related PressBridge models read from the same database as this one
     * (connection and table prefix), unless their class names its own.
     *
     * @template TRelated of Eloquent
     *
     * @param  class-string<TRelated>  $class
     * @return TRelated
     */
    protected function newRelatedInstance($class)
    {
        $instance = new $class;

        if ($instance instanceof self && ! $instance->hasOwnConnection()) {
            $instance->setConnection($this->getConnectionName());

            // A class that declares its own prefix keeps it; the others follow this model.
            if ($this->tablePrefix !== null && $instance->tablePrefix === null) {
                $instance->setTablePrefix($this->tablePrefix);
            }
        } elseif (! $instance->getConnectionName()) {
            $instance->setConnection($this->connection);
        }

        return $instance;
    }

    private function hasOwnConnection(): bool
    {
        return is_string($this->connection) && $this->connection !== '';
    }

    protected static function config(): ?Repository
    {
        $container = Container::getInstance();

        if (! $container->bound('config')) {
            return null;
        }

        /** @var mixed $config Laravel's config repository, or a Fluent under Capsule */
        $config = $container->make('config');

        return $config instanceof Repository ? $config : null;
    }
}
