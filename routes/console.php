<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('queue:work --stop-when-empty --tries=3')
    ->everyMinute()
    ->withoutOverlapping();

// Kiosk PCs: stay in step with the main server, and keep local backups.
// Windows Task Scheduler runs "php artisan schedule:run" every minute
// (see docs/kiosk-setup.md).
if (filled(config('sync.cloud_url')) && filled(config('sync.token'))) {
    Schedule::command('kiosk:sync')
        ->everyFiveMinutes()
        ->withoutOverlapping(30);

    // A full re-copy each night catches anything a quick sync could miss.
    Schedule::command('kiosk:sync --full')
        ->dailyAt('02:00')
        ->withoutOverlapping(60);
}

if (config('sync.backup.enabled')) {
    Schedule::command('db:backup')
        ->dailyAt('01:00')
        ->withoutOverlapping(60);
}
