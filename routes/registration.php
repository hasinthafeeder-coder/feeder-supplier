<?php

use App\Http\Controllers\Registration\RegistrationController;
use App\Http\Controllers\Registration\RegistrationUploadController;
use Feeder\Core\Services\Supplier\SupplierRegistrationInvitationService;
use Illuminate\Support\Facades\Route;

Route::middleware(['guest', 'supplier.registration.invitation'])->group(function () {
    Route::get('/auth/register', [RegistrationController::class, 'create'])
        ->middleware('throttle:supplier-registration-invitation')
        ->name('supplier.registration.create');

    Route::get('/auth/register/{'.SupplierRegistrationInvitationService::ROUTE_PARAMETER.'}', [RegistrationController::class, 'create'])
        ->where(SupplierRegistrationInvitationService::ROUTE_PARAMETER, '[0-9]{4}')
        ->middleware('throttle:supplier-registration-invitation')
        ->name('supplier.registration.create.invited');

    Route::get('/auth/register/banks', [RegistrationController::class, 'listBanks'])
        ->name('supplier.registration.banks');

    Route::get('/auth/register/banks/{bankCode}/branches', [RegistrationController::class, 'listBranches'])
        ->where('bankCode', '[A-Za-z0-9]+')
        ->name('supplier.registration.bank-branches');

    Route::post('/auth/register/send-otp', [RegistrationController::class, 'sendOtp'])
        ->middleware('throttle:5,1')
        ->name('supplier.registration.send-otp');

    Route::post('/auth/register/verify-otp', [RegistrationController::class, 'verifyOtp'])
        ->middleware('throttle:10,1')
        ->name('supplier.registration.verify-otp');

    Route::post('/auth/register/user', [RegistrationController::class, 'registerUser'])
        ->name('supplier.registration.user');

    Route::post('/auth/register/personal', [RegistrationController::class, 'savePersonalDetails'])
        ->name('supplier.registration.personal');

    Route::post('/auth/register/company', [RegistrationController::class, 'saveCompanyDetails'])
        ->name('supplier.registration.company');

    Route::post('/auth/register/upload', [RegistrationUploadController::class, 'store'])
        ->name('supplier.registration.upload');

    Route::post('/auth/register/bank', [RegistrationController::class, 'saveBankDetails'])
        ->name('supplier.registration.bank');

    Route::get('/auth/register/draft/{uuid}', [RegistrationController::class, 'getDraft'])
        ->name('supplier.registration.draft');

    Route::post('/auth/register/submit', [RegistrationController::class, 'submitApplication'])
        ->name('supplier.registration.submit');
});
