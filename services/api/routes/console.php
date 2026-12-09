<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Log;

Artisan::command('profitlens:about', static function () {
    fwrite(STDOUT, 'ProfitLens API foundation'.PHP_EOL);
})->purpose('Display ProfitLens API foundation information');

Schedule::command('profitlens:files-purge')->dailyAt('02:30')->withoutOverlapping();
Schedule::command('profitlens:outbox-publish --limit=50 --lease-seconds=60')->everyMinute()->withoutOverlapping();

Schedule::command('profitlens:queue-health --max-pending=100 --max-age=300')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->onFailure(static function (): void {
        Log::critical('ops.queue_health.scheduled_check_failed');
    });
