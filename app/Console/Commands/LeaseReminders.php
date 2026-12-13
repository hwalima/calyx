<?php

namespace App\Console\Commands;

use App\Services\LeaseService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/** Tell owners about leases ending in 60 days, 30 days, and today. */
class LeaseReminders extends Command
{
    protected $signature = 'calyx:lease-reminders';
    protected $description = 'Notify owners of leases ending in 60 and 30 days, and today';

    public function handle(LeaseService $leases): int
    {
        $sent = 0;
        foreach ($leases->endingInDays([60, 30, 0]) as $tenant) {
            try {
                $days = Carbon::today()->diffInDays(Carbon::parse($tenant->lease_end_date), false);
                $name = trim(($tenant->user->first_name ?? '') . ' ' . ($tenant->user->last_name ?? ''));
                $title = $days === 0 ? __('Lease ends today') : __('Lease ends in :n days', ['n' => $days]);
                $body = __(':name\'s lease ends on :date. Renew it or plan the move-out.', [
                    'name' => $name, 'date' => Carbon::parse($tenant->lease_end_date)->format('d M Y'),
                ]);
                addNotification($title, $body, route('owner.leases.index', ['range' => 90]), null, $tenant->owner_user_id, null);
                $sent++;
            } catch (\Throwable $e) {
                report($e);
            }
        }
        $this->info("Lease reminders sent: {$sent}");
        return self::SUCCESS;
    }
}
