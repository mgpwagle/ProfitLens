<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('profitlens:about', static function () {
    fwrite(STDOUT, 'ProfitLens API foundation'.PHP_EOL);
})->purpose('Display ProfitLens API foundation information');

Schedule::command('profitlens:files-purge')->dailyAt('02:30')->withoutOverlapping();
