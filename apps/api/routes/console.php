<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::useCache('file')->command('backup:create')
    ->dailyAt((string) config('backups.daily_at', '03:00'))
    ->timezone((string) config('app.timezone'))
    ->when(fn (): bool => (bool) config('backups.enabled'))
    ->withoutOverlapping(120)
    ->appendOutputTo(storage_path('logs/backups.log'));

Schedule::command('sync:push')->everyMinute()->when(fn (): bool => config('sync.mode') === 'local')->withoutOverlapping(2)->appendOutputTo(storage_path('logs/sync.log'));

Schedule::command('stock:notify')->everyMinute()->when(fn (): bool => config('sync.mode') !== 'replica')->withoutOverlapping(5)->appendOutputTo(storage_path('logs/stock-alerts.log'));
