<?php

namespace App\Providers;

use App\Events\AppointmentCancelled;
use App\Events\AppointmentConfirmed;
use App\Events\AppointmentRescheduled;
use App\Events\AppointmentScheduled;
use App\Events\LeadCreated;
use App\Listeners\SendAppointmentCancelledNotification;
use App\Listeners\SendAppointmentConfirmedNotification;
use App\Listeners\SendAppointmentRescheduledNotification;
use App\Listeners\SendNewAppointmentRequestNotification;
use App\Listeners\SendNewLeadNotification;
use App\Models\Appointment;
use App\Models\Brand;
use App\Models\Lead;
use App\Models\Sale;
use App\Models\Vehicle;
use App\Models\VehicleFeature;
use App\Models\VehicleModel;
use App\Models\VehicleTrim;
use App\Policies\CatalogPolicy;
use App\Policies\SalePolicy;
use App\Policies\SellerOwnedPolicy;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach ([Vehicle::class, Lead::class, Appointment::class] as $model) {
            Gate::policy($model, SellerOwnedPolicy::class);
        }

        Gate::policy(Sale::class, SalePolicy::class);

        foreach ([Brand::class, VehicleModel::class, VehicleTrim::class, VehicleFeature::class] as $catalog) {
            Gate::policy($catalog, CatalogPolicy::class);
        }

        /*
         * The events are dispatched after the transaction commits, so a
         * rolled back change never notifies anyone.
         */
        Event::listen(LeadCreated::class, SendNewLeadNotification::class);
        Event::listen(AppointmentScheduled::class, SendNewAppointmentRequestNotification::class);
        Event::listen(AppointmentConfirmed::class, SendAppointmentConfirmedNotification::class);
        Event::listen(AppointmentCancelled::class, SendAppointmentCancelledNotification::class);
        Event::listen(AppointmentRescheduled::class, SendAppointmentRescheduledNotification::class);

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(hash('sha256', Str::lower(trim((string) $request->input('email'))).'|'.$request->ip())));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)
            ->by(hash('sha256', Str::lower(trim((string) $request->input('email'))).'|'.$request->ip())));
        RateLimiter::for('public-write', fn (Request $request) => Limit::perMinute(5)
            ->by($request->ip()));

        ResetPassword::createUrlUsing(function ($user, string $token): string {
            $baseUrl = rtrim(config('app.frontend_url') ?: config('app.url'), '/');

            return $baseUrl.'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()]);
        });
    }
}
