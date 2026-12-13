<?php

namespace App\Console\Commands;

use App\Services\LateFeeService;
use Illuminate\Console\Command;

class ApplyLateFees extends Command
{
    protected $signature = 'calyx:apply-late-fees {--owner= : Only this owner user id}';

    protected $description = 'Put each tenant\'s late fee on their unpaid overdue invoices (paid invoices are never changed)';

    public function handle(LateFeeService $lateFees)
    {
        $changed = $lateFees->applyAll($this->option('owner') ? (int) $this->option('owner') : null);
        $this->info("Late fees updated on {$changed} invoice(s).");
        return self::SUCCESS;
    }
}
