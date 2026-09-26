<?php

namespace App\Services;

use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Shop;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(
        private StockService $stock,
        private NumberingService $numbers,
        private SummaryService $summaries,
    ) {}

    /**
     * Complete a sale in one transaction: invoice + lines, payments, stock
     * deduction and movements. Idempotent on client_uuid so an offline sale
     * that is re-sent never creates a duplicate.
     *
     * @return array{0: Sale, 1: bool} the sale and whether it was newly created
     */
    public function complete(Shop $shop, array $data, ?int $exchangeCredit = null): array
    {
        if ($existing = Sale::where('client_uuid', $data['client_uuid'])->first()) {
            return [$existing, false];
        }

        try {
            $sale = DB::transaction(fn () => $this->create($shop, $data, $exchangeCredit));
        } catch (UniqueConstraintViolationException $e) {
            // Another request with the same client_uuid won the race.
            if ($existing = Sale::where('client_uuid', $data['client_uuid'])->first()) {
                return [$existing, false];
            }
            throw $e;
        }

        return [$sale, true];
    }

    /** Must be called inside a transaction. */
    public function create(Shop $shop, array $data, ?int $exchangeCredit = null): Sale
    {
        $offline = (bool) ($data['offline'] ?? false);
        $productIds = collect($data['items'])->pluck('product_id')->unique()->sort()->values();
        $products = Product::withTrashed()->whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');

        if ($products->count() !== $productIds->count()) {
            throw ValidationException::withMessages(['items' => __('One or more products were not found.')]);
        }

        $lines = [];
        foreach ($data['items'] as $item) {
            $product = $products[$item['product_id']];
            $lines[] = [
                'qty' => $item['qty'],
                'unit_price' => array_key_exists('unit_price', $item) ? (int) $item['unit_price'] : $product->price,
                'discount_type' => $item['discount_type'] ?? null,
                'discount_value' => $item['discount_value'] ?? 0,
                'tax_rate' => array_key_exists('tax_rate', $item) ? (float) $item['tax_rate'] : $product->effectiveTaxRate(),
            ];
        }

        $calc = CartCalculator::calculate($lines, $data['discount_type'] ?? null, $data['discount_value'] ?? 0);
        $total = $calc['total'];

        [$payments, $tendered, $change] = $this->resolvePayments($data, $total, $exchangeCredit, $offline);

        $soldAt = $this->soldAt($data['sold_at'] ?? null, $offline);

        $sale = Sale::create([
            'invoice_no' => $this->numbers->nextInvoiceNo($shop->id),
            'client_uuid' => $data['client_uuid'],
            'device_id' => $data['device_id'] ?? null,
            'temp_invoice_no' => $data['temp_invoice_no'] ?? null,
            'customer_name' => $data['customer_name'] ?? null,
            'customer_mobile' => $data['customer_mobile'] ?? null,
            'subtotal' => $calc['subtotal'],
            'discount_type' => $calc['discount'] > 0 ? ($data['discount_type'] ?? null) : null,
            'discount_value' => $calc['discount'] > 0 ? ($data['discount_value'] ?? 0) : 0,
            'discount' => $calc['discount'],
            'tax' => $calc['tax'],
            'total' => $total,
            'tendered' => $tendered,
            'change' => $change,
            'status' => 'completed',
            'synced_offline' => $offline,
            'sold_at' => $soldAt,
            'business_date' => $shop->localDate($soldAt),
        ]);

        $costTotal = 0;
        foreach ($data['items'] as $i => $item) {
            $product = $products[$item['product_id']];
            $line = $calc['lines'][$i];
            $qty = $line['qty_m'] / 1000;
            $cost = CartCalculator::lineCost($product->cost_price, $qty);
            $costTotal += $cost;

            $sale->items()->create([
                'product_id' => $product->id,
                'title_snapshot' => $product->title,
                'unit' => $product->unit,
                'qty' => $qty,
                'unit_price' => $lines[$i]['unit_price'],
                'cost_price' => $product->cost_price,
                'discount_type' => $line['discount'] > 0 ? ($item['discount_type'] ?? null) : null,
                'discount_value' => $line['discount'] > 0 ? ($item['discount_value'] ?? 0) : 0,
                'discount' => $line['discount'],
                'line_total' => $line['line_total'],
                'cart_discount_share' => $line['cart_discount_share'],
                'tax_rate' => $line['tax_rate'],
                'tax' => $line['tax'],
                'net_total' => $line['net_total'],
                'category_id' => $product->category_id,
                'brand_id' => $product->brand_id,
            ]);

            // Stock may go negative (e.g. two offline devices sold the last unit); it shows in "Stock issues".
            $this->stock->move($product, 'sale', -$qty, ['ref_type' => 'sale', 'ref_id' => $sale->id]);
            $product->sold_qty = round($product->sold_qty + $qty, 3);
            if (! $product->last_sold_at || $product->last_sold_at->lt($soldAt)) {
                $product->last_sold_at = $soldAt;
            }
            $product->save();
        }

        foreach ($payments as $payment) {
            $sale->payments()->create($payment);
        }

        $sale->cost_total = $costTotal;
        $sale->save();

        $this->summaries->recordSale($sale);

        return $sale;
    }

    /**
     * Payments are the amounts applied to the bill. Only cash can be over-tendered
     * (the difference is change). Exchange credit from a return is applied first.
     *
     * @return array{0: array<int, array>, 1: int, 2: int}
     */
    private function resolvePayments(array $data, int $total, ?int $exchangeCredit, bool $offline): array
    {
        $payments = [];
        $remaining = $total;

        if ($exchangeCredit !== null && $exchangeCredit > 0) {
            $applied = min($exchangeCredit, $total);
            if ($applied > 0) {
                $payments[] = ['method' => 'exchange', 'amount' => $applied, 'txn_ref' => null];
            }
            $remaining -= $applied;
        }

        $requested = collect($data['payments'] ?? [])
            ->filter(fn ($p) => (int) $p['amount'] > 0)
            ->map(fn ($p) => [
                'method' => $p['method'],
                'amount' => (int) $p['amount'],
                'txn_ref' => $p['txn_ref'] ?? null,
            ])->values();

        $sum = $requested->sum('amount');

        if ($sum !== $remaining) {
            if (! $offline) {
                throw ValidationException::withMessages([
                    'payments' => __('Payments (:paid) must equal the amount due (:due).', ['paid' => $sum, 'due' => $remaining]),
                ]);
            }
            // An offline sale already happened at the counter: never reject it, fold any
            // rounding difference into the first payment so the books still balance.
            if ($requested->isEmpty()) {
                $requested->push(['method' => 'cash', 'amount' => 0, 'txn_ref' => null]);
            }
            $first = $requested[0];
            $first['amount'] = max(0, $first['amount'] + ($remaining - $sum));
            $requested[0] = $first;
        }

        foreach ($requested as $p) {
            $payments[] = $p;
        }

        $cashApplied = collect($payments)->where('method', 'cash')->sum('amount');
        $tendered = (int) ($data['tendered'] ?? 0);
        if ($tendered < $cashApplied) {
            $tendered = $cashApplied;
        }
        $change = $tendered - $cashApplied;

        return [$payments, $tendered, $change];
    }

    private function soldAt(?string $clientTime, bool $offline): Carbon
    {
        if (! $offline || ! $clientTime) {
            return now();
        }

        $at = Carbon::parse($clientTime)->utc();

        // Guard against a badly set device clock.
        if ($at->isFuture() || $at->lt(now()->subDays(60))) {
            return now();
        }

        return $at;
    }

    public static function allowedPaymentMethods(): array
    {
        return Payment::METHODS;
    }
}
