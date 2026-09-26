<?php

namespace App\Services;

use App\Models\Brand;
use App\Models\Category;
use App\Models\DailySummary;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Shop;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Dashboard figures. Without category/brand/payment filters the numbers come
 * from daily_summaries (fast path); with filters they are computed from the raw
 * sale_items / return_items so they always match the underlying data.
 */
class DashboardService
{
    private Shop $shop;

    private array $filters;

    public function build(Shop $shop, array $params): array
    {
        $this->shop = $shop;
        $this->filters = array_filter([
            'category_id' => $params['category_id'] ?? null,
            'brand_id' => $params['brand_id'] ?? null,
            'payment_method' => $params['payment_method'] ?? null,
        ]);

        [$from, $to, $prevFrom, $prevTo, $granularity] = $this->period($params);
        $today = $shop->localNow()->startOfDay();
        $monthStart = $today->copy()->startOfMonth();
        $lastMonthStart = $monthStart->copy()->subMonthNoOverflow();
        $lastMonthSameDay = $lastMonthStart->copy()->addDays(min($today->day, $lastMonthStart->daysInMonth) - 1);

        $current = $this->totals($from, $to);
        $previous = $this->totals($prevFrom, $prevTo);
        $month = $this->totals($monthStart, $today);
        $lastMonth = $this->totals($lastMonthStart, $lastMonthSameDay);

        return [
            'period' => [
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'previous_from' => $prevFrom->toDateString(),
                'previous_to' => $prevTo->toDateString(),
                'granularity' => $granularity,
            ],
            'kpis' => [
                'sales' => [
                    'net' => $current['net'],
                    'invoices' => $current['invoices'],
                    'previous_net' => $previous['net'],
                    'change_pct' => $this->pct($current['net'], $previous['net']),
                ],
                'monthly_revenue' => [
                    'net' => $month['net'],
                    'previous_net' => $lastMonth['net'],
                    'change_pct' => $this->pct($month['net'], $lastMonth['net']),
                ],
                'gross_profit_month' => [
                    'value' => $month['net'] - $month['cost'],
                    'margin_pct' => $month['net'] > 0 ? round(($month['net'] - $month['cost']) * 100 / $month['net'], 1) : null,
                ],
                'returns' => [
                    'count' => $current['returns_count'],
                    'value' => $current['returns'],
                ],
                'average_basket' => $current['invoices'] > 0 ? intdiv($current['net'], $current['invoices']) : 0,
                'low_stock' => Product::where('status', 'active')->stockStatus('low')->count(),
                'out_of_stock' => Product::where('status', 'active')->stockStatus('out')->count(),
            ],
            'trend' => $this->trend($from, $to, $granularity),
            'top_products' => $this->topProducts($from, $to),
            'by_category' => $this->share($from, $to, 'category_id', Category::class),
            'by_brand' => $this->share($from, $to, 'brand_id', Brand::class),
            'payment_methods' => $this->paymentMethods($from, $to),
            'low_stock_items' => Product::where('status', 'active')
                ->where(fn ($q) => $q->stockStatus('low')->orWhere('stock_qty', '<=', 0))
                ->orderBy('stock_qty')
                ->limit(15)
                ->get(['id', 'title', 'unit', 'stock_qty', 'low_stock_threshold', 'last_sold_at']),
            'generated_at' => now()->toIso8601String(),
        ];
    }

    /** @return array{0: Carbon, 1: Carbon, 2: Carbon, 3: Carbon, 4: string} */
    private function period(array $params): array
    {
        $today = $this->shop->localNow()->startOfDay();
        $range = $params['range'] ?? 'today';

        switch ($range) {
            case 'yesterday':
                $from = $to = $today->copy()->subDay();
                break;
            case 'last_7_days':
                $from = $today->copy()->subDays(6);
                $to = $today->copy();
                break;
            case 'this_month':
                $from = $today->copy()->startOfMonth();
                $to = $today->copy();
                // Compare with the same days of last month.
                $prevFrom = $from->copy()->subMonthNoOverflow();
                $prevTo = $prevFrom->copy()->addDays(min($today->day, $prevFrom->daysInMonth) - 1);
                break;
            case 'last_month':
                $from = $today->copy()->subMonthNoOverflow()->startOfMonth();
                $to = $from->copy()->endOfMonth()->startOfDay();
                $prevFrom = $from->copy()->subMonthNoOverflow()->startOfMonth();
                $prevTo = $prevFrom->copy()->endOfMonth()->startOfDay();
                break;
            case 'this_year':
                $from = $today->copy()->startOfYear();
                $to = $today->copy();
                $prevFrom = $from->copy()->subYear();
                $prevTo = $to->copy()->subYear();
                break;
            case 'custom':
                $from = Carbon::parse($params['from'] ?? $today, $this->shop->timezone)->startOfDay();
                $to = Carbon::parse($params['to'] ?? $today, $this->shop->timezone)->startOfDay();
                if ($to->lt($from)) {
                    [$from, $to] = [$to, $from];
                }
                break;
            default:
                $from = $to = $today->copy();
        }

        if (! isset($prevFrom)) {
            $days = (int) round(abs($from->diffInDays($to))) + 1;
            $prevTo = $from->copy()->subDay();
            $prevFrom = $prevTo->copy()->subDays($days - 1);
        }

        $days = (int) round(abs($from->diffInDays($to))) + 1;
        $granularity = $days === 1 ? 'hour' : ($range === 'this_year' || $days > 92 ? 'month' : 'day');

        return [$from, $to, $prevFrom, $prevTo, $granularity];
    }

