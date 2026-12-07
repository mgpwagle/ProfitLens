<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('profitlens:about', function () {
    $this->line('ProfitLens API foundation');
})->purpose('Display ProfitLens API foundation information');
