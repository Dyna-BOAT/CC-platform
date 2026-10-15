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
        // Zahteva da na serveru radi `php artisan schedule:run` svaki minut
        // (Docker: servis `scheduler` u docker-compose.yaml).
        $schedule->command('notify:subcontractor-deadlines')
            ->daily()
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/schedule-subcontractor-deadlines.log'));

        $schedule->command('notify:morning-mail-replies')
            ->dailyAt('06:00')
            ->timezone('Europe/Belgrade')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/schedule-morning-mail-replies.log'));

        $schedule->command('notify:project-comm-reminders')
            ->dailyAt('08:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/schedule-project-comm-reminders.log'));

        $schedule->command('notify:tender-submission-deadlines')
            ->dailyAt('08:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/schedule-tender-submission-deadlines.log'));

        $schedule->command('notify:dinamika-realizacija-kasnjenje')
            ->dailyAt('08:00')
            ->withoutOverlapping()
            ->appendOutputTo(storage_path('logs/schedule-dinamika-realizacija-kasnjenje.log'));
    }

    protected function commands(): void
    {
        $this->load(__DIR__ . '/Commands');

        require base_path('routes/console.php');
    }
}
