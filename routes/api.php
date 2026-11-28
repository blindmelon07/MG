<?php

use App\Http\Controllers\Sync\SyncServerController;
use App\Http\Middleware\AuthenticateSyncToken;
use Illuminate\Support\Facades\Route;

// Kiosk PCs copy the main server's data and send their own changes back.
Route::middleware([AuthenticateSyncToken::class, 'throttle:300,1'])
    ->prefix('sync')
    ->name('sync.')
    ->group(function () {
        Route::get('manifest', [SyncServerController::class, 'manifest'])->name('manifest');
        Route::get('tables/{table}', [SyncServerController::class, 'table'])->name('table');
        Route::get('files', [SyncServerController::class, 'file'])->name('file');
        Route::post('push', [SyncServerController::class, 'push'])->name('push');
    });
