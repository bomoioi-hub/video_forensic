<?php

use App\Http\Controllers\Api\ReadController;
use Illuminate\Support\Facades\Route;

// REST API baca-saja. Token dibuat pengguna di halaman Akun dan mewarisi izin pemiliknya.
Route::prefix('v1')->middleware(['auth:sanctum', 'usable', 'throttle:api'])->controller(ReadController::class)->group(function () {
    Route::get('/me', 'me');
    Route::get('/cases', 'cases')->middleware('can:cases.view');
    Route::get('/cases/{case}', 'case')->middleware('can:cases.view');
    Route::get('/evidence/{evidence}', 'evidence')->middleware('can:evidence.view');
    Route::get('/analyses/{analysis}', 'analysis')->middleware('can:analysis.view');
    Route::get('/analyses/{analysis}/findings', 'findings')->middleware('can:analysis.view');
    Route::get('/reports', 'reports')->middleware('can:reports.view');
});
