<?php

declare(strict_types=1);

namespace Stallyons\PressBridge\Laravel\Console;

use Illuminate\Console\Command;
use Stallyons\PressBridge\Diagnostics\Check;
use Stallyons\PressBridge\Diagnostics\Doctor;

/**
 * php artisan pressbridge:doctor: a read-only report on the WordPress
 * database connection. Exits 0 when no check fails, otherwise 1.
 */
class DoctorCommand extends Command
{
    /** @var string */
    protected $signature = 'pressbridge:doctor {--connection= : The database connection to check (default: the one PressBridge models use)}';

    /** @var string */
    protected $description = 'Check the WordPress database connection, tables and data formats (read-only; never prints secrets)';

    /**
     * Prints the doctor report as a table. Returns 1 when a check failed,
     * otherwise 0.
     */
    public function handle(): int
    {
        $connection = $this->option('connection');
        $report = (new Doctor)->run(is_string($connection) && $connection !== '' ? $connection : null);

        $rows = array_map(static fn (Check $check): array => [$check->name(), strtoupper($check->status()), $check->detail()], $report->checks());
        $this->table(['Check', 'Status', 'Detail'], $rows);

        return $report->passed() ? 0 : 1;
    }
}
