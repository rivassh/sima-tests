<?php

namespace Tests\Unit;

use App\Modules\Chat\Services\FaqFallback;
use Illuminate\Http\Request;
use Tests\TestCase;

class FaqFallbackTest extends TestCase
{
    public function test_no_longer_blocks_candidate_name_queries(): void
    {
        $faq = new FaqFallback;

        $nameQueries = [
            'candidate names',
            'name candidates',
            'give me candidate names',
            'show candidate names',
            'names of candidates',
            'candidate name',
            'اسم کارجوها را بده',
            'نام کارجوها را نشان بده',
            'ليست نام كارجوها',
        ];

        foreach ($nameQueries as $query) {
            $request = Request::create('/', 'POST', [], [], [], [], json_encode([
                'messages' => [['role' => 'user', 'content' => $query]],
            ]));

            $result = $faq->match($request);

            $this->assertNull($result, "FAQ should not block query: {$query}");
        }
    }

    public function test_still_matches_other_faq_entries(): void
    {
        $faq = new FaqFallback;

        $request = Request::create('/', 'POST', [], [], [], [], json_encode([
            'messages' => [['role' => 'user', 'content' => 'what is sima']],
        ]));

        $result = $faq->match($request);

        $this->assertNotNull($result);
        $this->assertStringContainsString('ســـیــمـا', $result['answer']);
    }
}