    private function totals(Carbon $from, Carbon $to): array
    {
        if (empty($this->filters)) {
            $row = DailySummary::whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->selectRaw('COALESCE(SUM(gross_sales),0) g, COALESCE(SUM(returns_total),0) r, COALESCE(SUM(returns_count),0) rc,
                             COALESCE(SUM(net_sales),0) n, COALESCE(SUM(cost),0) c, COALESCE(SUM(invoice_count),0) i')
                ->first();

            return [
                'gross' => (int) $row->g, 'returns' => (int) $row->r, 'returns_count' => (int) $row->rc,
                'net' => (int) $row->n, 'cost' => (int) $row->c, 'invoices' => (int) $row->i,
            ];
        }

        $sales = $this->saleItems($from, $to)
            ->selectRaw('COALESCE(SUM(si.net_total),0) g, COUNT(DISTINCT si.sale_id) i,
                         COALESCE(SUM(ROUND(si.qty * si.cost_price)),0) c')
            ->first();
        $returns = $this->returnItems($from, $to)
            ->selectRaw('COALESCE(SUM(ri.amount),0) r, COALESCE(SUM(ri.cost),0) c, COUNT(DISTINCT ri.return_id) rc')
            ->first();

        return [
            'gross' => (int) $sales->g,
            'returns' => (int) $returns->r,
            'returns_count' => (int) $returns->rc,
            'net' => (int) $sales->g - (int) $returns->r,
            'cost' => (int) $sales->c - (int) $returns->c,
            'invoices' => (int) $sales->i,
        ];
    }

    private function saleItems(Carbon $from, Carbon $to): Builder
    {
        $q = DB::table('sale_items as si')
            ->join('sales as s', 's.id', '=', 'si.sale_id')
            ->where('s.shop_id', $this->shop->id)
            ->whereBetween('s.business_date', [$from->toDateString(), $to->toDateString()]);

        return $this->applyItemFilters($q, 'si', 's.id');
    }

    private function returnItems(Carbon $from, Carbon $to): Builder
    {
        $q = DB::table('return_items as ri')
            ->join('returns as r', 'r.id', '=', 'ri.return_id')
            ->join('sale_items as si', 'si.id', '=', 'ri.sale_item_id')
            ->where('r.shop_id', $this->shop->id)
            ->whereBetween('r.business_date', [$from->toDateString(), $to->toDateString()]);

        return $this->applyItemFilters($q, 'si', 'r.sale_id');
    }

    private function applyItemFilters(Builder $q, string $itemAlias, string $saleIdColumn): Builder
    {
        if ($id = $this->filters['category_id'] ?? null) {
            $q->where("$itemAlias.category_id", $id);
        }
        if ($id = $this->filters['brand_id'] ?? null) {
            $q->where("$itemAlias.brand_id", $id);
        }
        if ($method = $this->filters['payment_method'] ?? null) {
            $methods = $method === 'mobile' ? Payment::MOBILE_BANKING : [$method];
            $q->whereExists(fn ($sub) => $sub->from('payments as p')
                ->whereColumn('p.sale_id', $saleIdColumn)
                ->whereIn('p.method', $methods));
        }

        return $q;
    }

    private function trend(Carbon $from, Carbon $to, string $granularity): array
    {
        if ($granularity === 'hour') {
            $buckets = array_fill(0, 24, 0);
            $offsetSeconds = $from->getOffset();

            $sales = $this->saleItems($from, $to)
                ->groupBy('s.id', 's.sold_at')
                ->select('s.sold_at', DB::raw('SUM(si.net_total) v'))
                ->get();
            foreach ($sales as $row) {
                $hour = (int) Carbon::parse($row->sold_at, 'UTC')->addSeconds($offsetSeconds)->format('G');
                $buckets[$hour] += (int) $row->v;
            }
            $returns = $this->returnItems($from, $to)
                ->groupBy('r.id', 'r.returned_at')
                ->select('r.returned_at', DB::raw('SUM(ri.amount) v'))
                ->get();
            foreach ($returns as $row) {
                $hour = (int) Carbon::parse($row->returned_at, 'UTC')->addSeconds($offsetSeconds)->format('G');
                $buckets[$hour] -= (int) $row->v;
            }

            return collect($buckets)->map(fn ($v, $h) => ['label' => sprintf('%02d:00', $h), 'value' => $v])->values()->all();
        }

        $daily = $this->dailyNet($from, $to);

        if ($granularity === 'month') {
            $months = [];
            for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonthNoOverflow()) {
                $months[$m->format('Y-m')] = 0;
            }
            foreach ($daily as $date => $value) {
                $key = substr($date, 0, 7);
                if (isset($months[$key])) {
                    $months[$key] += $value;
                }
            }

            return collect($months)->map(fn ($v, $k) => ['label' => $k, 'value' => $v])->values()->all();
        }

        $days = [];
        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            $key = $d->toDateString();
            $days[] = ['label' => $key, 'value' => $daily[$key] ?? 0];
        }

        return $days;
    }

