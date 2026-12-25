<?php

use App\Http\Controllers\Admin\BackupController;
use App\Http\Controllers\Admin\CategoryController;
use App\Http\Controllers\Admin\DepartmentController;
use App\Http\Controllers\Admin\DispatchController;
use App\Http\Controllers\Admin\GuestBlockController;
use App\Http\Controllers\Admin\GuestSettingsController;
use App\Http\Controllers\Admin\SlaSettingsController;
use App\Http\Controllers\Admin\SystemController;
use App\Http\Controllers\Admin\UserApprovalController;
use App\Http\Controllers\AppHomeController;
use App\Http\Controllers\AppDashboardController;
use App\Http\Controllers\AvtotestController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EnglishController;
use App\Http\Controllers\ExecutorTicketController;
use App\Http\Controllers\GuestTicketController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ManagerDashboardController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\OperatorTicketController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TicketAttachmentController;
use App\Http\Controllers\TicketController;
use App\Enums\UserRole;
use App\Support\TicketFileUpload;
use Illuminate\Support\Facades\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/pending-approval', [HomeController::class, 'pendingApproval'])->name('pending-approval');
// Til almashtirish (O'zbekcha / Русский / English) — mehmon va foydalanuvchi uchun
Route::post('/locale/{locale}', \App\Http\Controllers\LocaleController::class)
    ->whereIn('locale', array_keys(\App\Support\Locales::AVAILABLE))
    ->middleware('throttle:30,1')
    ->name('locale.switch');
// Ro'yxatdan o'tish va admin "Yangi foydalanuvchi" formasida login takliflari (F.I. dan)
Route::get('/login-suggestions', \App\Http\Controllers\LoginSuggestionController::class)
    ->middleware('throttle:30,1')
    ->name('login.suggestions');
Route::get('/_errors/{code}', function (string $code) {
    $views = [
        '403' => 'errors.403',
        '404' => 'errors.404',
        '413' => 'errors.post-too-large',
        '419' => 'errors.419',
        '429' => 'errors.429',
        '500' => 'errors.500',
        '503' => 'errors.503',
    ];

    abort_unless(array_key_exists($code, $views), 404);

    return response()->view($views[$code], [
        'maxSize' => TicketFileUpload::maxTotalSizeLabel(),
        'maxFileSize' => TicketFileUpload::maxFileSizeLabel(),
        'maxFiles' => TicketFileUpload::MAX_FILES,
        'serverLimit' => ini_get('post_max_size') ?: '32M',
    ], (int) $code);
})->whereNumber('code')->name('errors.preview');

Route::prefix('guest')->name('guest.')->group(function () {
    Route::get('/create', [GuestTicketController::class, 'create'])->name('create');
    Route::post('/create', [GuestTicketController::class, 'store'])->middleware('throttle:guest-post')->name('store');
    Route::get('/track', [GuestTicketController::class, 'track'])->name('track');
    Route::post('/track', [GuestTicketController::class, 'lookup'])->middleware('throttle:guest-post')->name('lookup');
    Route::get('/track/{ticket}', [GuestTicketController::class, 'show'])->name('tickets.show');
});

