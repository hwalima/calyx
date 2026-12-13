<?php

namespace App\Console\Commands;

use App\Services\ArrearsService;
use Illuminate\Console\Command;

class ArrearsReminders extends Command
{
    protected $signature = 'calyx:arrears-reminders';

    protected $description = 'Weekly: email each active tenant in arrears their overdue invoices (only for owners who switched it on in Arrears)';

    public function handle(ArrearsService $arrears)
    {
        $this->info('Arrears emails sent: ' . $arrears->weeklyRun());
        return self::SUCCESS;
    }
}