    /** @return array<string, int> net sales keyed by Y-m-d */
    private function dailyNet(Carbon $from, Carbon $to): array
    {
        if (empty($this->filters)) {
            return DailySummary::whereBetween('date', [$from->toDateString(), $to->toDateString()])
                ->get(['date', 'net_sales'])
                ->mapWithKeys(fn ($r) => [$r->date->toDateString() => $r->net_sales])
                ->all();
        }

        $out = [];
        foreach ($this->saleItems($from, $to)->groupBy('s.business_date')->select('s.business_date as d', DB::raw('SUM(si.net_total) v'))->get() as $r) {
            $out[substr($r->d, 0, 10)] = (int) $r->v;
        }
        foreach ($this->returnItems($from, $to)->groupBy('r.business_date')->select('r.business_date as d', DB::raw('SUM(ri.amount) v'))->get() as $r) {
            $key = substr($r->d, 0, 10);
            $out[$key] = ($out[$key] ?? 0) - (int) $r->v;
        }

        return $out;
    }

    private function topProducts(Carbon $from, Carbon $to): array
    {
        $rows = $this->saleItems($from, $to)
            ->whereNotNull('si.product_id')
            ->groupBy('si.product_id')
            ->select('si.product_id', DB::raw('MAX(si.title_snapshot) title'), DB::raw('SUM(si.qty) qty'), DB::raw('SUM(si.net_total) revenue'))
            ->get();

        $map = fn (Collection $c) => $c->take(10)->map(fn ($r) => [
            'product_id' => $r->product_id,
            'title' => $r->title,
            'qty' => (float) $r->qty,
            'revenue' => (int) $r->revenue,
        ])->values()->all();

        return [
            'by_qty' => $map($rows->sortByDesc(fn ($r) => (float) $r->qty)),
            'by_revenue' => $map($rows->sortByDesc(fn ($r) => (int) $r->revenue)),
        ];
    }

    private function share(Carbon $from, Carbon $to, string $column, string $model): array
    {
        $rows = $this->saleItems($from, $to)
            ->groupBy("si.$column")
            ->select("si.$column as id", DB::raw('SUM(si.net_total) revenue'))
            ->orderByDesc('revenue')
            ->get();

        $names = $model::whereIn('id', $rows->pluck('id')->filter())->pluck('name', 'id');

        return $rows->map(fn ($r) => [
            'id' => $r->id,
            'name' => $r->id ? ($names[$r->id] ?? '—') : null,
            'revenue' => (int) $r->revenue,
        ])->values()->all();
    }

    private function paymentMethods(Carbon $from, Carbon $to): array
    {
        $saleIds = $this->saleItems($from, $to)->select('si.sale_id')->distinct();
        $totals = DB::table('payments')
            ->whereIn('sale_id', $saleIds)
            ->where('method', '!=', 'exchange')
            ->groupBy('method')
            ->pluck(DB::raw('SUM(amount)'), 'method')
            ->map(fn ($v) => (int) $v);

        $returnIds = $this->returnItems($from, $to)->select('ri.return_id')->distinct();
        $refunds = DB::table('payments')
            ->whereIn('return_id', $returnIds)
            ->groupBy('method')
            ->pluck(DB::raw('SUM(amount)'), 'method');

        foreach ($refunds as $method => $amount) {
            $totals[$method] = ($totals[$method] ?? 0) - (int) $amount;
        }

        return collect(Payment::METHODS)
            ->map(fn ($m) => ['method' => $m, 'amount' => (int) ($totals[$m] ?? 0)])
            ->filter(fn ($r) => $r['amount'] !== 0)
            ->values()->all();
    }

    private function pct(int $current, int $previous): ?float
    {
        if ($previous === 0) {
            return null;
        }

        return round(($current - $previous) * 100 / abs($previous), 1);
    }
}
