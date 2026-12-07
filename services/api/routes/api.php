<?php

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Throwable;

Route::get('/v1/health/live', function () {
    return response()->json([
        'status' => 'ok',
        'service' => 'profitlens-api',
    ]);
});

Route::get('/v1/health/ready', function () {
    try {
        DB::select('SELECT 1');

        return response()->json([
            'status' => 'ready',
            'checks' => ['database' => 'ok'],
        ]);
    } catch (Throwable) {
        return response()->json([
            'status' => 'not_ready',
            'checks' => ['database' => 'unavailable'],
        ], 503);
    }
});
