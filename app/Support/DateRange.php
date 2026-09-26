<?php

namespace App\Support;

use App\Models\Shop;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** Resolves ?range= / ?from= / ?to= list filters into shop-local dates. */
class DateRange
{
    /** @return array{0: ?string, 1: ?string} */
    public static function resolve(Shop $shop, Request $request): array
    {
        $today = $shop->localNow()->startOfDay();

        switch ($request->input('range')) {
            case 'today':
                return [$today->toDateString(), $today->toDateString()];
            case 'yesterday':
                $d = $today->copy()->subDay()->toDateString();

                return [$d, $d];
            case 'last_7_days':
                return [$today->copy()->subDays(6)->toDateString(), $today->toDateString()];
            case 'this_month':
                return [$today->copy()->startOfMonth()->toDateString(), $today->toDateString()];
            case 'last_month':
                $start = $today->copy()->subMonthNoOverflow()->startOfMonth();

                return [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];
            case 'this_year':
                return [$today->copy()->startOfYear()->toDateString(), $today->toDateString()];
        }

        $from = $request->input('from');
        $to = $request->input('to');
        if (! $from && ! $to) {
            return [null, null];
        }

        return [
            Carbon::parse($from ?: '2000-01-01')->toDateString(),
            Carbon::parse($to ?: $today)->toDateString(),
        ];
    }
}
