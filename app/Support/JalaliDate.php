<?php

namespace App\Support;

/**
 * Gregorian to Jalali (Solar Hijri) conversion for version history labels.
 */
class JalaliDate
{
    private const MONTHS = [
        'فروردین',
        'اردیبهشت',
        'خرداد',
        'تیر',
        'مرداد',
        'شهریور',
        'مهر',
        'آبان',
        'آذر',
        'دی',
        'بهمن',
        'اسفند',
    ];

    /**
     * Format a Gregorian `Y-m-d` date as a Persian Jalali label, e.g. "۲۶ آبان ۱۴۰۵".
     */
    public static function format(?string $date, bool $persianDigits = true): ?string
    {
        $parts = self::fromGregorian($date);
        if ($parts === null) {
            return null;
        }

        [$jy, $jm, $jd] = $parts;

        $label = $jd.' '.self::MONTHS[$jm - 1].' '.$jy;

        return $persianDigits ? self::toPersianDigits($label) : $label;
    }

    /**
     * Format as a numeric Jalali date, e.g. "۱۴۰۵/۰۸/۲۶".
     */
    public static function numeric(?string $date, bool $persianDigits = true): ?string
    {
        $parts = self::fromGregorian($date);
        if ($parts === null) {
            return null;
        }

        [$jy, $jm, $jd] = $parts;
        $label = sprintf('%04d/%02d/%02d', $jy, $jm, $jd);

        return $persianDigits ? self::toPersianDigits($label) : $label;
    }

    /**
     * @return array{0:int,1:int,2:int}|null [year, month, day]
     */
    public static function fromGregorian(?string $date): ?array
    {
        if ($date === null || ! preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})/', trim($date), $matches)) {
            return null;
        }

        return self::convert((int) $matches[1], (int) $matches[2], (int) $matches[3]);
    }

    /**
     * @return array{0:int,1:int,2:int}
     */
    public static function convert(int $gy, int $gm, int $gd): array
    {
        $gDayOfMonth = [0, 31, 59, 90, 120, 151, 181, 212, 243, 273, 304, 334];

        $gy2 = $gm > 2 ? $gy + 1 : $gy;
        $days = 355666 + (365 * $gy) + intdiv($gy2 + 3, 4) - intdiv($gy2 + 99, 100)
            + intdiv($gy2 + 399, 400) + $gd + $gDayOfMonth[$gm - 1];

        $jy = -1595 + (33 * intdiv($days, 12053));
        $days %= 12053;
        $jy += 4 * intdiv($days, 1461);
        $days %= 1461;

        if ($days > 365) {
            $jy += intdiv($days - 1, 365);
            $days = ($days - 1) % 365;
        }

        if ($days < 186) {
            $jm = 1 + intdiv($days, 31);
            $jd = 1 + ($days % 31);
        } else {
            $jm = 7 + intdiv($days - 186, 30);
            $jd = 1 + (($days - 186) % 30);
        }

        return [$jy, $jm, $jd];
    }

    public static function toPersianDigits(string $value): string
    {
        return strtr($value, [
            '0' => '۰',
            '1' => '۱',
            '2' => '۲',
            '3' => '۳',
            '4' => '۴',
            '5' => '۵',
            '6' => '۶',
            '7' => '۷',
            '8' => '۸',
            '9' => '۹',
        ]);
    }
}
