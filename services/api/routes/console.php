<?php

use Illuminate\Support\Facades\Artisan;

Artisan::command('profitlens:about', function () {
    /** @var \\Illuminate\\Console\\Command $this */
    $this->line('ProfitLens API foundation');
})->purpose('Display ProfitLens API foundation information');
