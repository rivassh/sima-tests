<?php

namespace App\Providers;

use App\Models\Candidate;
use App\Models\RBAC\User;
use App\Observers\CandidateObserver;
use App\Services\Integration\ProcessMakerV4Adapter;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Telescope\TelescopeServiceProvider;
use OpenApi\Analysers\AttributeAnnotationFactory;
use OpenApi\Analysers\DocBlockAnnotationFactory;
use OpenApi\Analysers\ReflectionAnalyser;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        if ($this->app->environment('local') && class_exists(TelescopeServiceProvider::class)) {
            $this->app->register(TelescopeServiceProvider::class);
        }

        // ProcessMaker V4 workflow adapter (SIMA delegates request lifecycle to
        // PM4; binaries stay in SIMA). Bound here because HRServiceProvider is
        // not registered in bootstrap/providers.php — routes live in
        // routes/ui/api.php instead.
        $this->app->singleton(WorkflowAdapterInterface::class, function () {
            return new ProcessMakerV4Adapter(
                (string) config('processmaker.base_url'),
                config('processmaker.token'),
                (int) config('processmaker.timeout', 15),
                (int) config('processmaker.connect_timeout', 5),
                [
                    'times' => (int) config('processmaker.retry.times', 3),
                    'sleep' => (int) config('processmaker.retry.sleep', 1000),
                ],
            );
        });

        $this->app->singleton(\App\Modules\HR\Services\PersonnelDocumentService::class, function () {
            return new \App\Modules\HR\Services\PersonnelDocumentService();
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Test that boot method is called
        \Log::info('AppServiceProvider boot() method called');

        // Configure rate limiter for screening endpoint (max 5 requests per minute)
        RateLimiter::for('screen', function (Request $request) {
            return Limit::perMinute(5)->by($request->user()?->id ?: $request->ip());
        });

        // Rate limiter for chat completions (max 10 requests per minute per user/IP)
        RateLimiter::for('chat_completions', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });

        // Rate limiter for chat query (max 10 requests per minute per user/IP)
        RateLimiter::for('chat_query', function (Request $request) {
            return Limit::perMinute(10)->by($request->user()?->id ?: $request->ip());
        });
        // Rate limiter for public conversation creation (max 30 requests per minute per user/IP)
        RateLimiter::for('chat_conversations', function (Request $request) {
            return Limit::perMinute(30)->by($request->user()?->id ?: $request->ip());
        });

        // Map the single morph type used by every user class onto the canonical
        // RBAC auth model. Spatie's permission tables store `model_type`; without
        // this map a role assignment made through one user class could not be
        // read back through another.
        Relation::morphMap([
            'user' => User::class,
        ]);

        // Pulse dashboard is restricted to admin users via the viewPulse gate.
        Gate::define('viewPulse', fn ($user = null) => $user?->hasRole('admin'));

        // Keep the Elasticsearch candidate index in sync with the database.
        Candidate::observe(CandidateObserver::class);

        // Configure l5-swagger to parse both PHP 8 attributes and @OA\ docblock
        // annotations. The analyser object cannot live in config/l5-swagger.php
        // because config cache serialization (var_export) rejects object instances,
        // so it is set here at runtime instead. Skip during config:cache and
        // optimize (which runs config:cache internally in the same process) since
        // those commands boot a fresh app and try to serialize all config values.
        $argv = $_SERVER['argv'] ?? [];
        if (! in_array('config:cache', $argv, true) && ! in_array('optimize', $argv, true) && class_exists(ReflectionAnalyser::class)) {
            config([
                'l5-swagger.defaults.scanOptions.analyser' => new ReflectionAnalyser([
                    new AttributeAnnotationFactory(),
                    new DocBlockAnnotationFactory(),
                ]),
            ]);
        }
    }
}
