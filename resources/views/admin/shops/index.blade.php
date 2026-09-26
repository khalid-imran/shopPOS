@extends('admin.layout')

@section('title', 'Shops')

@section('content')
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">Shops</h1>
        <a href="{{ route('admin.shops.create') }}" class="rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-teal-800">+ New shop</a>
    </div>

    <form method="GET" class="mb-4 flex flex-wrap gap-2">
        <input type="search" name="q" value="{{ request('q') }}" placeholder="Search shop, owner, mobile or email"
               class="min-w-0 flex-1 rounded-lg border border-slate-300 bg-white px-3 py-2">
        <select name="status" class="rounded-lg border border-slate-300 bg-white px-3 py-2">
            <option value="">All statuses</option>
            <option value="active" @selected(request('status') === 'active')>Active</option>
            <option value="inactive" @selected(request('status') === 'inactive')>Inactive</option>
        </select>
        <button class="rounded-lg bg-slate-800 px-4 py-2 text-white">Filter</button>
    </form>

    <div class="overflow-x-auto rounded-xl bg-white shadow-sm">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-slate-200 bg-slate-50 text-xs uppercase text-slate-500">
                <tr>
                    <th class="px-4 py-3">Shop</th>
                    <th class="px-4 py-3">Owner login</th>
                    <th class="px-4 py-3">Invoices</th>
                    <th class="px-4 py-3">Last sale</th>
                    <th class="px-4 py-3">Status</th>
                    <th class="px-4 py-3"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @forelse ($shops as $shop)
                    <tr class="hover:bg-slate-50">
                        <td class="px-4 py-3">
                            <a href="{{ route('admin.shops.show', $shop) }}" class="font-medium text-teal-800 hover:underline">{{ $shop->name }}</a>
                            <div class="text-xs text-slate-500">Created {{ $shop->created_at->format('d M Y') }}</div>
                        </td>
                        <td class="px-4 py-3">
                            {{ $shop->owner?->name }}
                            <div class="text-xs text-slate-500">{{ $shop->owner?->mobile }} {{ $shop->owner?->email }}</div>
                        </td>
                        <td class="px-4 py-3">{{ number_format($salesCounts[$shop->id]->c ?? 0) }}</td>
                        <td class="px-4 py-3 text-slate-500">
                            {{ isset($salesCounts[$shop->id]) ? \Illuminate\Support\Carbon::parse($salesCounts[$shop->id]->last_sale)->diffForHumans() : '—' }}
                        </td>
                        <td class="px-4 py-3">
                            <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $shop->isActive() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
                                {{ ucfirst($shop->status) }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right">
                            <a href="{{ route('admin.shops.show', $shop) }}" class="text-teal-700 hover:underline">Manage</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-slate-500">No shops yet.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="mt-4">{{ $shops->links() }}</div>
@endsection
