<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Models\ReturnItem;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Services\ReturnService;
use App\Support\DateRange;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ReturnController extends Controller
{
    public function __construct(private Tenant $tenant) {}

    public function index(Request $request)
    {
        $query = SaleReturn::query();

        if ($q = trim((string) $request->input('q'))) {
            $query->where(fn ($w) => $w->where('return_no', 'like', "%{$q}%")
                ->orWhereHas('sale', fn ($s) => $s->where('invoice_no', 'like', "%{$q}%")->orWhere('customer_mobile', 'like', "%{$q}%")));
        }
        [$from, $to] = DateRange::resolve($this->tenant->shop(), $request);
        if ($from) {
            $query->whereBetween('business_date', [$from, $to]);
        }

        $totals = (clone $query)->reorder()->selectRaw('COUNT(*) cnt, COALESCE(SUM(refund_total),0) total')->first();
        $page = $query->with(['sale:id,invoice_no,customer_name,customer_mobile'])->withCount('items')->latest('returned_at')->latest('id')->paginate(25);

        return response()->json([
            ...$page->toArray(),
            'summary' => ['count' => (int) $totals->cnt, 'total' => (int) $totals->total],
        ]);
    }

    public function show(SaleReturn $return)
    {
        return $this->present($return);
    }

    public function store(Request $request, ReturnService $service)
    {
        $data = $request->validate([
            'sale_id' => ['required', 'integer'],
            'client_uuid' => ['nullable', 'uuid'],
            'offline' => ['boolean'],
            'returned_at' => ['nullable', 'date'],
            'refund_method' => ['required', Rule::in(['cash', 'original', 'exchange'])],
            'note' => ['nullable', 'string', 'max:255'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.sale_item_id' => ['required', 'integer'],
            'items.*.qty' => ['required', 'numeric', 'min:0'],
            'items.*.reason' => ['required', Rule::in(ReturnItem::REASONS)],
            'items.*.reason_note' => ['nullable', 'string', 'max:255'],
            'items.*.resellable' => ['required', 'boolean'],
            'exchange_sale' => ['nullable', 'array', 'required_if:refund_method,exchange'],
            ...collect(SaleController::rules('exchange_sale.'))
                ->map(fn ($rules) => array_map(fn ($r) => $r === 'required' ? 'required_with:exchange_sale' : $r, $rules))
                ->all(),
        ]);

        $sale = Sale::findOrFail($data['sale_id']);
        $return = $service->create($this->tenant->shop(), $sale, $data);

        return response()->json($this->present($return), 201);
    }

    private function present(SaleReturn $return): array
    {
        $return->loadMissing(['items.saleItem', 'payments', 'sale', 'exchangeSale.items', 'exchangeSale.payments']);

        return [
            ...$return->toArray(),
            'items' => $return->items->map(fn ($i) => [
                ...$i->toArray(),
                'title' => $i->saleItem?->title_snapshot,
                'unit' => $i->saleItem?->unit,
                'unit_price' => $i->saleItem?->unit_price,
            ])->all(),
            'sale' => $return->sale?->only(['id', 'invoice_no', 'customer_name', 'customer_mobile', 'total', 'sold_at', 'status']),
            'payment_methods' => Payment::METHODS,
        ];
    }
}
