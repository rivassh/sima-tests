<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

/*
|--------------------------------------------------------------------------
| Boost Commands
|--------------------------------------------------------------------------
|
| The laravel/boost package provides additional artisan commands for
| browser logging, skill management, and MCP integration. These
| commands are registered by the BoostServiceProvider when the
| boost.enabled config is true and the application is in local/debug mode.
*/
