<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Enquiries and demo requests from the landing page, and turning them into customers. */
class LeadController extends Controller
{
    public function index(Request $request)
    {
        $leads = Lead::query()
            ->with('shop:id,name')
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->input('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->input('type')))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = $request->input('q');
                $q->where(fn ($w) => $w->where('name', 'like', "%{$term}%")
                    ->orWhere('shop_name', 'like', "%{$term}%")
                    ->orWhere('mobile', 'like', "%{$term}%")
                    ->orWhere('email', 'like', "%{$term}%"));
            })
            ->orderByRaw("status = 'new' desc")
            ->latest()
            ->paginate(25)
            ->withQueryString();

        $counts = Lead::query()->selectRaw('status, COUNT(*) c')->groupBy('status')->pluck('c', 'status');

        return view('admin.leads.index', compact('leads', 'counts'));
    }

    public function show(Lead $lead)
    {
        return view('admin.leads.show', compact('lead'));
    }

    public function update(Request $request, Lead $lead)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(Lead::STATUSES))],
            'admin_note' => ['nullable', 'string', 'max:5000'],
        ]);

        if ($data['status'] === 'contacted' && ! $lead->contacted_at) {
            $data['contacted_at'] = now();
        }
        $lead->update($data);

        return back()->with('status', 'Enquiry updated.');
    }

    /** Open the create-shop form pre-filled from the enquiry; saving it marks the lead converted. */
    public function convert(Lead $lead)
    {
        if ($lead->status === 'converted' && $lead->shop_id) {
            return redirect()->route('admin.shops.show', $lead->shop_id)->with('status', 'This enquiry is already a customer.');
        }

        if (! $lead->contacted_at) {
            $lead->update(['contacted_at' => now(), 'status' => $lead->status === 'new' ? 'contacted' : $lead->status]);
        }

        return redirect()->route('admin.shops.create', ['lead' => $lead->id]);
    }
}
