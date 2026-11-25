<?php

use App\Modules\Chat\Services\ReasoningGuard;

it('strips cot when persian user lang and no persian code points', function () {
    $g = new ReasoningGuard();
    $r = $g->inspect("We have the tool response. We need to produce final answer in Persian.", 'chat', 'persian');
    expect($r['was_reasoning'])->toBeTrue();
    expect($r['content'])->toBe('');
});

it('passes clean persian through', function () {
    $g = new ReasoningGuard();
    $r = $g->inspect("پاسخ نهایی: سلام", 'chat', 'persian');
    expect($r['was_reasoning'])->toBeFalse();
    expect($r['content'])->toContain('سلام');
});

it('does not strip english content when user asked english', function () {
    $g = new ReasoningGuard();
    $r = $g->inspect("Hello world, here is the answer.", 'chat', 'english');
    expect($r['was_reasoning'])->toBeFalse();
});

it('handles final answer marker', function () {
    $g = new ReasoningGuard();
    $r = $g->inspect("We need to think. Final answer: 42", 'chat', 'persian');
    expect($r['content'])->toBe('42');
});