<?php

use App\Http\Controllers\Api\V1\Admin\AppointmentController as AdminAppointmentController;
use App\Http\Controllers\Api\V1\Admin\BrandController as AdminBrandController;
use App\Http\Controllers\Api\V1\Admin\CollaboratorNetworkController;
use App\Http\Controllers\Api\V1\Admin\CustomerController;
use App\Http\Controllers\Api\V1\Admin\DashboardController;
use App\Http\Controllers\Api\V1\Admin\DealershipController;
use App\Http\Controllers\Api\V1\Admin\LeadController as AdminLeadController;
use App\Http\Controllers\Api\V1\Admin\ReferralBonusController;
use App\Http\Controllers\Api\V1\Admin\ReferralController;
use App\Http\Controllers\Api\V1\Admin\SaleController;
use App\Http\Controllers\Api\V1\Admin\SellerAvailabilityController as AdminSellerAvailabilityController;
use App\Http\Controllers\Api\V1\Admin\SellerAvailabilityExceptionController;
use App\Http\Controllers\Api\V1\Admin\SellerController;
use App\Http\Controllers\Api\V1\Admin\UserController;
use App\Http\Controllers\Api\V1\Admin\VehicleController as AdminVehicleController;
use App\Http\Controllers\Api\V1\Admin\VehicleFeatureController as AdminVehicleFeatureController;
use App\Http\Controllers\Api\V1\Admin\VehicleImageController;
use App\Http\Controllers\Api\V1\Admin\VehicleModelController as AdminVehicleModelController;
use App\Http\Controllers\Api\V1\Admin\VehiclePriceController;
use App\Http\Controllers\Api\V1\Admin\VehicleStatusController;
use App\Http\Controllers\Api\V1\Admin\VehicleTrimController as AdminVehicleTrimController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CollaboratorController;
use App\Http\Controllers\Api\V1\Storefront\AppointmentController;
use App\Http\Controllers\Api\V1\Storefront\BrandController;
use App\Http\Controllers\Api\V1\Storefront\LeadController;
use App\Http\Controllers\Api\V1\Storefront\SellerAvailabilityController;
use App\Http\Controllers\Api\V1\Storefront\SellerController as StorefrontSellerController;
use App\Http\Controllers\Api\V1\Storefront\VehicleController;
use App\Http\Controllers\Api\V1\Storefront\VehicleModelController;
use App\Http\Middleware\EnsureCollaboratorAccess;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:password-reset');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:password-reset');

        Route::middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function (): void {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('me', [AuthController::class, 'me']);
        });
    });

    /*
     * Public catalog. Only published vehicles and active sellers are exposed,
     * and the responses never contain internal identifiers of the staff.
     */
    Route::get('vehicles', [VehicleController::class, 'index']);
    Route::get('vehicles/{slug}', [VehicleController::class, 'show']);
    Route::get('brands', [BrandController::class, 'index']);
    Route::get('brands/{brandId}/models', [BrandController::class, 'models'])->whereNumber('brandId');
    Route::get('models/{modelId}/trims', [VehicleModelController::class, 'trims'])->whereNumber('modelId');
    Route::get('sellers/{slug}', [StorefrontSellerController::class, 'show']);
    Route::get('sellers/{slug}/vehicles', [StorefrontSellerController::class, 'vehicles']);
    Route::get('sellers/{slug}/availability', [SellerAvailabilityController::class, 'index']);

    /*
     * Public lead capture and booking. They are anonymous, so they carry their
     * own stricter rate limit as protection against spam.
     */
    Route::post('leads', [LeadController::class, 'store'])->middleware('throttle:public-write');
    Route::post('appointments', [AppointmentController::class, 'store'])->middleware('throttle:public-write');
    Route::get('appointments/{appointment}/status', [AppointmentController::class, 'status'])
        ->whereUuid('appointment')->middleware('signed:relative')->name('storefront.appointments.status');

    Route::prefix('collaborator')->middleware(['auth:sanctum', EnsureUserIsActive::class, EnsureCollaboratorAccess::class])->group(function (): void {
        Route::get('overview', [CollaboratorController::class, 'overview']);
        Route::get('vehicles', [CollaboratorController::class, 'inventory']);
        Route::get('referrals', [CollaboratorController::class, 'referrals']);
        Route::get('referrals/{id}', [CollaboratorController::class, 'show'])->whereUuid('id');
        Route::post('referrals', [CollaboratorController::class, 'store']);
        Route::patch('referrals/{id}/appointment-preference', [CollaboratorController::class, 'requestAppointment'])->whereUuid('id');
        Route::get('earnings', [CollaboratorController::class, 'earnings']);
    });

    Route::prefix('admin')->middleware(['auth:sanctum', EnsureUserIsActive::class])->group(function (): void {
        Route::apiResource('users', UserController::class);
        Route::apiResource('dealerships', DealershipController::class);
        Route::apiResource('sellers', SellerController::class);
        Route::get('collaborators', [CollaboratorNetworkController::class, 'index']);
        Route::patch('dealerships/{dealership}/referral-settings', [CollaboratorNetworkController::class, 'configure'])->whereUuid('dealership');
        Route::get('referrals', [ReferralController::class, 'index']);
        Route::get('referrals/{id}', [ReferralController::class, 'show'])->whereUuid('id');
        Route::post('referrals/{id}/appointment', [ReferralController::class, 'book'])->whereUuid('id');
        Route::get('referral-bonuses', [ReferralBonusController::class, 'index']);
        Route::post('referral-bonuses', [ReferralBonusController::class, 'store']);
        Route::patch('referral-bonuses/{id}', [ReferralBonusController::class, 'update'])->whereUuid('id');

        Route::apiResource('customers', CustomerController::class)->only(['index', 'show', 'update']);
        Route::apiResource('leads', AdminLeadController::class)->only(['index', 'show', 'update']);
        Route::patch('leads/{lead}/status', [AdminLeadController::class, 'status']);

        Route::apiResource('appointments', AdminAppointmentController::class)->only(['index', 'show']);
        Route::patch('appointments/{appointment}/confirm', [AdminAppointmentController::class, 'confirm']);
        Route::patch('appointments/{appointment}/cancel', [AdminAppointmentController::class, 'cancel']);
        Route::patch('appointments/{appointment}/complete', [AdminAppointmentController::class, 'complete']);
        Route::patch('appointments/{appointment}/reschedule', [AdminAppointmentController::class, 'reschedule']);
        Route::patch('appointments/{appointment}/no-show', [AdminAppointmentController::class, 'noShow']);

        Route::apiResource('sales', SaleController::class)->only(['index', 'store', 'show']);
        Route::patch('sales/{sale}/commission', [SaleController::class, 'updateCommission']);

        Route::prefix('dashboard')->group(function (): void {
            Route::get('overview', [DashboardController::class, 'overview']);
            Route::get('sales', [DashboardController::class, 'sales']);
            Route::get('leads', [DashboardController::class, 'leads']);
            Route::get('appointments', [DashboardController::class, 'appointments']);
            Route::get('commissions', [DashboardController::class, 'commissions']);
        });

        /*
         * Availability of a seller. A seller manages their own schedule, an
         * administrator the schedule of the sellers of their dealership.
         */
        Route::prefix('sellers/{seller}')->group(function (): void {
            Route::get('availability', [AdminSellerAvailabilityController::class, 'index']);
            Route::post('availability', [AdminSellerAvailabilityController::class, 'store']);
            Route::patch('availability/{availabilityId}', [AdminSellerAvailabilityController::class, 'update']);
            Route::delete('availability/{availabilityId}', [AdminSellerAvailabilityController::class, 'destroy']);

            Route::get('availability-exceptions', [SellerAvailabilityExceptionController::class, 'index']);
            Route::post('availability-exceptions', [SellerAvailabilityExceptionController::class, 'store']);
            Route::delete('availability-exceptions/{exceptionId}', [SellerAvailabilityExceptionController::class, 'destroy']);
        });

        Route::apiResource('vehicles', AdminVehicleController::class);
        Route::patch('vehicles/{vehicle}/price', [VehiclePriceController::class, 'update']);
        Route::get('vehicles/{vehicle}/price-history', [VehiclePriceController::class, 'history']);
        Route::patch('vehicles/{vehicle}/status', [VehicleStatusController::class, 'update']);
        Route::patch('vehicles/{vehicle}/publish', [VehicleStatusController::class, 'publish']);
        Route::post('vehicles/{vehicle}/images', [VehicleImageController::class, 'store']);
        Route::patch('vehicles/{vehicle}/images/reorder', [VehicleImageController::class, 'reorder']);
        Route::delete('vehicles/{vehicle}/images/{imageId}', [VehicleImageController::class, 'destroy']);
        Route::patch('vehicles/{vehicle}/images/{imageId}/primary', [VehicleImageController::class, 'setPrimary']);

        /*
         * Vehicle catalogs. They are shared by every dealership, so only a
         * super administrator can change them. Physical deletion is not
         * offered: the catalogs are referenced by vehicles and the entries are
         * retired with the active flag.
         */
        Route::apiResource('brands', AdminBrandController::class)->except(['destroy']);
        Route::apiResource('models', AdminVehicleModelController::class)
            ->parameters(['models' => 'vehicleModel'])
            ->except(['destroy']);
        Route::apiResource('trims', AdminVehicleTrimController::class)
            ->parameters(['trims' => 'vehicleTrim'])
            ->except(['destroy']);
        Route::apiResource('features', AdminVehicleFeatureController::class)
            ->parameters(['features' => 'vehicleFeature'])
            ->except(['destroy']);
    });
});
