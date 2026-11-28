<?php

use App\Modules\Chat\Services\ToolSuggestionAnalyzer;

it('analyzes suggestions', function () {
    $analyzer = new ToolSuggestionAnalyzer;
    expect($analyzer->analyze())->toBeArray();
});
