<?php

namespace App\Services;

use App\Models\DailySummary;
use App\Models\Sale;
use App\Models\SaleReturn;
use Illuminate\Support\Facades\DB;

/**
 * Maintains the pre-aggregated daily_summaries table that keeps the Dashboard
 * fast for shops with tens of thousands of invoices.
 */
class SummaryService
{
    public function recordSale(Sale $sale): void
    {
        $this->bump($sale->shop_id, $sale->business_date->toDateString(), [
            'gross_sales' => $sale->total,
            'net_sales' => $sale->total,
            'cost' => $sale->cost_total,
            'invoice_count' => 1,
        ]);
    }

    /** Returns count against the day they happen, not the original sale day. */
    public function recordReturn(SaleReturn $return): void
    {
        $this->bump($return->shop_id, $return->business_date->toDateString(), [
            'returns_total' => $return->refund_total,
            'returns_count' => 1,
            'net_sales' => -$return->refund_total,
            'cost' => -$return->cost_total,
        ]);
    }

    private function bump(int $shopId, string $date, array $deltas): void
    {
        DB::table('daily_summaries')->insertOrIgnore([
            'shop_id' => $shopId,
            'date' => $date,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('daily_summaries')
            ->where('shop_id', $shopId)
            ->where('date', $date)
            ->incrementEach($deltas, ['updated_at' => now()]);
    }

    /** Recompute a shop's summaries from raw sales and returns (repair / backfill). */
    public function rebuild(int $shopId): void
    {
        DB::transaction(function () use ($shopId) {
            DailySummary::withoutGlobalScopes()->where('shop_id', $shopId)->delete();

            $sales = Sale::withoutGlobalScopes()->where('shop_id', $shopId)
                ->selectRaw('business_date, SUM(total) as gross, SUM(cost_total) as cost, COUNT(*) as cnt')
                ->groupBy('business_date')->get();
            foreach ($sales as $row) {
                $this->bump($shopId, (string) $row->getRawOriginal('business_date'), [
                    'gross_sales' => (int) $row->gross,
                    'net_sales' => (int) $row->gross,
                    'cost' => (int) $row->cost,
                    'invoice_count' => (int) $row->cnt,
                ]);
            }

            $returns = SaleReturn::withoutGlobalScopes()->where('shop_id', $shopId)
                ->selectRaw('business_date, SUM(refund_total) as refunds, SUM(cost_total) as cost, COUNT(*) as cnt')
                ->groupBy('business_date')->get();
            foreach ($returns as $row) {
                $this->bump($shopId, (string) $row->getRawOriginal('business_date'), [
                    'returns_total' => (int) $row->refunds,
                    'returns_count' => (int) $row->cnt,
                    'net_sales' => -(int) $row->refunds,
                    'cost' => -(int) $row->cost,
                ]);
            }
        });
    }
}
