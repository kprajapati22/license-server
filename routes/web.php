<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\LicenseController;
use App\Http\Controllers\Admin\ProductController;
use App\Http\Controllers\Admin\ReleaseController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => response('License server', 200, ['Content-Type' => 'text/plain']));

/*
| Web panel for the author. Admins are created with php artisan admin:create;
| there is no sign-up page.
*/
Route::prefix('admin')->name('admin.')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'show'])->name('login');
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:20,1');
        Route::get('/two-factor', [AuthController::class, 'challenge'])->name('two-factor');
        Route::post('/two-factor', [AuthController::class, 'verify'])->middleware('throttle:20,1');
    });

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/', DashboardController::class)->name('dashboard');
        Route::get('/activity', ActivityController::class)->name('activity');

        Route::get('/account', [AccountController::class, 'show'])->name('account');
        Route::post('/account/two-factor', [AccountController::class, 'start'])->name('account.two-factor.start');
        Route::post('/account/two-factor/confirm', [AccountController::class, 'confirm'])->name('account.two-factor.confirm');
        Route::post('/account/two-factor/cancel', [AccountController::class, 'cancel'])->name('account.two-factor.cancel');
        Route::delete('/account/two-factor', [AccountController::class, 'disable'])->name('account.two-factor.disable');
        Route::post('/account/recovery-codes', [AccountController::class, 'recoveryCodes'])->name('account.recovery-codes');

        Route::get('/licenses', [LicenseController::class, 'index'])->name('licenses.index');
        Route::get('/licenses/{license}', [LicenseController::class, 'show'])->name('licenses.show');
        Route::post('/licenses/{license}/activations/{activation}/release', [LicenseController::class, 'release'])->name('licenses.release');
        Route::post('/licenses/{license}/revoke', [LicenseController::class, 'revoke'])->name('licenses.revoke');
        Route::post('/licenses/{license}/restore', [LicenseController::class, 'restore'])->name('licenses.restore');
        Route::post('/licenses/{license}/note', [LicenseController::class, 'note'])->name('licenses.note');

        Route::get('/products', [ProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [ProductController::class, 'create'])->name('products.create');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::get('/products/{product}/edit', [ProductController::class, 'edit'])->name('products.edit');
        Route::put('/products/{product}', [ProductController::class, 'update'])->name('products.update');

        Route::get('/releases', [ReleaseController::class, 'index'])->name('releases.index');
        Route::post('/releases/{release}/publish', [ReleaseController::class, 'publish'])->name('releases.publish');
        Route::post('/releases/{release}/unpublish', [ReleaseController::class, 'unpublish'])->name('releases.unpublish');
    });
});
