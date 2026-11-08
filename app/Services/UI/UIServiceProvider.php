<?php

namespace App\Services\UI;

use App\Services\UI\Contracts\WidgetInterface;
use App\Services\UI\Rendering\ComponentResolver;
use App\Services\UI\Rendering\PropMapper;
use App\Services\UI\Schema\UiSchemaFactory;
use App\Services\UI\Validators\UiSchemaValidator;
use Illuminate\Support\ServiceProvider;

class UIServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton('ui.widget_registry', function () {
            return new WidgetRegistry();
        });

        $this->app->singleton('ui.schema_validator', function () {
            return new UiSchemaValidator();
        });

        $this->app->singleton('ui.component_resolver', function () {
            return new ComponentResolver();
        });

        $this->app->singleton('ui.prop_mapper', function () {
            return new PropMapper();
        });

        $this->app->singleton('ui.schema_factory', function () {
            return new UiSchemaFactory();
        });
    }

    public function boot(): void
    {
        //
    }
}