<?php

namespace App\Providers;

use App\Contracts\Messaging\WhatsAppGateway;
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
use App\Support\WhatsAppCloudGateway;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoTransportFactory;
use Symfony\Component\Mailer\Transport\Dsn;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if (WhatsAppCloudGateway::isConfigured()) {
            $this->app->bind(WhatsAppGateway::class, fn (): WhatsAppCloudGateway => new WhatsAppCloudGateway(
                config('services.whatsapp.token'),
                config('services.whatsapp.phone_number_id'),
                config('services.whatsapp.version'),
                config('services.whatsapp.language'),
            ));
        }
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

        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(60)
            ->by($request->user()?->getAuthIdentifier() ?: $request->ip()));
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)
            ->by(hash('sha256', Str::lower(trim((string) $request->input('email'))).'|'.$request->ip())));
        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(5)
            ->by(hash('sha256', Str::lower(trim((string) $request->input('email'))).'|'.$request->ip())));
        RateLimiter::for('public-write', fn (Request $request) => Limit::perMinute(5)
            ->by($request->ip()));

        Mail::extend('brevo', fn () => (new BrevoTransportFactory(client: HttpClient::create()))->create(
            new Dsn('brevo+api', 'default', config('services.brevo.key')),
        ));

        $developmentRecipient = config('mail.always_to');

        if ($developmentRecipient && ! $this->app->isProduction()) {
            Mail::alwaysTo($developmentRecipient);
        }

        ResetPassword::createUrlUsing(function ($user, string $token): string {
            $baseUrl = rtrim(config('app.frontend_url') ?: config('app.url'), '/');

            return $baseUrl.'/reset-password?'.http_build_query(['token' => $token, 'email' => $user->getEmailForPasswordReset()]);
        });
    }
}
