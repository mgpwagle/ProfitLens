<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('profitlens:about', static function () {
    fwrite(STDOUT, 'ProfitLens API foundation'.PHP_EOL);
})->purpose('Display ProfitLens API foundation information');
