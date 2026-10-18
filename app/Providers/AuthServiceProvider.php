<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * Register any authentication / authorization services.
     */
    public function boot(): void
    {
        $this->registerPolicies();

        Gate::define('users.view', fn ($user) => $user->hasAnyPermission(['admin.*', 'users.view']));
        Gate::define('users.create', fn ($user) => $user->hasAnyPermission(['admin.*', 'users.create']));
        Gate::define('users.edit', fn ($user) => $user->hasAnyPermission(['admin.*', 'users.edit']));
        Gate::define('users.delete', fn ($user) => $user->hasAnyPermission(['admin.*', 'users.delete']));

        Gate::define('candidates.view', fn ($user) => $user->hasAnyPermission(['admin.*', 'candidates.view', 'hr.view']));
        Gate::define('candidates.create', fn ($user) => $user->hasAnyPermission(['admin.*', 'candidates.create', 'hr.view']));
        Gate::define('candidates.edit', fn ($user) => $user->hasAnyPermission(['admin.*', 'candidates.edit']));
        Gate::define('candidates.delete', fn ($user) => $user->hasAnyPermission(['admin.*', 'candidates.delete']));
        Gate::define('candidates.export', fn ($user) => $user->hasAnyPermission(['admin.*', 'candidates.export']));

        Gate::define('documents.view', fn ($user) => $user->hasAnyPermission(['admin.*', 'documents.view']));
        Gate::define('documents.upload', fn ($user) => $user->hasAnyPermission(['admin.*', 'documents.upload']));
        Gate::define('documents.download', fn ($user) => $user->hasAnyPermission(['admin.*', 'documents.download']));
        Gate::define('documents.delete', fn ($user) => $user->hasAnyPermission(['admin.*', 'documents.delete']));

        Gate::define('dashboard.view', fn ($user) => $user->hasAnyPermission(['admin.*', 'dashboard.view', 'hr.view']));
        Gate::define('dashboard.widgets.manage', fn ($user) => $user->hasAnyPermission(['admin.*', 'dashboard.widgets.manage']));

        Gate::define('interviews.view', fn ($user) => $user->hasAnyPermission(['admin.*', 'interviews.view']));
        Gate::define('interviews.create', fn ($user) => $user->hasAnyPermission(['admin.*', 'interviews.create']));
        Gate::define('interviews.edit', fn ($user) => $user->hasAnyPermission(['admin.*', 'interviews.edit']));

        Gate::define('reports.view', fn ($user) => $user->hasAnyPermission(['admin.*', 'reports.view']));
        Gate::define('reports.export', fn ($user) => $user->hasAnyPermission(['admin.*', 'reports.export']));

        Gate::define('hr.view', fn ($user) => $user->hasAnyPermission(['admin.*', 'hr.view']));
        Gate::define('hr.manage', fn ($user) => $user->hasAnyPermission(['admin.*', 'hr.manage']));

        Gate::define('admin.access', fn ($user) => $user->hasAnyPermission(['admin.*']));
        Gate::define('admin.configure', fn ($user) => $user->hasAnyPermission(['admin.*']));

        Gate::define('audit.access', fn ($user) => $user->hasAnyPermission(['auditor.*', 'audit.access']));
    }
}