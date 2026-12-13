<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        $schedule->command('reminder:invoice')->daily();
        $schedule->command('generate:invoice')->daily();
        // Bills every active tenant's rent once a month. Runs daily so a missed day catches up; it never double-bills.
        $schedule->command('calyx:apply-late-fees')->dailyAt('00:30')->withoutOverlapping();
        $schedule->command('calyx:arrears-reminders')->weeklyOn(1, '08:00')->withoutOverlapping();
        $schedule->command('calyx:bill-rent')->dailyAt('06:00')->withoutOverlapping();
        $schedule->command('calyx:lease-reminders')->dailyAt('07:00')->withoutOverlapping();
    }

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
