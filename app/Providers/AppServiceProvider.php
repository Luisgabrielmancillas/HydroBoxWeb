<?php

namespace App\Providers;

use App\Contracts\CropManagementDataSource;
use App\Contracts\CropStatusDataSource;
use App\Contracts\DashboardDataSource;
use App\Contracts\HistoryDataSource;
use App\Contracts\MqttV1Publisher;
use App\Contracts\ScadaControlGateway;
use App\Contracts\ScadaDataSource;
use App\Models\User;
use App\Observers\UserSecurityObserver;
use App\Security\ProductionSecurityBaseline;
use App\Services\Crops\CoreCropManagementDataSource;
use App\Services\Crops\LegacyCropManagementDataSource;
use App\Services\CropStatus\CoreCropStatusDataSource;
use App\Services\CropStatus\LegacyCropStatusDataSource;
use App\Services\Dashboard\CoreDashboardDataSource;
use App\Services\Dashboard\LegacyDashboardDataSource;
use App\Services\History\CoreHistoryDataSource;
use App\Services\History\LegacyHistoryDataSource;
use App\Services\MqttV1\PhpMqttV1Publisher;
use App\Services\Scada\CoreScadaControlGateway;
use App\Services\Scada\CoreScadaDataSource;
use App\Services\Scada\LegacyScadaControlGateway;
use App\Services\Scada\LegacyScadaDataSource;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Mail;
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
        $this->app->singleton(MqttV1Publisher::class, PhpMqttV1Publisher::class);

        $this->app->bind(ScadaControlGateway::class, function ($app): ScadaControlGateway {
            return match (config('hydrobox.web_domain_source', 'core')) {
                'core' => $app->make(CoreScadaControlGateway::class),
                'legacy' => $app->make(LegacyScadaControlGateway::class),
                default => throw new \InvalidArgumentException(
                    'HYDROBOX_WEB_DOMAIN_SOURCE must be core or legacy.',
                ),
            };
        });

        $this->app->bind(ScadaDataSource::class, function ($app): ScadaDataSource {
            return match (config('hydrobox.web_domain_source', 'core')) {
                'core' => $app->make(CoreScadaDataSource::class),
                'legacy' => $app->make(LegacyScadaDataSource::class),
                default => throw new \InvalidArgumentException(
                    'HYDROBOX_WEB_DOMAIN_SOURCE must be core or legacy.',
                ),
            };
        });

        $this->app->bind(CropManagementDataSource::class, function ($app): CropManagementDataSource {
            return match (config('hydrobox.web_domain_source', 'core')) {
                'core' => $app->make(CoreCropManagementDataSource::class),
                'legacy' => $app->make(LegacyCropManagementDataSource::class),
                default => throw new \InvalidArgumentException(
                    'HYDROBOX_WEB_DOMAIN_SOURCE must be core or legacy.',
                ),
            };
        });

        $this->app->bind(DashboardDataSource::class, function ($app): DashboardDataSource {
            return match (config('hydrobox.web_domain_source', 'core')) {
                'core' => $app->make(CoreDashboardDataSource::class),
                'legacy' => $app->make(LegacyDashboardDataSource::class),
                default => throw new \InvalidArgumentException(
                    'HYDROBOX_WEB_DOMAIN_SOURCE must be core or legacy.',
                ),
            };
        });

        $this->app->bind(CropStatusDataSource::class, function ($app): CropStatusDataSource {
            return match (config('hydrobox.web_domain_source', 'core')) {
                'core' => $app->make(CoreCropStatusDataSource::class),
                'legacy' => $app->make(LegacyCropStatusDataSource::class),
                default => throw new \InvalidArgumentException(
                    'HYDROBOX_WEB_DOMAIN_SOURCE must be core or legacy.',
                ),
            };
        });

        $this->app->bind(HistoryDataSource::class, function ($app): HistoryDataSource {
            return match (config('hydrobox.web_domain_source', 'core')) {
                'core' => $app->make(CoreHistoryDataSource::class),
                'legacy' => $app->make(LegacyHistoryDataSource::class),
                default => throw new \InvalidArgumentException(
                    'HYDROBOX_WEB_DOMAIN_SOURCE must be core or legacy.',
                ),
            };
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        User::observe(UserSecurityObserver::class);

        $canAccessCoreSite = function (User $user): bool {
            $site = config('hydrobox.core_site_key');

            return config('hydrobox.web_domain_source') === 'core'
                && is_string($site) && $site !== ''
                && $user->estado === 'Activo' && ($user->isAdmin() || $user->isUser())
                && DB::table('api_site_memberships')
                    ->where('user_id', $user->getKey())
                    ->where('site_key', $site)
                    ->where('is_active', true)
                    ->exists();
        };
        Gate::define('view-smart-rules', $canAccessCoreSite);
        Gate::define('view-alerts', $canAccessCoreSite);
        Gate::define('acknowledge-alerts', fn (User $user): bool => Gate::forUser($user)->allows('view-alerts')
            && is_string($user->api_uuid) && Str::isUuid($user->api_uuid));
        Gate::define('manage-automation-definitions', fn (User $user): bool => $user->isAdmin() && Gate::forUser($user)->allows('view-smart-rules'));

        RateLimiter::for('api-auth', function (Request $request): Limit {
            $identity = (string) ($request->input('email') ?? $request->input('refresh_token', ''));
            $identityKey = hash('sha256', mb_strtolower(trim($identity)));

            return Limit::perMinute(5)->by($request->ip().'|'.$identityKey);
        });

        RateLimiter::for('web-utility', fn (Request $request): Limit => Limit::perMinute(30)->by($this->rateLimitIdentity($request))
        );
        RateLimiter::for('api-read', fn (Request $request): Limit => Limit::perMinute(120)->by($this->rateLimitIdentity($request))
        );
        RateLimiter::for('api-camera-local-verify', fn (Request $request): Limit => Limit::perMinute(600)->by(hash('sha256', 'camera-local|'.$request->ip()))
        );
        RateLimiter::for('api-write', fn (Request $request): Limit => Limit::perMinute(30)->by($this->rateLimitIdentity($request))
        );
        RateLimiter::for('api-physical', fn (Request $request): Limit => Limit::perMinute(10)->by($this->rateLimitIdentity($request))
        );
        RateLimiter::for('api-edge', fn (Request $request): Limit => Limit::perMinute(60)->by($this->rateLimitIdentity($request))
        );

        if (app()->environment('production')) {
            app(ProductionSecurityBaseline::class)->assertSatisfied();
        }

        if (app()->environment(['local', 'testing', 'staging'])) {
            $to = config('mail.capture_to', env('MAIL_CAPTURE_TO'));
            if (! empty($to)) {
                Mail::alwaysTo($to);
            }
        }
    }

    private function rateLimitIdentity(Request $request): string
    {
        $user = $request->user();
        $identity = $user?->api_uuid ?? $user?->getAuthIdentifier() ?? 'anonymous';

        return hash('sha256', $request->ip().'|'.$identity);
    }
}
