<?php

use App\Http\Controllers\Admin\StallController;
use App\Http\Controllers\Admin\VendorAccountController;
use App\Http\Controllers\Admin\VendorApplicationController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\StudentMenuController;
use App\Http\Middleware\RequireAdministrator;
use App\Models\Stall;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', StudentMenuController::class)->name('student.home');

Route::get('/dashboard', function (Request $request) {
    return $request->user()->isEligibleAdministrator()
        ? to_route('admin.vendors.index')
        : to_route('vendor.stalls.index');
})->middleware('auth')->name('dashboard');

Route::middleware('auth')->prefix('vendor/stalls')->name('vendor.stalls.')->group(function () {
    Route::get('/', function (Request $request) {
        Gate::authorize('viewAssigned', Stall::class);

        return Inertia::render('Vendor/Stalls', [
            'stall' => $request->user()->assignedStalls()->where('stalls.is_active', true)
                ->orderBy('stalls.id')->first(['stalls.id', 'stalls.name', 'stalls.location'])
                ?->only(['id', 'name', 'location']),
        ]);
    })->name('index');
    Route::get('/{stall}', function (Stall $stall) {
        Gate::authorize('view', $stall);

        return Inertia::render('Vendor/Stalls', [
            'stall' => $stall->only(['id', 'name', 'location']),
        ]);
    })->name('show');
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
    Route::patch('/{stall}', [StallController::class, 'update'])->name('update');
    Route::post('/{stall}/assignments', [StallController::class, 'assign'])->name('assignments.store');
    Route::post('/{stall}/assignments/{assignment}/end', [StallController::class, 'end'])
        ->whereNumber('assignment')->name('assignments.end');
});
