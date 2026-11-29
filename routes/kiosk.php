<?php

use App\Http\Controllers\Kiosk\AnalyticsController;
use App\Http\Controllers\Kiosk\AnnouncementController;
use App\Http\Controllers\Kiosk\ChatbotController;
use App\Http\Controllers\Kiosk\DirectoryController;
use App\Http\Controllers\Kiosk\FeedbackController;
use App\Http\Controllers\Kiosk\HomeController;
use App\Http\Controllers\Kiosk\ManualController;
use App\Http\Controllers\Kiosk\MapController;
use App\Http\Controllers\Kiosk\ScreenSaverController;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');

Route::get('directory', [DirectoryController::class, 'index'])->name('directory.index');

Route::prefix('manuals')->name('manuals.')->group(function () {
    Route::get('/', [ManualController::class, 'index'])->name('index');
    Route::get('{slug}', [ManualController::class, 'show'])->name('show');
});

Route::prefix('announcements')->name('announcements.')->group(function () {
    Route::get('/', [AnnouncementController::class, 'index'])->name('index');
    Route::get('{slug}', [AnnouncementController::class, 'show'])->name('show');
});

Route::prefix('maps')->name('maps.')->group(function () {
    Route::get('/', [MapController::class, 'index'])->name('index');
    Route::post('presence', [MapController::class, 'presence'])
        ->middleware('throttle:30,1')
        ->name('presence');
    Route::delete('presence', [MapController::class, 'leave'])
        ->middleware('throttle:30,1')
        ->name('presence.leave');
});

Route::get('screen-saver', [ScreenSaverController::class, 'feed'])->name('screen-saver.feed');

Route::prefix('chatbot')->name('chatbot.')->group(function () {
    Route::post('ask', [ChatbotController::class, 'ask'])
        ->middleware('throttle:20,1')
        ->name('ask');
    Route::patch('logs/{chatbotLog}/feedback', [ChatbotController::class, 'feedback'])
        ->middleware('throttle:20,1')
        ->name('feedback');
});

// Anonymous usage and feedback for Reports & Analytics.
Route::post('analytics/events', [AnalyticsController::class, 'store'])
    ->middleware('throttle:120,1')
    ->name('analytics.events.store');
Route::post('feedback', [FeedbackController::class, 'store'])
    ->middleware('throttle:10,1')
    ->name('feedback.store');