Route::middleware(['auth', 'approved'])->group(function () {
    Route::get('/app/home', AppHomeController::class)->name('app.home');
    Route::get('/app/dashboard', AppDashboardController::class)->name('app.dashboard');
    Route::get('/app/dashboard/export', [AppDashboardController::class, 'export'])->name('app.dashboard.export');
    Route::post('/app/dashboard/widgets/{widget}', [AppDashboardController::class, 'toggleWidget'])
        ->middleware('role:'.UserRole::Admin->value)
        ->name('app.dashboard.widgets.toggle');
    Route::get('/app/settings', [ProfileController::class, 'settings'])->name('app.settings');
    Route::patch('/app/settings/email', [ProfileController::class, 'updateEmail'])->name('settings.email.update');
    Route::post('/app/settings/telegram/link-token', [ProfileController::class, 'regenerateTelegramLink'])->name('settings.telegram.regenerate');
    Route::delete('/app/settings/telegram', [ProfileController::class, 'disconnectTelegram'])->name('settings.telegram.disconnect');
    Route::delete('/app/settings/telegram/{chatId}', [ProfileController::class, 'disconnectTelegramChat'])
        ->where('chatId', '-?[0-9]+')
        ->name('settings.telegram.disconnect-chat');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/attachments/{attachment}', [TicketAttachmentController::class, 'download'])->name('attachments.download');
    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('/feed', [NotificationController::class, 'feed'])->name('feed');
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/clear-all', [NotificationController::class, 'destroyAll'])->name('clear-all');
        Route::delete('/{notification}', [NotificationController::class, 'destroy'])->name('destroy');
        Route::get('/{notification}', [NotificationController::class, 'show'])->name('show');
    });

    // "Ingliz tili" kartochkalari — faqat ruxsat berilgan akkaunt (can_access_english) uchun
    Route::prefix('english')->name('english.')->middleware('english')->group(function () {
        Route::get('/', [EnglishController::class, 'index'])->name('index');
        Route::get('/sets', [EnglishController::class, 'sets'])->name('sets.index');
        Route::post('/sets', [EnglishController::class, 'store'])->name('sets.store');
        Route::put('/sets/{set}', [EnglishController::class, 'update'])->whereNumber('set')->name('sets.update');
        Route::delete('/sets/{set}', [EnglishController::class, 'destroy'])->whereNumber('set')->name('sets.destroy');
    });

    // "Avtotest" (vaqtinchalik) — faqat ruxsat berilgan akkaunt (can_access_avtotest) uchun
    Route::prefix('avtotest')->name('avtotest.')->middleware('avtotest')->group(function () {
        Route::get('/', [AvtotestController::class, 'index'])->name('index');
        Route::post('/start', [AvtotestController::class, 'start'])->name('start');
        Route::get('/attempt', [AvtotestController::class, 'attempt'])->name('attempt');
        Route::post('/attempt', [AvtotestController::class, 'answer'])->name('answer');
        Route::get('/result', [AvtotestController::class, 'result'])->name('result');
        Route::get('/stats', [AvtotestController::class, 'statistics'])->name('stats');
        Route::delete('/stats', [AvtotestController::class, 'resetStatistics'])->name('stats.reset');
        Route::get('/images/{name}', [AvtotestController::class, 'image'])->where('name', '[A-Za-z0-9._-]+\.jpg')->name('image');
    });

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::prefix('tickets')->name('tickets.')->middleware('role:requester')->group(function () {
        Route::get('/', [TicketController::class, 'index'])->name('index');
        Route::get('/create', [TicketController::class, 'create'])->name('create');
        Route::post('/', [TicketController::class, 'store'])->name('store');
        Route::get('/{ticket}', [TicketController::class, 'show'])->name('show');
        Route::post('/{ticket}/comments', [TicketController::class, 'comment'])->name('comment');
        Route::post('/{ticket}/cancel', [TicketController::class, 'cancel'])->middleware('throttle:10,1')->name('cancel');
    });

    Route::prefix('operator/tickets')->name('operator.tickets.')->middleware('role:operator')->group(function () {
        Route::get('/', [OperatorTicketController::class, 'index'])->name('index');
        Route::get('/create', [OperatorTicketController::class, 'create'])->name('create');
        Route::post('/', [OperatorTicketController::class, 'store'])->name('store');
        Route::get('/{ticket}', [OperatorTicketController::class, 'show'])->name('show');
    });

    Route::prefix('executor/tickets')->name('executor.tickets.')->middleware('role:executor')->group(function () {
        Route::get('/', [ExecutorTicketController::class, 'index'])->name('index');
        Route::get('/archive', [ExecutorTicketController::class, 'archive'])->name('archive');
        Route::get('/{ticket}', [ExecutorTicketController::class, 'show'])->name('show');
        Route::post('/{ticket}/start', [ExecutorTicketController::class, 'start'])->name('start');
        Route::post('/{ticket}/complete', [ExecutorTicketController::class, 'complete'])->name('complete');
        Route::post('/{ticket}/return', [ExecutorTicketController::class, 'requestReturn'])->name('return');
        Route::post('/{ticket}/comment', [ExecutorTicketController::class, 'comment'])->name('comment');
    });

    Route::middleware('role:admin|manager')->group(function () {
        Route::get('/manager/dashboard', ManagerDashboardController::class)->name('manager.dashboard');
        Route::get('/manager/dashboard/export/{stat}', [ManagerDashboardController::class, 'export'])
            ->name('manager.dashboard.export');
    });

    Route::prefix('admin')->name('admin.')->middleware('role:admin')->group(function () {
        Route::get('/dispatch', [DispatchController::class, 'index'])->name('dispatch.index');
        Route::get('/dispatch/tickets', [DispatchController::class, 'tickets'])->name('dispatch.tickets');
        Route::get('/dispatch/archive', [DispatchController::class, 'archive'])->name('dispatch.archive');
        Route::get('/dispatch/export', [DispatchController::class, 'export'])->name('dispatch.export');
        Route::get('/dispatch/deadlines', [SlaSettingsController::class, 'deadlines'])->name('dispatch.deadlines');
        Route::put('/dispatch/deadlines', [SlaSettingsController::class, 'updateDeadlines'])->name('dispatch.deadlines.update');
        Route::get('/dispatch/work-schedule', [SlaSettingsController::class, 'workSchedule'])->name('dispatch.work-schedule');
        Route::put('/dispatch/work-schedule', [SlaSettingsController::class, 'updateWorkSchedule'])->name('dispatch.work-schedule.update');
        Route::post('/dispatch/holidays', [SlaSettingsController::class, 'storeHoliday'])->name('dispatch.holidays.store');
        Route::delete('/dispatch/holidays/{holiday}', [SlaSettingsController::class, 'destroyHoliday'])->name('dispatch.holidays.destroy');
        Route::get('/dispatch/status/{status}', [DispatchController::class, 'status'])->name('dispatch.status');
        Route::get('/dispatch/{ticket}', [DispatchController::class, 'show'])->name('dispatch.show');
        Route::post('/dispatch/{ticket}/assign', [DispatchController::class, 'assign'])->name('dispatch.assign');
        Route::post('/dispatch/{ticket}/reject', [DispatchController::class, 'reject'])->name('dispatch.reject');
        Route::post('/dispatch/{ticket}/close', [DispatchController::class, 'close'])->name('dispatch.close');
        Route::post('/dispatch/{ticket}/comment', [DispatchController::class, 'comment'])->name('dispatch.comment');

        Route::get('/users', [UserApprovalController::class, 'index'])->name('users.index');
        Route::get('/users/list', [UserApprovalController::class, 'list'])->name('users.list');
        Route::get('/users/recent', [UserApprovalController::class, 'recent'])->name('users.recent');
        Route::get('/users/export', [UserApprovalController::class, 'export'])->name('users.export');
        Route::get('/users/create', [UserApprovalController::class, 'create'])->name('users.create');
        Route::post('/users', [UserApprovalController::class, 'store'])->name('users.store');
        Route::get('/users/profile', [UserApprovalController::class, 'profile'])->name('users.profile');
        Route::patch('/users/{user}/profile', [UserApprovalController::class, 'updateProfile'])->name('users.profile.update');
        Route::post('/users/{user}/password-reset', [UserApprovalController::class, 'sendPasswordReset'])
            ->middleware('throttle:6,1')
            ->name('users.password-reset');
        Route::delete('/users/{user}', [UserApprovalController::class, 'destroy'])
            ->middleware('throttle:10,1')
            ->name('users.destroy');
        Route::patch('/users/{user}', [UserApprovalController::class, 'update'])->name('users.update');
        Route::patch('/users/{user}/dashboard-access', [UserApprovalController::class, 'updateDashboardAccess'])->name('users.dashboard-access');

        Route::get('/departments', [DepartmentController::class, 'index'])->name('departments.index');
        Route::post('/departments', [DepartmentController::class, 'store'])->name('departments.store');
        Route::patch('/departments/{department}', [DepartmentController::class, 'update'])->name('departments.update');

        Route::get('/guest-blocks', [GuestBlockController::class, 'index'])->name('guest-blocks.index');
        Route::post('/guest-blocks', [GuestBlockController::class, 'store'])->name('guest-blocks.store');
        Route::post('/guest-blocks/{guestBlock}/unblock', [GuestBlockController::class, 'unblock'])->name('guest-blocks.unblock');
        Route::get('/guest-blocks/settings', [GuestSettingsController::class, 'edit'])->name('guest-blocks.settings');
        Route::put('/guest-blocks/settings', [GuestSettingsController::class, 'update'])->name('guest-blocks.settings.update');

        Route::get('/system/health', [SystemController::class, 'health'])->name('system.health');
        Route::get('/system/logs', [SystemController::class, 'logs'])->name('system.logs');
        Route::get('/system/logs/{file}/download', [SystemController::class, 'download'])->where('file', '[A-Za-z0-9_.-]+')->name('system.logs.download');

        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->middleware('throttle:10,1')->name('backups.store');
        Route::put('/backups/settings', [BackupController::class, 'updateSettings'])->name('backups.settings');
        Route::get('/backups/{backup}/download', [BackupController::class, 'download'])->where('backup', '[A-Za-z0-9_.-]+')->name('backups.download');
        Route::post('/backups/{backup}/restore', [BackupController::class, 'restore'])->where('backup', '[A-Za-z0-9_.-]+')->middleware('throttle:5,1')->name('backups.restore');
        Route::delete('/backups/{backup}', [BackupController::class, 'destroy'])->where('backup', '[A-Za-z0-9_.-]+')->name('backups.destroy');

        Route::get('/categories', [CategoryController::class, 'index'])->name('categories.index');
        Route::post('/categories', [CategoryController::class, 'store'])->name('categories.store');
        Route::patch('/categories/{category}', [CategoryController::class, 'update'])->name('categories.update');

        Route::get('/settings/sla', [SlaSettingsController::class, 'index'])->name('sla.index');
        Route::post('/settings/sla/bootstrap-defaults', [SlaSettingsController::class, 'bootstrapDefaults'])->name('sla.bootstrap');
        Route::put('/settings/sla', [SlaSettingsController::class, 'update'])->name('sla.update');
    });
});

require __DIR__.'/auth.php';
