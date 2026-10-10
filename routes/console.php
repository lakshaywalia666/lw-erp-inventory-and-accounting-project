<?php

use App\Services\Settings\BusinessSettings;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::call(function (): void {
    app(BusinessSettings::class)->putMany(['cron_last_run_at' => now()->toIso8601String()]);
})->everyMinute()->name('cron-heartbeat')->withoutOverlapping();

Schedule::command('app:backup --type=database')->dailyAt('02:00')->name('daily-private-backup')->withoutOverlapping();
Schedule::command('app:integrity-check')->dailyAt('03:00')->name('daily-integrity-check')->withoutOverlapping();
