<?php

use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\AppSettingController;
use App\Http\Controllers\Settings\GeneralSettingController;
use App\Http\Controllers\Settings\RoleAccessController;
use App\Http\Controllers\Settings\SecurityController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth'])->group(function () {
    Route::redirect('settings', '/settings/profile');

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/security', [SecurityController::class, 'edit'])->name('security.edit');

    Route::put('settings/password', [SecurityController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::inertia('settings/appearance', 'settings/Appearance')->name('appearance.edit');

    Route::middleware('permission:module.settings.general')->group(function (): void {
        Route::get('settings/general', [GeneralSettingController::class, 'edit'])->name('general-settings.edit');
        Route::patch('settings/general', [GeneralSettingController::class, 'update'])->middleware('permission:module.settings.general,edit')->name('general-settings.update');
        Route::post('settings/general/currencies', [GeneralSettingController::class, 'storeCurrency'])->middleware('permission:module.settings.general,full')->name('general-settings.currencies.store');
        Route::patch('settings/general/currencies/{currency}/default', [GeneralSettingController::class, 'setDefaultCurrency'])->middleware('permission:module.settings.general,edit')->name('general-settings.currencies.default');
        Route::get('settings/general/payment-terms', [GeneralSettingController::class, 'paymentTerms'])->name('general-settings.payment-terms.edit');
        Route::post('settings/general/payment-terms', [GeneralSettingController::class, 'storePaymentTerm'])->middleware('permission:module.settings.general,full')->name('general-settings.payment-terms.store');
        Route::patch('settings/general/payment-terms/{index}', [GeneralSettingController::class, 'updatePaymentTerm'])->middleware('permission:module.settings.general,edit')->name('general-settings.payment-terms.update');
        Route::delete('settings/general/payment-terms/{index}', [GeneralSettingController::class, 'destroyPaymentTerm'])->middleware('permission:module.settings.general,full')->name('general-settings.payment-terms.destroy');
        Route::get('settings/general/qc-reject-reasons', [GeneralSettingController::class, 'qcRejectReasons'])->name('general-settings.qc-reject-reasons.edit');
        Route::post('settings/general/qc-reject-reasons', [GeneralSettingController::class, 'storeQcRejectReason'])->middleware('permission:module.settings.general,full')->name('general-settings.qc-reject-reasons.store');
        Route::patch('settings/general/qc-reject-reasons/{index}', [GeneralSettingController::class, 'updateQcRejectReason'])->middleware('permission:module.settings.general,edit')->name('general-settings.qc-reject-reasons.update');
        Route::delete('settings/general/qc-reject-reasons/{index}', [GeneralSettingController::class, 'destroyQcRejectReason'])->middleware('permission:module.settings.general,full')->name('general-settings.qc-reject-reasons.destroy');
    });

    Route::middleware('permission:module.settings.role_access')->group(function (): void {
        Route::get('settings/role-access', [RoleAccessController::class, 'edit'])->name('role-access.edit');
        Route::post('settings/role-access', [RoleAccessController::class, 'store'])->middleware('permission:module.settings.role_access,full')->name('role-access.store');
        Route::patch('settings/role-access/{user}', [RoleAccessController::class, 'update'])->middleware('permission:module.settings.role_access,edit')->name('role-access.update');
        Route::patch('settings/role-access/{user}/status', [RoleAccessController::class, 'updateStatus'])->middleware('permission:module.settings.role_access,edit')->name('role-access.update-status');
    });

    Route::middleware('permission:module.settings.app')->group(function (): void {
        Route::get('settings/app', [AppSettingController::class, 'edit'])->name('app-settings.edit');
        Route::patch('settings/app', [AppSettingController::class, 'update'])->middleware('permission:module.settings.app,edit')->name('app-settings.update');
    });
});
