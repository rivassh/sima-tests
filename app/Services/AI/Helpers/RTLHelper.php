<?php

namespace App\Services\AI\Helpers;

class RTLHelper
{
    public function wrapRTL(string $text): string
    {
        // Add RTL marks for proper Persian rendering
        return "\u{202B}" . $text . "\u{202C}";
    }

    public function markRTL(string $html): string
    {
        // Add dir="rtl" to root elements if not present
        return preg_replace('/^<(\w+)([^>]*)>/', '<$1 dir="rtl"$2>', $html, 1);
    }

    public function applyRTLStyles(string $html): string
    {
        $rtlStyles = '
        <style>
            .rtl-content { direction: rtl; text-align: right; }
            .persian-text { font-family: "Vazirmatn", "Tahoma", "Arial", sans-serif; }
            .markdown-content { direction: rtl; text-align: right; }
            .markdown-content pre { direction: ltr; text-align: left; }
            .markdown-content code { direction: ltr; text-align: left; }
        </style>';

        if (strpos($html, '</head>') !== false) {
            return str_replace('</head>', $rtlStyles . '</head>', $html);
        }

        return $rtlStyles . $html;
    }
}