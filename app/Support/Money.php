<?php

namespace App\Support;

use NumberFormatter;

/** Server-side taka formatting with Bangladeshi digit grouping (1,82,400). Amounts are paisa. */
class Money
{
    public static function taka(int|float|null $paisa, int $decimals = 0): string
    {
        static $formatters = [];
        $formatters[$decimals] ??= tap(new NumberFormatter('en_IN', NumberFormatter::DECIMAL), function ($f) use ($decimals) {
            $f->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
            $f->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $decimals);
        });

        return '৳ '.$formatters[$decimals]->format(($paisa ?? 0) / 100);
    }

    /** Compact form for chart labels: ৳1.8L, ৳12K. */
    public static function short(int|float|null $paisa): string
    {
        $v = ($paisa ?? 0) / 100;

        return match (true) {
            abs($v) >= 10000000 => '৳'.round($v / 10000000, 1).'Cr',
            abs($v) >= 100000 => '৳'.round($v / 100000, 1).'L',
            abs($v) >= 1000 => '৳'.round($v / 1000, 1).'K',
            default => '৳'.round($v),
        };
    }
}
