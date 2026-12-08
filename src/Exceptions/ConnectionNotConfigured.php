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

    public function __construct(string $connection, ?Throwable $previous = null)
    {
        $this->connection = $connection;

        parent::__construct(sprintf(
            'PressBridge connection [%s] is not defined in config/database.php. Set pressbridge.connection or the model\'s $connection.',
            $connection
        ), 0, $previous);
    }

    public function connection(): string
    {
        return $this->connection;
    }
}
