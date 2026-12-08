<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('profitlens:about', static function () {
    fwrite(STDOUT, 'ProfitLens API foundation'.PHP_EOL);
})->purpose('Display ProfitLens API foundation information');


use Illuminate\Support\Facades\Schedule;

Schedule::command('profitlens:files-purge')->dailyAt('02:30')->withoutOverlapping();
