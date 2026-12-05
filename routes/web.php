<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\SignupController;
use App\Http\Controllers\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\LogoutController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\AdminController;
use App\Http\Controllers\AdminExportController;
use App\Http\Controllers\AdminBusinessController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Middleware\EnsurePasswordResetEnabled;

/* GET Routes */

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/signup', [SignupController::class, 'index'])->name('signup');
Route::get('/login', [LoginController::class, 'index'])->name('login');

/* POST Routes */
Route::post('/signup', [SignupController::class, 'store'])->name('signup.store');
Route::post('/login', [LoginController::class, 'login'])->name('login.attempt');

/* Recuperação de senha por e-mail: 404 enquanto config('tem.password_reset_enabled') estiver desligada */
Route::middleware(EnsurePasswordResetEnabled::class)->group(function () {
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'sendLink'])->name('password.email');
    Route::get('/reset-password/{token}', [PasswordResetController::class, 'edit'])->name('password.reset');
    Route::post('/reset-password', [PasswordResetController::class, 'update'])->name('password.update');
});


/* Report Routes (Public API) */
Route::prefix('api/report')->group(function () {
    Route::post('/generate', [ReportController::class, 'generate'])->name('api.report.generate');
    Route::post('/download', [ReportController::class, 'download'])->name('api.report.download');
    Route::post('/preview', [ReportController::class, 'preview'])->name('api.report.preview');
    Route::get('/health', [ReportController::class, 'health'])->name('api.report.health');
});

/* Protected Routes (Only with Login) */
Route::middleware('auth:sanctum')->group(function () {


    /* GET Routes */
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/logout', [LogoutController::class, 'logout'])->name('logout');
    Route::get('/dashboard/{url_hash}', [DashboardController::class, 'show'])->name('dashboard.business.show');
    Route::get('/dashboard/{url_hash}/resume', [DashboardController::class, 'resume'])->name('dashboard.business.resume');
    Route::get('/dashboard/{url_hash}/backups/{backup}', [DashboardController::class, 'backupShow'])->name('dashboard.business.backups.show');

    /* POST Routes */
    Route::post('/dashboard/business', [DashboardController::class, 'store'])->name('dashboard.business.store');
    Route::post('/dashboard/{url_hash}/autosave', [DashboardController::class, 'autosave'])->name('dashboard.business.autosave');
    Route::post('/dashboard/{url_hash}/backups/{backup}/restore', [DashboardController::class, 'backupRestore'])->name('dashboard.business.backups.restore');

    /* DELETE Routes */
    Route::delete('/dashboard/business/{business}', [DashboardController::class, 'destroy'])->name('dashboard.business.destroy');

    /* Admin Routes (checagem de is_admin no controller) */
    Route::get('/admin', [AdminController::class, 'index'])->name('admin.index');
    Route::post('/admin/export', [AdminExportController::class, 'store'])->name('admin.export');

    /* Admin: edição de tipo e resumo do empreendimento (ticket #9) */
    Route::get('/admin/empreendimentos/{url_hash}/editar', [AdminBusinessController::class, 'edit'])->name('admin.business.edit');
    Route::put('/admin/empreendimentos/{url_hash}', [AdminBusinessController::class, 'update'])->name('admin.business.update');
});

if (app()->environment('local')) {
    Route::get('/_test_login/{userId}', function ($userId) {
        $user = \App\Models\User::findOrFail($userId);
        auth()->login($user);
        return redirect()->intended('/dashboard');
    });
}

