<?php

use App\Providers\AppServiceProvider;
use App\Providers\AIServiceProvider;
use App\Providers\ChatServiceProvider;
use App\Providers\AuthServiceProvider;
use App\Providers\JobVisionCrawlerServiceProvider;
use App\Providers\SearchServiceProvider;

return [
    AppServiceProvider::class,
    AIServiceProvider::class,
    ChatServiceProvider::class,
    AuthServiceProvider::class,
    JobVisionCrawlerServiceProvider::class,
    SearchServiceProvider::class,
];
