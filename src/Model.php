<?php

declare(strict_types=1);

namespace Stallyons\PressBridge;

use Illuminate\Container\Container;
use Illuminate\Contracts\Config\Repository;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model as Eloquent;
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
     * @return string
     */
    public function getConnectionName()
    {
        if (is_string($this->connection) && $this->connection !== '') {
            return $this->connection;
        }

        return self::configuredConnection() ?? self::DEFAULT_CONNECTION;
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
                throw new ConnectionNotConfigured($name, $e);
            }

            throw $e;
        }

        if ($this->tablePrefix === null) {
            return $connection;
        }

        return PrefixedConnections::for($connection, $this->tablePrefix);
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
     * Related PressBridge models read from the same database as this one,
     * unless their class names its own connection.
     *
     * @param  string  $class
     * @return mixed
     */
    protected function newRelatedInstance($class)
    {
        /** @var Eloquent $instance */
        $instance = new $class;

        if ($instance instanceof self && ! $instance->hasOwnConnection()) {
            $instance->setConnection($this->getConnectionName());
        } elseif (! $instance->getConnectionName()) {
            $instance->setConnection($this->connection);
        }

        return $instance;
    }

    private function hasOwnConnection(): bool
    {
        return is_string($this->connection) && $this->connection !== '';
    }

    private static function configuredConnection(): ?string
    {
        $container = Container::getInstance();

        if (! $container->bound('config')) {
            return null;
        }

        /** @var mixed $config Laravel's config repository, or a Fluent under Capsule */
        $config = $container->make('config');

        if (! $config instanceof Repository) {
            return null;
        }

        $name = $config->get('pressbridge.connection');

        return is_string($name) && $name !== '' ? $name : null;
    }
}
