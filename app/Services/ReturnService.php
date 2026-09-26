<?php

namespace App\Services;

use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Shop;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReturnService
{
    public function __construct(
        private StockService $stock,
        private NumberingService $numbers,
        private SummaryService $summaries,
        private SaleService $sales,
    ) {}

    /**
     * Save a return, its refund and the stock movements together. With
     * refund_method=exchange and an exchange_sale payload, the new sale is created
     * in the same transaction and the returned value is applied as credit.
     */
    public function create(Shop $shop, Sale $sale, array $data): SaleReturn
    {
        if (! empty($data['client_uuid']) && $existing = SaleReturn::where('client_uuid', $data['client_uuid'])->first()) {
            return $existing;
        }

        try {
            return DB::transaction(fn () => $this->store($shop, $sale, $data));
        } catch (UniqueConstraintViolationException $e) {
            if (! empty($data['client_uuid']) && $existing = SaleReturn::where('client_uuid', $data['client_uuid'])->first()) {
                return $existing;
            }
            throw $e;
        }
    }

    private function store(Shop $shop, Sale $sale, array $data): SaleReturn
    {
        $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();
        $saleItems = $sale->items()->lockForUpdate()->get()->keyBy('id');

        $requested = collect($data['items'])->filter(fn ($i) => (float) $i['qty'] > 0)->values();
        if ($requested->isEmpty()) {
            throw ValidationException::withMessages(['items' => __('Select at least one item to return.')]);
        }

        $productIds = $saleItems->whereIn('id', $requested->pluck('sale_item_id'))->pluck('product_id')->filter()->unique()->sort()->values();
        $products = Product::withTrashed()->whereIn('id', $productIds)->lockForUpdate()->get()->keyBy('id');

        $returnedAt = $this->returnedAt($data['returned_at'] ?? null, (bool) ($data['offline'] ?? false));
        $method = $data['refund_method'];

        $return = SaleReturn::create([
            'return_no' => $this->numbers->nextReturnNo($shop->id),
            'client_uuid' => $data['client_uuid'] ?? null,
            'sale_id' => $sale->id,
            'refund_total' => 0,
            'refund_method' => $method,
            'note' => $data['note'] ?? null,
            'returned_at' => $returnedAt,
            'business_date' => $shop->localDate($returnedAt),
        ]);

        $refundTotal = 0;
        $costTotal = 0;

        foreach ($requested as $index => $req) {
            $item = $saleItems->get($req['sale_item_id']);
            if (! $item) {
                throw ValidationException::withMessages(["items.$index.sale_item_id" => __('This item is not on the invoice.')]);
            }

            $qty = round((float) $req['qty'], 3);
            if ($qty > $item->returnableQty() + 0.0005) {
                throw ValidationException::withMessages([
                    "items.$index.qty" => __('Only :qty of ":title" can still be returned.', ['qty' => $item->returnableQty(), 'title' => $item->title_snapshot]),
                ]);
            }
            if (! in_array($item->unit, Product::DECIMAL_UNITS, true) && floor($qty) != $qty) {
                throw ValidationException::withMessages(["items.$index.qty" => __('Quantity must be a whole number.')]);
            }

            $amount = CartCalculator::refundFor($item->net_total, $item->refunded_amount, $item->qty, $item->returned_qty, $qty);
            $cost = CartCalculator::lineCost($item->cost_price, $qty);
            $resellable = (bool) $req['resellable'];

            $return->items()->create([
                'sale_item_id' => $item->id,
                'product_id' => $item->product_id,
                'qty' => $qty,
                'reason' => $req['reason'],
                'reason_note' => $req['reason_note'] ?? null,
                'resellable' => $resellable,
                'amount' => $amount,
                'cost' => $cost,
            ]);

            $item->returned_qty = round($item->returned_qty + $qty, 3);
            $item->refunded_amount += $amount;
            $item->save();

            $refundTotal += $amount;
            $costTotal += $cost;

            if ($item->product_id && $product = $products->get($item->product_id)) {
                $ref = ['ref_type' => 'return', 'ref_id' => $return->id, 'reason' => $req['reason'], 'note' => $req['reason_note'] ?? null];
                if ($resellable) {
                    $this->stock->move($product, 'return', $qty, $ref);
                } else {
                    // Not resellable: recorded as damaged, stock is not increased.
                    $this->stock->record($product, 'damaged', $ref);
                }
                $product->sold_qty = round(max(0, $product->sold_qty - $qty), 3);
                $product->save();
            }
        }

        $return->refund_total = $refundTotal;
        $return->cost_total = $costTotal;

        if ($method === 'exchange') {
            $this->exchange($shop, $return, $data);
        } else {
            $return->payments()->create([
                'method' => $method === 'original' ? $this->originalMethod($sale) : 'cash',
                'amount' => $refundTotal,
            ]);
        }

        $return->save();

        $sale->refunded_total += $refundTotal;
        $fullyReturned = $saleItems->every(fn ($i) => $i->returned_qty + 0.0005 >= $i->qty);
        $sale->status = $fullyReturned ? 'returned' : 'partially_returned';
        $sale->save();

        $this->summaries->recordReturn($return);

        return $return;
    }

    /** Returned value becomes credit on a new cart; the customer pays or receives the difference. */
    private function exchange(Shop $shop, SaleReturn $return, array $data): void
    {
        if (empty($data['exchange_sale']['items'])) {
            throw ValidationException::withMessages(['exchange_sale' => __('Add the new items for the exchange.')]);
        }

        $credit = $return->refund_total;
        $newSale = $this->sales->create($shop, $data['exchange_sale'], $credit);
        $return->exchange_sale_id = $newSale->id;

        $difference = $credit - $newSale->total;
        if ($difference > 0) {
            $return->payments()->create(['method' => 'cash', 'amount' => $difference]);
        }
    }

    private function originalMethod(Sale $sale): string
    {
        return $sale->payments()->where('method', '!=', 'exchange')->orderByDesc('amount')->value('method') ?? 'cash';
    }

    private function returnedAt(?string $clientTime, bool $offline): Carbon
    {
        if (! $offline || ! $clientTime) {
            return now();
        }
        $at = Carbon::parse($clientTime)->utc();

        return ($at->isFuture() || $at->lt(now()->subDays(60))) ? now() : $at;
    }
}
