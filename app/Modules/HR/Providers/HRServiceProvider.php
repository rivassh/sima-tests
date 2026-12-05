<?php

namespace App\Modules\HR\Providers;

use Illuminate\Support\ServiceProvider;
use App\Modules\HR\Models\User as HRUser;
use App\Modules\HR\Models\Department;
use App\Modules\HR\Models\EmployeeDocument;
use App\Modules\HR\Models\Requisition;
use App\Modules\HR\Models\RequisitionApprovalStep;
use App\Modules\HR\Models\HeadcountForecast;
use App\Modules\HR\Services\RequisitionService;
use App\Modules\HR\Services\HeadcountForecastService;
use App\Modules\HR\Services\BudgetTrackingService;
use App\Modules\HR\Services\FormAssignmentService;
use App\Modules\HR\Services\FormNotificationService;
use App\Modules\HR\Services\FormSubmissionService;
use App\Services\Integration\ProcessMakerV4Adapter;
use App\Services\Integration\WorkflowAdapterInterface;
use Illuminate\Support\Facades\View;

class HRServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton('hr.user', function ($app) {
            return new HRUser();
        });
        
        $this->app->singleton('hr.department', function ($app) {
            return new Department();
        });
        
        $this->app->singleton('hr.document', function ($app) {
            return new EmployeeDocument();
        });

        $this->app->singleton('hr.requisition', function ($app) {
            return new Requisition();
        });

        $this->app->singleton('hr.requisition_approval', function ($app) {
            return new RequisitionApprovalStep();
        });

        $this->app->singleton('hr.headcount_forecast', function ($app) {
            return new HeadcountForecast();
        });

        $this->app->singleton(RequisitionService::class, function ($app) {
            return new RequisitionService();
        });

        $this->app->singleton(HeadcountForecastService::class, function ($app) {
            return new HeadcountForecastService();
        });

        $this->app->singleton(BudgetTrackingService::class, function ($app) {
            return new BudgetTrackingService();
        });

        $this->app->singleton(FormNotificationService::class, function ($app) {
            return new FormNotificationService();
        });

        $this->app->singleton(FormAssignmentService::class, function ($app) {
            return new FormAssignmentService($app->make(FormNotificationService::class));
        });

        $this->app->singleton(FormSubmissionService::class, function ($app) {
            return new FormSubmissionService(
                $app->make(FormNotificationService::class),
                $app->make(WorkflowAdapterInterface::class),
            );
        });

        $this->app->singleton(WorkflowAdapterInterface::class, function ($app) {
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
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        // Load views
        $this->loadViewsFrom(__DIR__.'/../resources/views', 'hr');
        
        // Load routes
        if ($this->app->routesAreCached()) {
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        } else {
            $this->loadRoutesFrom(__DIR__.'/../routes/web.php');
            $this->loadRoutesFrom(__DIR__.'/../routes/api.php');
        }
        
        // Load migrations
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');
        $this->loadMigrationsFrom(database_path('migrations'));
        
        // Share HR data with views
        View::composer(['hr::*'], function ($view) {
            $view->with([
                'departments' => Department::withCount('employees')->get(),
                'employment_types' => HRUser::EMPLOYMENT_TYPES,
                'statuses' => HRUser::STATUSES,
            ]);
        });
        
        // Register model bindings
        $this->app->bind('App\Modules\HR\Models\User', function ($app) {
            return new HRUser();
        });
        
        $this->app->bind('App\Modules\HR\Models\Department', function ($app) {
            return new Department();
        });
        
        $this->app->bind('App\Modules\HR\Models\EmployeeDocument', function ($app) {
            return new EmployeeDocument();
        });

        $this->app->bind('App\Modules\HR\Models\Requisition', function ($app) {
            return new Requisition();
        });

        $this->app->bind('App\Modules\HR\Models\RequisitionApprovalStep', function ($app) {
            return new RequisitionApprovalStep();
        });

        $this->app->bind('App\Modules\HR\Models\HeadcountForecast', function ($app) {
            return new HeadcountForecast();
        });
    }
}
