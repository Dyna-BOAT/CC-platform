<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    /**
     * The Artisan commands provided by your application.
     */
    protected $commands = [
        \App\Console\Commands\ImportPartners::class,
        \App\Console\Commands\FinanceListTables::class,
    ];

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('notify:subcontractor-deadlines')->daily();
        $schedule->command('notify:project-comm-reminders')->dailyAt('08:00');
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
