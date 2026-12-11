<?php

use App\Http\Controllers\Admin\OperationsController;
use App\Http\Controllers\Admin\StallController;
use App\Http\Controllers\Admin\VendorAccountController;
use App\Http\Controllers\Admin\VendorApplicationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StaffListingController;
use App\Http\Controllers\StaffStallController;
use App\Http\Controllers\StudentMenuController;
use App\Http\Middleware\RequireAdministrator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', StudentMenuController::class)->name('student.home');

Route::get('/dashboard', function (Request $request) {
    return $request->user()->isEligibleAdministrator()
        ? to_route('admin.operations.index')
        : to_route('vendor.stalls.index');
})->middleware('auth')->name('dashboard');

Route::middleware('auth')->prefix('vendor/stalls')->name('vendor.stalls.')->group(function () {
    Route::get('/', [StaffStallController::class, 'index'])->name('index');
    Route::post('/applications', [OperationsController::class, 'apply'])->name('applications.store')->middleware('throttle:10,1');
    Route::get('/{stall}', [StaffStallController::class, 'showAssigned'])->name('show');
});

Route::middleware(['auth', RequireAdministrator::class])->prefix('admin/operations')->name('admin.operations.')->group(function () {
    Route::get('/', [OperationsController::class, 'index'])->name('index');
    Route::post('/stall-applications/{application}', [OperationsController::class, 'review'])->name('review');
    Route::patch('/assistance/{assistance}', [OperationsController::class, 'assistance'])->name('assistance');
});

Route::middleware('auth')->prefix('staff/stalls/{stall}')->name('staff.stalls.')->group(function () {
    Route::post('/close', [StaffStallController::class, 'close'])->name('close');
    Route::post('/reopen', [StaffStallController::class, 'reopen'])->name('reopen');
    Route::post('/assistance', [StaffStallController::class, 'assistance'])->name('assistance');
    Route::post('/listings', [StaffListingController::class, 'store'])->name('listings.store');
    Route::post('/listings/{listing}/edit', [StaffListingController::class, 'update'])->whereNumber('listing')->name('listings.update');
    Route::patch('/listings/{listing}/availability', [StaffListingController::class, 'availability'])->whereNumber('listing')->name('listings.availability');
    Route::post('/listings/{listing}/authorize-price', [StaffListingController::class, 'authorizePrice'])->whereNumber('listing')->name('listings.authorize');
    Route::delete('/listings/{listing}/authorize-price', [StaffListingController::class, 'revokePrice'])->whereNumber('listing')->name('listings.revoke');
    Route::delete('/listings/{listing}', [StaffListingController::class, 'archive'])->whereNumber('listing')->name('listings.archive');
});

Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

Route::middleware(['auth', RequireAdministrator::class])
    ->prefix('admin/vendor-applications')
    ->name('admin.vendor-applications.')
    ->group(function () {
        Route::get('/', [VendorApplicationController::class, 'index'])->name('index');
        Route::post('/{application}/approve', [VendorApplicationController::class, 'approve'])->name('approve');
        Route::post('/{application}/reject', [VendorApplicationController::class, 'reject'])->name('reject');
        Route::post('/{application}/resend', [VendorApplicationController::class, 'resend'])
            ->middleware('throttle:10,1,vendor-setup:')
            ->name('resend');
    });

require __DIR__.'/auth.php';

Route::middleware(['auth', RequireAdministrator::class])
    ->prefix('admin/vendors')
    ->name('admin.vendors.')
    ->group(function () {
        Route::get('/', [VendorAccountController::class, 'index'])->name('index');
        Route::post('/', [VendorAccountController::class, 'store'])->name('store');
        Route::post('/{vendor}/resend', [VendorAccountController::class, 'resend'])
            ->middleware('throttle:10,1,vendor-setup:')->name('resend');
        Route::post('/{vendor}/suspend', [VendorAccountController::class, 'suspend'])->name('suspend');
        Route::post('/{vendor}/reactivate', [VendorAccountController::class, 'reactivate'])->name('reactivate');
    });

Route::middleware(['auth', RequireAdministrator::class])->prefix('admin/stalls')->name('admin.stalls.')->group(function () {
    Route::get('/', [StallController::class, 'index'])->name('index');
    Route::post('/', [StallController::class, 'store'])->name('store');
    Route::get('/{stall}', [StaffStallController::class, 'show'])->name('show');
    Route::put('/{stall}/hours', [StaffStallController::class, 'hours'])->name('hours');
    Route::patch('/{stall}', [StallController::class, 'update'])->name('update');
    Route::post('/{stall}/assignments', [StallController::class, 'assign'])->name('assignments.store');
    Route::post('/{stall}/assignments/{assignment}/end', [StallController::class, 'end'])
        ->whereNumber('assignment')->name('assignments.end');
});
