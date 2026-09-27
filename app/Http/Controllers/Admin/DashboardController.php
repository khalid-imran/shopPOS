<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Shop;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Operator dashboard: platform-wide KPIs across every shop. Figures come from
 * daily_summaries (pre-aggregated per shop per day), so this stays fast as the
 * number of shops and invoices grows. Dates are Dhaka calendar days.
 */
class DashboardController extends Controller
{
    private const TZ = 'Asia/Dhaka';

    public function __invoke()
    {
        $today = Carbon::now(self::TZ)->startOfDay();
        $yesterday = $today->copy()->subDay();
        $monthStart = $today->copy()->startOfMonth();
        $lastMonthStart = $monthStart->copy()->subMonthNoOverflow();
        $lastMonthSameDay = $lastMonthStart->copy()->addDays(min($today->day, $lastMonthStart->daysInMonth) - 1);
        $weekAgo = $today->copy()->subDays(6);

        $sum = fn (Carbon $from, Carbon $to) => DB::table('daily_summaries')
            ->whereBetween('date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('COALESCE(SUM(net_sales),0) net, COALESCE(SUM(gross_sales),0) gross, COALESCE(SUM(invoice_count),0) invoices,
                         COALESCE(SUM(returns_total),0) returns, COALESCE(SUM(returns_count),0) returns_count, COALESCE(SUM(cost),0) cost')
            ->first();

        $todayTotals = $sum($today, $today);
        $yesterdayTotals = $sum($yesterday, $yesterday);
        $month = $sum($monthStart, $today);
        $lastMonth = $sum($lastMonthStart, $lastMonthSameDay);

        $shops = Shop::query()->selectRaw("COUNT(*) total, SUM(status = 'active') active, SUM(created_at >= ?) new_this_month", [$monthStart->copy()->utc()])->first();
        $sellingThisWeek = DB::table('daily_summaries')->where('date', '>=', $weekAgo->toDateString())->where('invoice_count', '>', 0)->distinct()->count('shop_id');
        $sellingToday = DB::table('daily_summaries')->where('date', $today->toDateString())->where('invoice_count', '>', 0)->count();
        $activeShops = max(1, (int) $shops->active);
        $sellingMonth = DB::table('daily_summaries')
            ->whereBetween('date', [$monthStart->toDateString(), $today->toDateString()])
            ->where('invoice_count', '>', 0)->distinct()->count('shop_id');

        $kpis = [
            'shops' => (int) $shops->total,
            'active_shops' => (int) $shops->active,
            'inactive_shops' => (int) $shops->total - (int) $shops->active,
            'new_shops' => (int) $shops->new_this_month,
            'selling_today' => $sellingToday,
            'selling_week' => $sellingThisWeek,
            'engagement_pct' => round($sellingThisWeek * 100 / $activeShops),
            'sales_today' => (int) $todayTotals->net,
            'sales_today_change' => $this->pct((int) $todayTotals->net, (int) $yesterdayTotals->net),
            'invoices_today' => (int) $todayTotals->invoices,
            'sales_month' => (int) $month->net,
            'sales_month_change' => $this->pct((int) $month->net, (int) $lastMonth->net),
            'invoices_month' => (int) $month->invoices,
            'selling_month' => $sellingMonth,
            'avg_per_shop' => $sellingMonth ? intdiv((int) $month->net, $sellingMonth) : 0,
            'avg_basket' => (int) $month->invoices ? intdiv((int) $month->net, (int) $month->invoices) : 0,
            'returns_month' => (int) $month->returns,
            'returns_month_count' => (int) $month->returns_count,
            'return_rate' => (int) $month->gross ? round((int) $month->returns * 100 / (int) $month->gross, 1) : 0,
            'products' => DB::table('products')->whereNull('deleted_at')->count(),
            'owners' => DB::table('users')->count(),
            'offline_sales_month' => DB::table('sales')->where('synced_offline', true)->where('business_date', '>=', $monthStart->toDateString())->count(),
            'stock_issues' => DB::table('products')->whereNull('deleted_at')->where('stock_qty', '<', 0)->count(),
            'new_leads' => DB::table('leads')->where('status', 'new')->count(),
            'leads_month' => DB::table('leads')->where('created_at', '>=', $monthStart->copy()->utc())->count(),
            'converted_month' => DB::table('leads')->where('converted_at', '>=', $monthStart->copy()->utc())->count(),
        ];

        // Platform sales, last 30 days.
        $from = $today->copy()->subDays(29);
        $daily = DB::table('daily_summaries')
            ->whereBetween('date', [$from->toDateString(), $today->toDateString()])
            ->groupBy('date')
            ->selectRaw('date, SUM(net_sales) net, SUM(invoice_count) invoices')
            ->get()
            ->keyBy(fn ($r) => substr((string) $r->date, 0, 10));
        $trend = [];
        for ($d = $from->copy(); $d->lte($today); $d->addDay()) {
            $row = $daily->get($d->toDateString());
            $trend[] = ['date' => $d->copy(), 'net' => (int) ($row->net ?? 0), 'invoices' => (int) ($row->invoices ?? 0)];
        }

        $topShops = DB::table('daily_summaries as d')
            ->join('shops as s', 's.id', '=', 'd.shop_id')
            ->whereBetween('d.date', [$monthStart->toDateString(), $today->toDateString()])
            ->groupBy('d.shop_id', 's.name', 's.status')
            ->selectRaw('d.shop_id, s.name, s.status, SUM(d.net_sales) net, SUM(d.invoice_count) invoices')
            ->orderByDesc('net')
            ->limit(5)
            ->get();

        // Active shops that have not sold anything in the last 7 days (or ever) — likely need a call.
        $lastSales = DB::table('sales')->groupBy('shop_id')->selectRaw('shop_id, MAX(sold_at) last_sale')->pluck('last_sale', 'shop_id');
        $attention = Shop::with('owner')->where('status', 'active')->get()
            ->filter(fn ($shop) => ! isset($lastSales[$shop->id]) || Carbon::parse($lastSales[$shop->id])->lt($weekAgo->copy()->utc()))
            ->map(fn ($shop) => ['shop' => $shop, 'last_sale' => isset($lastSales[$shop->id]) ? Carbon::parse($lastSales[$shop->id]) : null])
            ->sortBy(fn ($r) => $r['last_sale']?->timestamp ?? 0)
            ->take(8)
            ->values();

        $recentShops = Shop::with('owner')->latest()->limit(5)->get();

        return view('admin.dashboard', compact('kpis', 'trend', 'topShops', 'attention', 'recentShops', 'lastSales'));
    }

    private function pct(int $current, int $previous): ?float
    {
        return $previous === 0 ? null : round(($current - $previous) * 100 / abs($previous), 1);
    }
}
