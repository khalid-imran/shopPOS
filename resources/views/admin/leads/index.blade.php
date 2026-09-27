@extends('admin.layout')

@section('title', 'Enquiries')

@php
    use App\Models\Lead;
    $statusStyle = ['new' => 'bg-amber-100 text-amber-800', 'contacted' => 'bg-sky-100 text-sky-800', 'converted' => 'bg-emerald-100 text-emerald-800', 'closed' => 'bg-slate-200 text-slate-600'];
@endphp

@section('content')
    <div class="mb-5">
        <h1 class="text-2xl font-semibold">Enquiries</h1>
        <p class="text-sm text-slate-500">Enquiries and demo requests from the website. Convert them to customers when they sign up.</p>
    </div>

    <div class="mb-4 flex flex-wrap gap-2 text-sm">
        <a href="{{ route('admin.leads.index', request()->except('status', 'page')) }}"
           class="rounded-full px-3 py-1.5 {{ ! request('status') ? 'bg-slate-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-50' }}">
            All <span class="opacity-70">{{ $counts->sum() }}</span>
        </a>
        @foreach (Lead::STATUSES as $key => $label)
            <a href="{{ route('admin.leads.index', [...request()->except('status', 'page'), 'status' => $key]) }}"
               class="rounded-full px-3 py-1.5 {{ request('status') === $key ? 'bg-slate-800 text-white' : 'bg-white text-slate-600 hover:bg-slate-50' }}">
                {{ $label }} <span class="opacity-70">{{ $counts[$key] ?? 0 }}</span>
            </a>
        @endforeach
    </div>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="hidden" name="status" value="{{ request('status') }}">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search name, shop, mobile or email"
               class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2">
        <select name="type" class="rounded-lg border border-slate-300 bg-white px-3 py-2">
            <option value="">All types</option>
            @foreach (Lead::TYPES as $key => $label)
                <option value="{{ $key }}" @selected(request('type') === $key)>{{ $label }}</option>
            @endforeach
        </select>
        <button class="rounded-lg bg-slate-800 px-4 py-2 text-white">Filter</button>
    </form>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs text-slate-500 uppercase">
                <tr>
                    <th class="px-4 py-3">Received</th>
                    <th class="px-4 py-3">From</th>
                    <th class="px-4 py-3">Type</th>
                    <th class="px-4 py-3">Business</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($leads as $lead)
                    <tr class="hover:bg-slate-50 {{ $lead->status === 'new' ? 'bg-amber-50/40' : '' }}">
                        <td class="px-4 py-3 whitespace-nowrap text-slate-500" title="{{ $lead->created_at->timezone('Asia/Dhaka')->format('d M Y, h:i a') }}">{{ $lead->created_at->diffForHumans() }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.leads.show', $lead) }}" class="font-medium text-teal-800 hover:underline">{{ $lead->name }}</a>
                            <div class="text-xs text-slate-500">{{ $lead->shop_name ?: '—' }} · {{ $lead->mobile }}</div>
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $lead->type === 'demo' ? 'bg-violet-100 text-violet-800' : 'bg-slate-100 text-slate-700' }}">{{ Lead::TYPES[$lead->type] ?? $lead->type }}</span>
                        </td>
                        <td class="px-4 py-3 text-slate-600">{{ Lead::BUSINESS_TYPES[$lead->business_type] ?? '—' }}{{ $lead->city ? ' · '.$lead->city : '' }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $statusStyle[$lead->status] ?? '' }}">{{ Lead::STATUSES[$lead->status] ?? $lead->status }}</span>
                            @if ($lead->shop)
                                <a href="{{ route('admin.shops.show', $lead->shop) }}" class="ml-1 text-xs text-teal-700 hover:underline">{{ $lead->shop->name }}</a>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <a href="{{ route('admin.leads.show', $lead) }}" class="text-teal-700 hover:underline">Open</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-12 text-center text-slate-500">No enquiries yet. They appear here when someone fills in the form on the website.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $leads->links() }}</div>
@endsection
