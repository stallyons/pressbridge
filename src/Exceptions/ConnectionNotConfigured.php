<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Exceptions;

use InvalidArgumentException;
use Throwable;

/**
 * The database connection a PressBridge model asked for does not exist.
 */
class ConnectionNotConfigured extends InvalidArgumentException
{
    private string $connection;

    /**
     * @param  string  $connection  the connection name that is missing from config/database.php
     */
    public function __construct(string $connection, ?Throwable $previous = null)
    {
        $this->connection = $connection;

        parent::__construct(sprintf(
            'PressBridge connection [%s] is not defined in config/database.php. Set pressbridge.connection or the model\'s $connection.',
            $connection
        ), 0, $previous);
    }

    /**
     * The connection name that was asked for.
     */
    public function connection(): string
    {
        return $this->connection;
    }
}
