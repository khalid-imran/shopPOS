<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\Product;
use App\Models\Sale;
use App\Services\SaleService;
use App\Support\DateRange;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SaleController extends Controller
{
    public function __construct(private Tenant $tenant) {}

    public function index(Request $request)
    {
        $query = Sale::query();

        if ($q = trim((string) $request->input('q'))) {
            $query->where(fn ($w) => $w->where('invoice_no', 'like', "%{$q}%")
                ->orWhere('temp_invoice_no', $q)
                ->orWhere('customer_mobile', 'like', "%{$q}%")
                ->orWhere('customer_name', 'like', "%{$q}%"));
        }
        if ($method = $request->input('payment_method')) {
            $methods = $method === 'mobile' ? Payment::MOBILE_BANKING : [$method];
            $query->whereHas('payments', fn ($p) => $p->whereIn('method', $methods));
        }
        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }
        [$from, $to] = DateRange::resolve($this->tenant->shop(), $request);
        if ($from) {
            $query->whereBetween('business_date', [$from, $to]);
        }

        $totals = (clone $query)->reorder()
            ->selectRaw('COUNT(*) as cnt, COALESCE(SUM(total),0) as total, COALESCE(SUM(refunded_total),0) as refunded')
            ->first();

        $page = $query->with('payments:id,sale_id,method,amount')->withCount('items')->latest('sold_at')->latest('id')->paginate(min((int) $request->input('per_page', 25), 100));

        return response()->json([
            ...$page->toArray(),
            'summary' => ['count' => (int) $totals->cnt, 'total' => (int) $totals->total, 'refunded' => (int) $totals->refunded],
        ]);
    }

    public function show(Sale $sale)
    {
        return $this->present($sale);
    }

    /** Find an invoice by scanned QR / typed invoice number / temporary offline number. */
    public function find(Request $request)
    {
        $code = trim((string) $request->input('code'));
        $sale = $code === '' ? null : Sale::where(fn ($q) => $q->where('invoice_no', $code)
            ->orWhere('temp_invoice_no', $code)
            ->orWhere('client_uuid', $code))->first();

        if (! $sale && $code !== '') {
            // Customer mobile: most recent invoices for that number.
            $matches = Sale::where('customer_mobile', $code)->latest('id')->limit(20)
                ->get(['id', 'invoice_no', 'customer_name', 'customer_mobile', 'total', 'status', 'sold_at']);
            if ($matches->isNotEmpty()) {
                return ['matches' => $matches];
            }
        }

        return $sale ? $this->present($sale) : response()->json(['message' => __('Invoice not found')], 404);
    }

    /** Recent invoices with lines, cached on the device so returns work offline. */
    public function recent()
    {
        return Sale::with(['items', 'payments'])->latest('id')->limit(300)->get()
            ->map(fn (Sale $s) => $this->present($s, false));
    }

    public function store(Request $request, SaleService $service)
    {
        $data = $request->validate(self::rules());
        [$sale, $created] = $service->complete($this->tenant->shop(), $data);

        return response()->json($this->present($sale), $created ? 201 : 200);
    }

    public static function rules(string $prefix = ''): array
    {
        return [
            $prefix.'client_uuid' => ['required', 'uuid'],
            $prefix.'device_id' => ['nullable', 'string', 'max:64'],
            $prefix.'temp_invoice_no' => ['nullable', 'string', 'max:48'],
            $prefix.'offline' => ['boolean'],
            $prefix.'sold_at' => ['nullable', 'date'],
            $prefix.'customer_name' => ['nullable', 'string', 'max:255'],
            $prefix.'customer_mobile' => ['nullable', 'string', 'max:20'],
            $prefix.'discount_type' => ['nullable', Rule::in(['fixed', 'percent'])],
            $prefix.'discount_value' => ['nullable', 'numeric', 'min:0'],
            $prefix.'items' => ['required', 'array', 'min:1', 'max:500'],
            $prefix.'items.*.product_id' => ['required', 'integer'],
            $prefix.'items.*.qty' => ['required', 'numeric', 'gt:0', 'max:1000000'],
            $prefix.'items.*.unit_price' => ['nullable', 'integer', 'min:0'],
            $prefix.'items.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            $prefix.'items.*.discount_type' => ['nullable', Rule::in(['fixed', 'percent'])],
            $prefix.'items.*.discount_value' => ['nullable', 'numeric', 'min:0'],
            $prefix.'payments' => ['nullable', 'array', 'max:6'],
            $prefix.'payments.*.method' => ['required', Rule::in(Payment::METHODS)],
            $prefix.'payments.*.amount' => ['required', 'integer', 'min:0'],
            $prefix.'payments.*.txn_ref' => ['nullable', 'string', 'max:64'],
            $prefix.'tendered' => ['nullable', 'integer', 'min:0'],
        ];
    }

    public function present(Sale $sale, bool $withReturns = true): array
    {
        $sale->loadMissing(['items', 'payments']);
        if ($withReturns) {
            $sale->loadMissing(['returns.items', 'returns.payments']);
        }

        $productUnits = Product::withTrashed()->whereIn('id', $sale->items->pluck('product_id')->filter())->pluck('unit', 'id');

        return [
            ...$sale->toArray(),
            'items' => $sale->items->map(fn ($i) => [
                ...$i->toArray(),
                'returnable_qty' => $i->returnableQty(),
                'unit' => $i->unit ?? ($productUnits[$i->product_id] ?? 'pcs'),
            ])->all(),
            'returns' => $withReturns ? $sale->returns->toArray() : [],
        ];
    }
}
