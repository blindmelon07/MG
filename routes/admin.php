<?php

use App\Http\Controllers\Admin\AdvisoryController;
use App\Http\Controllers\Admin\AnnouncementController;
use App\Http\Controllers\Admin\AnnouncementMediaController;
use App\Http\Controllers\Admin\CampusLocationController;
use App\Http\Controllers\Admin\CampusPanoramaController;
use App\Http\Controllers\Admin\ChatbotFaqController;
use App\Http\Controllers\Admin\CourseController;
use App\Http\Controllers\Admin\DirectoryEntryController;
use App\Http\Controllers\Admin\FloorPlanController;
use App\Http\Controllers\Admin\GradeAuditController;
use App\Http\Controllers\Admin\GradeController;
use App\Http\Controllers\Admin\GradeImportController;
use App\Http\Controllers\Admin\KioskPositionController;
use App\Http\Controllers\Admin\KioskThemeController;
use App\Http\Controllers\Admin\ManualCategoryController;
use App\Http\Controllers\Admin\ManualController;
use App\Http\Controllers\Admin\ManualMediaController;
use App\Http\Controllers\Admin\MapReferencePointController;
use App\Http\Controllers\Admin\ReportController;
use App\Http\Controllers\Admin\SchoolYearController;
use App\Http\Controllers\Admin\ScreenSaverController;
use App\Http\Controllers\Admin\SectionController;
use App\Http\Controllers\Admin\StudentController;
use App\Http\Controllers\Admin\StudentCredentialController;
use App\Http\Controllers\Admin\StudentImportController;
use App\Http\Controllers\Admin\SubjectController;
use App\Http\Controllers\Admin\SuspensionNoticeController;
use App\Http\Controllers\Admin\TeachingAssignmentController;
use App\Http\Controllers\Admin\UserController;
use App\Http\Controllers\Admin\UserTwoFactorController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', 'verified', 'two_factor'])->prefix('admin')->name('admin.')->group(function () {
    Route::middleware('role:admin')->group(function () {
        Route::resource('manual-categories', ManualCategoryController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('manuals', ManualController::class)
            ->except(['show']);

        Route::post('manuals/{manual}/move', [ManualController::class, 'move'])->name('manuals.move');
        Route::post('manuals/{manual}/media', [ManualMediaController::class, 'store'])->name('manuals.media.store');
        Route::delete('manuals/{manual}/media/{media}', [ManualMediaController::class, 'destroy'])->name('manuals.media.destroy');

        Route::resource('announcements', AnnouncementController::class)
            ->except(['show']);

        Route::post('announcements/{announcement}/archive', [AnnouncementController::class, 'archive'])->name('announcements.archive');
        Route::post('announcements/{announcement}/restore', [AnnouncementController::class, 'restore'])->name('announcements.restore');
        Route::post('announcements/{announcement}/media', [AnnouncementMediaController::class, 'store'])->name('announcements.media.store');
        Route::delete('announcements/{announcement}/media/{media}', [AnnouncementMediaController::class, 'destroy'])->name('announcements.media.destroy');

        Route::resource('chatbot-faqs', ChatbotFaqController::class)
            ->only(['index', 'store', 'update', 'destroy']);
        Route::put('chatbot-fallback', [ChatbotFaqController::class, 'updateFallback'])->name('chatbot-fallback.update');

        Route::resource('campus-locations', CampusLocationController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('directory-entries', DirectoryEntryController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('floor-plans', FloorPlanController::class)
            ->except(['show']);

        Route::resource('map-reference-points', MapReferencePointController::class)
            ->only(['store', 'update', 'destroy']);

        Route::resource('campus-panoramas', CampusPanoramaController::class)
            ->only(['store', 'update', 'destroy']);

        Route::put('kiosk-position', [KioskPositionController::class, 'update'])->name('kiosk-position.update');
        Route::delete('kiosk-position', [KioskPositionController::class, 'destroy'])->name('kiosk-position.destroy');

        Route::resource('screen-saver-slides', ScreenSaverController::class)
            ->only(['index', 'store', 'update', 'destroy']);
        Route::put('screen-saver-settings', [ScreenSaverController::class, 'updateSettings'])->name('screen-saver-settings.update');

        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::get('reports/export/{format}', [ReportController::class, 'export'])
            ->whereIn('format', ['pdf', 'xlsx'])
            ->name('reports.export');

        Route::get('kiosk-theme', [KioskThemeController::class, 'edit'])->name('kiosk-theme.edit');
        Route::put('kiosk-theme', [KioskThemeController::class, 'update'])->name('kiosk-theme.update');
        Route::delete('kiosk-theme', [KioskThemeController::class, 'destroy'])->name('kiosk-theme.destroy');
    });

    Route::middleware('role:admin,registrar')->group(function () {
        Route::get('students/import/template', [StudentImportController::class, 'template'])->name('students.import.template');
        Route::post('students/import', [StudentImportController::class, 'store'])->name('students.import.store');
        Route::post('students/credentials', [StudentCredentialController::class, 'batch'])
            ->middleware('throttle:10,1')
            ->name('students.credentials.batch');
        Route::post('students/{student}/credentials', [StudentCredentialController::class, 'store'])
            ->middleware('throttle:30,1')
            ->name('students.credentials.store');
        Route::get('students/credentials/slip/{token}', [StudentCredentialController::class, 'slip'])
            ->where('token', '[A-Za-z0-9]{40}')
            ->name('students.credentials.slip');

        Route::resource('subjects', SubjectController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('courses', CourseController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('sections', SectionController::class)
            ->only(['index', 'store', 'update', 'destroy']);

        Route::resource('school-years', SchoolYearController::class)
            ->only(['index', 'store', 'destroy']);
        Route::post('school-years/{school_year}/current', [SchoolYearController::class, 'makeCurrent'])->name('school-years.current');

        Route::resource('students', StudentController::class)
            ->except(['show']);

        Route::resource('teaching-assignments', TeachingAssignmentController::class)
            ->only(['index', 'store', 'destroy']);

        Route::resource('advisories', AdvisoryController::class)
            ->only(['index', 'store', 'destroy']);

        Route::get('grades/history', [GradeAuditController::class, 'index'])->name('grades.history');
        Route::post('grades/approve', [GradeController::class, 'approve'])->name('grades.approve');
        Route::post('grades/return', [GradeController::class, 'returnToTeacher'])->name('grades.return');
    });

    Route::middleware('role:admin,registrar,teacher')->group(function () {
        Route::post('school-year', [SchoolYearController::class, 'select'])->name('school-year.select');

        Route::get('grades', [GradeController::class, 'index'])->name('grades.index');
        Route::delete('grades/{grade}', [GradeController::class, 'destroy'])->name('grades.destroy');
        Route::get('grades/import/template/{system}', [GradeImportController::class, 'template'])
            ->whereIn('system', ['k12', 'college'])
            ->name('grades.import.template');
        Route::post('grades/import', [GradeImportController::class, 'store'])->name('grades.import.store');
    });

    Route::middleware('role:teacher')->group(function () {
        Route::get('my-teaching-assignments', [TeachingAssignmentController::class, 'mine'])->name('teaching-assignments.mine');
        Route::get('my-advisory', [AdvisoryController::class, 'mine'])->name('advisories.mine');
        Route::post('advisories/{advisory}/suspension-notices', [SuspensionNoticeController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('advisories.suspension-notices.store');
    });

    Route::middleware('super_admin')->group(function () {
        Route::resource('users', UserController::class)->except(['show']);
        Route::delete('users/{user}/two-factor', [UserTwoFactorController::class, 'destroy'])->name('users.two-factor.destroy');
    });
});
