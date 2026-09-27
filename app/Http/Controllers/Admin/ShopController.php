<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Sale;
use App\Models\Shop;
use App\Models\User;
use App\Services\DemoCatalog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** SaaS operator: create shops + owner logins, reset passwords, activate / deactivate. */
class ShopController extends Controller
{
    public function index(Request $request)
    {
        $shops = Shop::query()
            ->with('owner')
            ->when($request->filled('q'), function ($query) use ($request) {
                $q = $request->input('q');
                $query->where(fn ($w) => $w->where('name', 'like', "%{$q}%")
                    ->orWhereHas('users', fn ($u) => $u->where('name', 'like', "%{$q}%")
                        ->orWhere('mobile', 'like', "%{$q}%")
                        ->orWhere('email', 'like', "%{$q}%")));
            })
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $salesCounts = Sale::withoutGlobalScopes()->whereIn('shop_id', $shops->pluck('id'))
            ->groupBy('shop_id')->selectRaw('shop_id, COUNT(*) c, MAX(sold_at) last_sale')->get()->keyBy('shop_id');

        return view('admin.shops.index', compact('shops', 'salesCounts'));
    }

    public function create(Request $request)
    {
        // Converting an enquiry: pre-fill the form from what the prospect told us.
        $lead = $request->filled('lead') ? Lead::find($request->input('lead')) : null;

        return view('admin.shops.create', compact('lead'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'shop_name' => ['required', 'string', 'max:120'],
            'owner_name' => ['required', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:20', 'required_without:email', Rule::unique(User::class)],
            'email' => ['nullable', 'email', 'max:255', 'required_without:mobile', Rule::unique(User::class)],
            'password' => ['required', 'string', 'min:8'],
            'catalog' => ['nullable', Rule::in([...array_keys(DemoCatalog::TYPES), 'all'])],
            'sample_sales' => ['nullable', 'boolean'],
            'address' => ['nullable', 'string', 'max:255'],
            'lead_id' => ['nullable', 'integer', 'exists:leads,id'],
        ]);

        $shop = DB::transaction(function () use ($data) {
            $shop = Shop::create([
                'name' => $data['shop_name'],
                'address' => $data['address'] ?? null,
                'phone' => $data['mobile'] ?? null,
                'email' => $data['email'] ?? null,
            ]);
            $shop->users()->create([
                'name' => $data['owner_name'],
                'mobile' => $data['mobile'] ?? null,
                'email' => isset($data['email']) ? strtolower($data['email']) : null,
                'password' => $data['password'],
            ]);

            if (! empty($data['lead_id'])) {
                Lead::whereKey($data['lead_id'])->update(['status' => 'converted', 'shop_id' => $shop->id, 'converted_at' => now()]);
            }

            return $shop;
        });

        $status = 'Shop created. Share the login with the owner.'.(! empty($data['lead_id']) ? ' The enquiry is marked as converted.' : '');
        if (! empty($data['catalog'])) {
            $status .= ' '.$this->loadCatalog($shop, $data['catalog'], (bool) ($data['sample_sales'] ?? false));
        }

        return redirect()->route('admin.shops.show', $shop)->with('status', $status);
    }

    /** Load a 100-product demo catalogue (optionally with 30 days of sample sales) into a shop. */
    public function demoCatalog(Request $request, Shop $shop)
    {
        $data = $request->validate([
            'catalog' => ['required', Rule::in([...array_keys(DemoCatalog::TYPES), 'all'])],
            'sample_sales' => ['nullable', 'boolean'],
        ]);

        return back()->with('status', $this->loadCatalog($shop, $data['catalog'], (bool) ($data['sample_sales'] ?? false)));
    }

    private function loadCatalog(Shop $shop, string $catalog, bool $sampleSales): string
    {
        set_time_limit(600); // sample sales run through the real sale service
        $types = $catalog === 'all' ? array_keys(DemoCatalog::TYPES) : [$catalog];
        $created = $skipped = $sales = 0;
        foreach ($types as $type) {
            $r = app(DemoCatalog::class)->load($shop, $type, $sampleSales ? 30 : 0);
            $created += $r['created'];
            $skipped += $r['skipped'];
            $sales += $r['sales'];
        }

        return "Demo catalogue loaded: {$created} products added"
            .($skipped ? ", {$skipped} already existed" : '')
            .($sales ? ", {$sales} sample sales generated" : '').'.';
    }

    public function show(Shop $shop)
    {
        $shop->load('owner', 'invoiceSetting');
        $stats = [
            'products' => DB::table('products')->where('shop_id', $shop->id)->whereNull('deleted_at')->count(),
            'sales' => DB::table('sales')->where('shop_id', $shop->id)->count(),
            'last_sale' => DB::table('sales')->where('shop_id', $shop->id)->max('sold_at'),
        ];

        return view('admin.shops.show', compact('shop', 'stats'));
    }

    public function update(Request $request, Shop $shop)
    {
        $owner = $shop->owner;
        $data = $request->validate([
            'shop_name' => ['required', 'string', 'max:120'],
            'owner_name' => ['required', 'string', 'max:120'],
            'mobile' => ['nullable', 'string', 'max:20', 'required_without:email', Rule::unique(User::class)->ignore($owner?->id)],
            'email' => ['nullable', 'email', 'max:255', 'required_without:mobile', Rule::unique(User::class)->ignore($owner?->id)],
        ]);

        DB::transaction(function () use ($shop, $owner, $data) {
            $shop->update(['name' => $data['shop_name']]);
            $owner?->update([
                'name' => $data['owner_name'],
                'mobile' => $data['mobile'] ?? null,
                'email' => isset($data['email']) ? strtolower($data['email']) : null,
            ]);
        });

        return back()->with('status', 'Shop updated.');
    }

    public function toggleStatus(Shop $shop)
    {
        $shop->update(['status' => $shop->isActive() ? 'inactive' : 'active']);

        if (! $shop->isActive()) {
            // Sign the owner out everywhere.
            DB::table('sessions')->whereIn('user_id', $shop->users()->pluck('id'))->delete();
            $shop->users()->update(['remember_token' => null]);
        }

        return back()->with('status', $shop->isActive() ? 'Shop activated.' : 'Shop deactivated. The owner has been signed out.');
    }

    public function resetPassword(Request $request, Shop $shop)
    {
        $data = $request->validate(['password' => ['required', 'string', 'min:8']]);
        $owner = $shop->owner;
        abort_unless($owner, 404);

        $owner->update(['password' => $data['password'], 'remember_token' => null]);
        DB::table('sessions')->where('user_id', $owner->id)->delete();

        return back()->with('status', 'Password reset. Share the new password with the owner.');
    }
}
