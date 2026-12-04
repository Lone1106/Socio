<?php

declare(strict_types=1);

namespace App\Commands;

use App\Libraries\Maintenance;
use CodeIgniter\CLI\BaseCommand;
use CodeIgniter\CLI\CLI;
use Throwable;

/**
 * The hourly housekeeping (exit dates, recycle bin, clean-up) from a cron job:
 *   php spark socio:maintenance
 * or, for cron managers that only run a script file (e.g. Hetzner konsoleH): php bin/cron.php
 * Without a cron job the housekeeping still runs – triggered by signed-in visitors (see App\Libraries\Maintenance).
 */
class RunMaintenance extends BaseCommand
{
    protected $group       = 'Socio';
    protected $name        = 'socio:maintenance';
    protected $description = 'Runs the housekeeping: exit dates, recycle bin, clean-up.';

    public function run(array $params)
    {
        try {
            $ran = Maintenance::run(Maintenance::CRON_GAP);
        } catch (Throwable $ex) {
            log_error('Maintenance (cron) failed', $ex);
            CLI::error('Maintenance failed: ' . $ex->getMessage());

            return EXIT_ERROR;
        }
        CLI::write($ran ? 'Maintenance done.' : 'Skipped – it ran less than ' . (Maintenance::CRON_GAP / 60) . ' minutes ago.');

        return EXIT_SUCCESS;
    }
}
