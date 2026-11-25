<?php

namespace App\Modules\Chat\Services;

class ReasoningGuard
{
    public function inspect(string $content, string $intent = 'chat', ?string $userLang = null): array
    {
        $content = preg_replace('/<(think|analysis|internal)>.*?(?:<\/\1>|$)/isu', '', $content) ?? $content;
        $content = preg_replace('/\*\*think:\s*.*?\*\*/isu', '', $content) ?? $content;
        $content = trim($content);

        $wasReasoning = false;

        $markerRegex = '/^\s*(?:#{1,6}\s*)?(?:\*\*)?(?:internal monologue|monologue|reasoning|analysis|thinking|the user asks|the user|we need to|we have|i need to|let(?:\'|’)s (?:call|think)|first,|now,|we should|this turn|the tool|let\'?s|step\s+\d+|phase\s+\d+|round\s+\d+|مرحله(?:‌ای)? که انجام می‌دهم|استدلال)(?:\*\*)?(?:\s*[:：.]|\s|$)/iu';

        $isReasoning = (bool) preg_match($markerRegex, $content);

        if (!$isReasoning && in_array($userLang, ['persian', 'mixed'], true)) {
            $hasPersian = (bool) preg_match('/[\x{0600}-\x{06FF}\x{0750}-\x{077F}\x{FB50}-\x{FDFF}\x{FE70}-\x{FEFF}]/u', $content);
            if (!$hasPersian && $content !== '') {
                $isReasoning = true;
            }
        }

        if ($isReasoning) {
            $wasReasoning = true;
            $finalMarker = '/(?:final answer|the actual answer|final response|answer\s*[:：]|پاسخ نهایی|پاسخ پایانی|نتیجه نهایی)\s*/iu';
            if (preg_match_all($finalMarker, $content, $matches, PREG_OFFSET_CAPTURE) > 0) {
                $lastMarker = end($matches[0]);
                $content = trim(substr($content, $lastMarker[1]));
            } else {
                $content = '';
            }
        }

        $usedFallback = $wasReasoning && $content === '';

        return [
            'content' => trim($content),
            'was_reasoning' => $wasReasoning,
            'used_fallback' => $usedFallback,
        ];
    }
}
