<?php

namespace App\Console\Commands;

use App\LocalMaintenance;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:enable-local-maintenance')]
#[Description('Enable destructive local Inventory maintenance for eight hours without changing database records')]
class EnableLocalMaintenance extends Command
{
    public function handle(LocalMaintenance $maintenance): int
    {
        $identity = $maintenance->identity();
        if (! config('local-maintenance.enabled') || ! $this->input->isInteractive()) {
            $this->error('Set INVENTORY_LOCAL_MAINTENANCE=true locally and run this command interactively.');

            return self::FAILURE;
        }
        $this->warn('Enabling irreversible cleanup for '.$identity['database'].' on '.$identity['host'].':'.$identity['port'].'. No data is deleted by this command.');
        if ($this->ask('Type the exact database name') !== $identity['database']) {
            $this->error('Database name did not match. Nothing enabled.');

            return self::FAILURE;
        }
        $maintenance->enable($identity);
        $this->info('Local maintenance enabled for eight hours. Review and confirm each deletion in the application.');

        return self::SUCCESS;
    }
}
