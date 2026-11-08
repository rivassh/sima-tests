<?php

return [
    // Search endpoints for the Standard ســـیــمـا Operations Dashboard
    '/api/search/candidates' => [\App\Http\Controllers\Search\SearchController::searchCandidates],
    '/api/search/candidates/search-by-type' => [\App\Http\Controllers\Search\SearchController::searchByType],
    '/api/search/candidates/suggestions' => [\App\Http\Controllers\Search\SearchController::suggestions],
    '/api/search/dashboard/stats' => [\App\Http\Controllers\Search\SearchController::dashboardStats],
    '/api/search/crawlers' => [\App\Http\Controllers\Search\SearchController::crawlerHealth],
    '/api/search/crawlers/metrics' => [\App\Http\Controllers\Search\SearchController::crawlerMetrics],
];
