<?php

use App\Http\Controllers as C;
use Illuminate\Support\Facades\Route;

Route::get('/verify/{token}', [C\VerificationController::class, 'show'])->name('verify.show')->middleware('throttle:verify')->where('token', '[A-Za-z0-9]{40}');
Route::post('/verify/{token}', [C\VerificationController::class, 'check'])->name('verify.check')->middleware('throttle:verify')->where('token', '[A-Za-z0-9]{40}');
Route::get('/branding/logo', [C\SettingController::class, 'logo'])->name('branding.logo');

Route::middleware('guest')->group(function () {
    Route::get('/login', [C\AuthController::class, 'show'])->name('login');
    Route::post('/login', [C\AuthController::class, 'login'])->name('login.attempt');
});

Route::middleware(['auth', 'usable'])->group(function () {
    Route::post('/logout', [C\AuthController::class, 'logout'])->name('logout');
    Route::get('/password', [C\AuthController::class, 'editPassword'])->name('password.edit');
    Route::put('/password', [C\AuthController::class, 'updatePassword'])->name('password.update');
    Route::post('/password/tokens', [C\AuthController::class, 'createToken'])->name('tokens.store');
    Route::delete('/password/tokens/{id}', [C\AuthController::class, 'deleteToken'])->name('tokens.destroy')->whereNumber('id');

    Route::get('/', C\DashboardController::class)->name('dashboard');

    Route::middleware('can:cases.view')->controller(C\CaseController::class)->prefix('cases')->name('cases.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::middleware('can:cases.create')->group(function () {
            Route::get('/create', 'create')->name('create');
            Route::post('/', 'store')->name('store');
        });
        Route::get('/{case}', 'show')->name('show');
        Route::middleware('can:cases.update')->group(function () {
            Route::get('/{case}/edit', 'edit')->name('edit');
            Route::put('/{case}', 'update')->name('update');
        });
        Route::post('/{case}/archive', 'archive')->name('archive')->middleware('can:cases.archive');
    });

    Route::middleware('can:evidence.view')->group(function () {
        Route::controller(C\EvidenceController::class)->prefix('evidence')->name('evidence.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/upload', 'create')->name('create')->middleware('can:evidence.upload');
            Route::get('/{evidence}', 'show')->name('show');
            Route::get('/{evidence}/poster', 'poster')->name('poster');
            Route::get('/{evidence}/video', 'video')->name('video');
            Route::post('/{evidence}/verify', 'verify')->name('verify')->middleware('can:evidence.verify');
            Route::post('/{evidence}/transfer', 'transfer')->name('transfer')->middleware('can:evidence.transfer');
            Route::post('/{evidence}/reprocess', 'reprocess')->name('reprocess')->middleware('can:evidence.upload');
        });
        Route::middleware('can:evidence.upload')->controller(C\UploadController::class)->prefix('uploads')->name('uploads.')->group(function () {
            Route::post('/', 'store')->name('store');
            Route::put('/{upload}', 'chunk')->name('chunk');
            Route::post('/{upload}/complete', 'complete')->name('complete');
            Route::delete('/{upload}', 'destroy')->name('destroy');
        });
    });

    Route::middleware('can:analysis.view')->group(function () {
        Route::controller(C\AnalysisController::class)->group(function () {
            Route::get('/analyses', 'index')->name('analyses.index');
            Route::get('/module/{module}', 'module')->name('module')->whereIn('module', ['frames', 'audio', 'deepfake', 'timeline']);
            Route::post('/evidence/{evidence}/analyses', 'store')->name('analyses.store')->middleware('can:analysis.run');
            Route::get('/analyses/{analysis}', 'show')->name('analyses.show');
            Route::get('/analyses/{analysis}/status', 'status')->name('analyses.status');
            Route::get('/analyses/{analysis}/series', 'series')->name('analyses.series');
            Route::get('/analyses/{analysis}/file/{path}', 'file')->name('analyses.file')->where('path', '(charts|ela|frames|thumbs)/[A-Za-z0-9_]+\.(png|jpg)|frames\.csv|audio\.wav');
            Route::post('/analyses/{analysis}/cancel', 'cancel')->name('analyses.cancel')->middleware('can:analysis.run');
            Route::post('/analyses/{analysis}/retry', 'retry')->name('analyses.retry')->middleware('can:analysis.run');
            Route::post('/analyses/{analysis}/findings/{indicator}/note', 'note')->name('findings.note')->middleware('can:analysis.run');
        });
        Route::controller(C\FrameController::class)->prefix('analyses/{analysis}/frames')->name('frames.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/compare', 'compare')->name('compare');
            Route::get('/difference/{a}-{b}.jpg', 'difference')->name('difference')->whereNumber(['a', 'b']);
            Route::get('/{number}', 'show')->name('show')->whereNumber('number');
            Route::get('/{number}.png', 'image')->name('image')->whereNumber('number');
            Route::post('/{number}/bookmark', 'bookmark')->name('bookmark')->whereNumber('number')->middleware('can:analysis.run');
        });
        Route::post('/analyses/{analysis}/assistant', C\AssistantController::class)->name('assistant.ask')->middleware('throttle:assistant');
    });

    Route::middleware('can:reports.view')->controller(C\ReportController::class)->group(function () {
        Route::get('/reports', 'index')->name('reports.index');
        Route::get('/review', 'queue')->name('review.index')->middleware('can:reports.review');
        Route::middleware('can:reports.create')->group(function () {
            Route::get('/analyses/{analysis}/report', 'create')->name('reports.create');
            Route::post('/analyses/{analysis}/report', 'store')->name('reports.store');
            Route::post('/reports/{report}/versions', 'revise')->name('reports.revise');
        });
        Route::get('/reports/{report}', 'show')->name('reports.show');
        Route::get('/reports/{report}/status', 'status')->name('reports.status');
        Route::get('/reports/{report}/v{version}.pdf', 'pdf')->name('reports.pdf')->whereNumber('version');
        Route::post('/reports/{report}/versions/{version}/retry', 'retry')->name('reports.retry')->whereNumber('version');
        Route::post('/reports/{report}/transition', 'transition')->name('reports.transition');
        Route::post('/reports/{report}/comment', 'comment')->name('reports.comment')->middleware('can:reports.review');
    });

    Route::middleware('can:custody.view')->controller(C\CustodyController::class)->group(function () {
        Route::get('/custody', 'index')->name('custody.index');
        Route::post('/custody/verify', 'verify')->name('custody.verify');
        Route::get('/custody/export', 'export')->name('custody.export');
    });

    Route::middleware('can:users.investigators')->controller(C\UserController::class)->prefix('users')->name('users.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{user}', 'update')->name('update');
        Route::post('/{user}/reset', 'resetPassword')->name('reset');
        Route::put('/roles/permissions', 'permissions')->name('permissions')->middleware('can:roles.manage');
    });

    Route::prefix('settings')->name('settings.')->group(function () {
        Route::middleware('can:settings.manage')->controller(C\SettingController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::put('/', 'update')->name('update');
        });
        Route::middleware('can:models.manage')->controller(C\ModelController::class)->group(function () {
            Route::post('/models/sync', 'sync')->name('models.sync');
            Route::post('/models/{model}/toggle', 'toggle')->name('models.toggle');
        });
        Route::middleware('can:database.manage')->controller(C\DatabaseController::class)->group(function () {
            Route::get('/database', 'index')->name('database');
            Route::post('/database/backup', 'backup')->name('database.backup');
        });
        Route::middleware('can:audit.view')->controller(C\AuditController::class)->group(function () {
            Route::get('/audit', 'index')->name('audit');
            Route::post('/audit/verify', 'verify')->name('audit.verify');
            Route::get('/logs', 'logs')->name('logs');
        });
    });
});
