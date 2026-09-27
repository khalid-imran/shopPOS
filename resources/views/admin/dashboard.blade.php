@extends('admin.layout')

@section('title', 'Dashboard')

@php
    use App\Support\Money;
    use Illuminate\Support\Carbon;

    $change = function (?float $pct, string $label) {
        if ($pct === null) {
            return '<span class="text-xs text-slate-400">No data for '.$label.'</span>';
        }
        $up = $pct >= 0;

        return '<span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium '
            .($up ? 'bg-emerald-50 text-emerald-700' : 'bg-red-50 text-red-700').'">'
            .($up ? '▲' : '▼').' '.abs($pct).'%</span> <span class="text-xs text-slate-500">vs '.$label.'</span>';
    };

    $maxNet = max(1, collect($trend)->max('net'));
    $barW = 900 / count($trend);
@endphp

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">Dashboard</h1>
            <p class="text-sm text-slate-500">All shops · {{ now('Asia/Dhaka')->format('l, j F Y') }}</p>
        </div>
        <a href="{{ route('admin.shops.create') }}" class="rounded-lg bg-teal-700 px-4 py-2.5 text-sm font-medium text-white hover:bg-teal-800">+ New shop</a>
    </div>

    @if ($kpis['new_leads'])
        <a href="{{ route('admin.leads.index', ['status' => 'new']) }}" class="mb-4 flex items-center gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900 hover:bg-amber-100">
            <span class="flex h-8 w-8 items-center justify-center rounded-full bg-amber-400 font-bold text-slate-900">{{ $kpis['new_leads'] }}</span>
            <span class="flex-1"><strong>{{ $kpis['new_leads'] === 1 ? 'New enquiry' : 'New enquiries' }}</strong> from the website {{ $kpis['new_leads'] === 1 ? 'is' : 'are' }} waiting for a call back.</span>
            <span class="font-medium">View &rarr;</span>
        </a>
    @endif

    {{-- Headline KPIs --}}
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        <div class="rounded-xl bg-white p-4 shadow-sm">
            <div class="text-xs font-medium tracking-wide text-slate-500 uppercase">Sales today</div>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ Money::taka($kpis['sales_today']) }}</div>
            <div class="mt-1">{!! $change($kpis['sales_today_change'], 'yesterday') !!}</div>
            <div class="mt-2 text-xs text-slate-500">{{ number_format($kpis['invoices_today']) }} invoices · {{ $kpis['selling_today'] }} shops selling</div>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm">
            <div class="text-xs font-medium tracking-wide text-slate-500 uppercase">Sales this month</div>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ Money::taka($kpis['sales_month']) }}</div>
            <div class="mt-1">{!! $change($kpis['sales_month_change'], 'same days last month') !!}</div>
            <div class="mt-2 text-xs text-slate-500">{{ number_format($kpis['invoices_month']) }} invoices</div>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm">
            <div class="text-xs font-medium tracking-wide text-slate-500 uppercase">Shops</div>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $kpis['active_shops'] }} <span class="text-base font-normal text-slate-500">active</span></div>
            <div class="mt-1 text-xs text-slate-500">{{ $kpis['shops'] }} total · {{ $kpis['inactive_shops'] }} inactive</div>
            <div class="mt-2 text-xs {{ $kpis['new_shops'] ? 'text-emerald-700' : 'text-slate-500' }}">+{{ $kpis['new_shops'] }} new this month</div>
            <div class="mt-1 text-xs text-slate-500">{{ $kpis['leads_month'] }} {{ Str::plural('enquiry', $kpis['leads_month']) }} · {{ $kpis['converted_month'] }} converted this month</div>
        </div>
        <div class="rounded-xl bg-white p-4 shadow-sm">
            <div class="text-xs font-medium tracking-wide text-slate-500 uppercase">Using the app</div>
            <div class="mt-1 text-2xl font-semibold tabular-nums">{{ $kpis['engagement_pct'] }}%</div>
            <div class="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-100">
                <div class="h-full rounded-full bg-teal-600" style="width: {{ min(100, $kpis['engagement_pct']) }}%"></div>
            </div>
            <div class="mt-2 text-xs text-slate-500">{{ $kpis['selling_week'] }} of {{ $kpis['active_shops'] }} active shops sold in the last 7 days</div>
        </div>
    </div>

    {{-- Secondary KPIs --}}
    <div class="mt-3 grid grid-cols-2 gap-3 lg:grid-cols-6">
        @foreach ([
            ['Avg sales / shop', Money::taka($kpis['avg_per_shop']), 'this month, '.$kpis['selling_month'].' selling shops'],
            ['Average basket', Money::taka($kpis['avg_basket']), 'per invoice this month'],
            ['Returns', $kpis['return_rate'].'%', Money::taka($kpis['returns_month']).' · '.$kpis['returns_month_count'].' this month'],
            ['Products', number_format($kpis['products']), 'across all shops'],
            ['Offline sales', number_format($kpis['offline_sales_month']), 'synced this month'],
            ['Stock issues', number_format($kpis['stock_issues']), 'products below zero'],
        ] as [$label, $value, $hint])
            <div class="rounded-xl bg-white p-4 shadow-sm">
                <div class="text-xs text-slate-500">{{ $label }}</div>
                <div class="mt-1 text-lg font-semibold tabular-nums {{ $label === 'Stock issues' && $kpis['stock_issues'] ? 'text-amber-700' : '' }}">{{ $value }}</div>
                <div class="mt-0.5 text-xs text-slate-400">{{ $hint }}</div>
            </div>
        @endforeach
    </div>

    {{-- 30-day trend --}}
    <div class="mt-6 rounded-xl bg-white p-4 shadow-sm sm:p-5">
        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
            <h2 class="font-semibold">Net sales, last 30 days</h2>
            <span class="text-xs text-slate-500">All shops · {{ Money::taka(collect($trend)->sum('net')) }} · {{ number_format(collect($trend)->sum('invoices')) }} invoices</span>
        </div>
        <svg viewBox="0 0 960 200" class="h-auto w-full" role="img" aria-label="Net sales per day, last 30 days">
            @foreach ([0, 0.5, 1] as $g)
                <line x1="40" x2="940" y1="{{ 170 - 150 * $g }}" y2="{{ 170 - 150 * $g }}" stroke="#e2e8f0" stroke-width="1" />
                <text x="36" y="{{ 174 - 150 * $g }}" text-anchor="end" font-size="10" fill="#94a3b8">{{ Money::short($maxNet * $g) }}</text>
            @endforeach
            @foreach ($trend as $i => $day)
                @php($h = max($day['net'] > 0 ? 2 : 0, 150 * max(0, $day['net']) / $maxNet))
                <rect x="{{ 40 + $i * $barW + 2 }}" y="{{ 170 - $h }}" width="{{ max(2, $barW - 4) }}" height="{{ $h }}" rx="2"
                      fill="{{ $loop->last ? '#0f766e' : '#5eead4' }}">
                    <title>{{ $day['date']->format('D j M') }}: {{ Money::taka($day['net']) }} · {{ $day['invoices'] }} invoices</title>
                </rect>
                @if ($i % 5 === 0 || $loop->last)
                    <text x="{{ 40 + $i * $barW + $barW / 2 }}" y="190" text-anchor="middle" font-size="10" fill="#94a3b8">{{ $day['date']->format('j M') }}</text>
                @endif
            @endforeach
        </svg>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        {{-- Top shops --}}
        <div class="rounded-xl bg-white p-4 shadow-sm sm:p-5">
            <h2 class="mb-3 font-semibold">Top shops this month</h2>
            @php($topMax = max(1, $topShops->max('net')))
            @forelse ($topShops as $row)
                <a href="{{ route('admin.shops.show', $row->shop_id) }}" class="block rounded-lg px-2 py-2 hover:bg-slate-50">
                    <div class="flex items-baseline justify-between gap-3 text-sm">
                        <span class="truncate font-medium">{{ $loop->iteration }}. {{ $row->name }}
                            @if ($row->status !== 'active')<span class="ml-1 rounded bg-slate-200 px-1.5 text-xs text-slate-600">inactive</span>@endif
                        </span>
                        <span class="shrink-0 tabular-nums">{{ Money::taka($row->net) }}</span>
                    </div>
                    <div class="mt-1.5 flex items-center gap-2">
                        <div class="h-1.5 flex-1 overflow-hidden rounded-full bg-slate-100">
                            <div class="h-full rounded-full bg-teal-600" style="width: {{ round(max(0, $row->net) * 100 / $topMax) }}%"></div>
                        </div>
                        <span class="w-24 text-right text-xs text-slate-500">{{ number_format($row->invoices) }} invoices</span>
                    </div>
                </a>
            @empty
                <p class="py-6 text-center text-sm text-slate-500">No sales yet this month.</p>
            @endforelse
        </div>

        {{-- Needs attention --}}
        <div class="rounded-xl bg-white p-4 shadow-sm sm:p-5">
            <h2 class="font-semibold">Needs attention</h2>
            <p class="mb-3 text-xs text-slate-500">Active shops with no sale in the last 7 days — they may need help getting started.</p>
            @forelse ($attention as $row)
                <a href="{{ route('admin.shops.show', $row['shop']) }}" class="flex items-center gap-3 rounded-lg px-2 py-2 hover:bg-slate-50">
                    <span class="h-2 w-2 shrink-0 rounded-full {{ $row['last_sale'] ? 'bg-amber-400' : 'bg-red-500' }}"></span>
                    <span class="min-w-0 flex-1">
                        <span class="block truncate text-sm font-medium">{{ $row['shop']->name }}</span>
                        <span class="block truncate text-xs text-slate-500">{{ $row['shop']->owner?->name }} · {{ $row['shop']->owner?->mobile ?? $row['shop']->owner?->email }}</span>
                    </span>
                    <span class="shrink-0 text-xs text-slate-500">
                        {{ $row['last_sale'] ? 'Last sale '.$row['last_sale']->diffForHumans() : 'Never sold' }}
                    </span>
                </a>
            @empty
                <p class="py-6 text-center text-sm text-emerald-700">Every active shop sold something this week.</p>
            @endforelse
        </div>
    </div>

    {{-- Newest shops --}}
    <div class="mt-6 rounded-xl bg-white shadow-sm">
        <div class="flex items-center justify-between px-4 pt-4 sm:px-5">
            <h2 class="font-semibold">Newest shops</h2>
            <a href="{{ route('admin.shops.index') }}" class="text-sm text-teal-700 hover:underline">All shops &rarr;</a>
        </div>
        <div class="overflow-x-auto">
            <table class="mt-3 w-full text-left text-sm">
                <thead class="border-y border-slate-200 bg-slate-50 text-xs text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-2.5 sm:px-5">Shop</th>
                        <th class="px-4 py-2.5">Owner login</th>
                        <th class="px-4 py-2.5">Created</th>
                        <th class="px-4 py-2.5">Last sale</th>
                        <th class="px-4 py-2.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach ($recentShops as $shop)
                        <tr class="hover:bg-slate-50">
                            <td class="px-4 py-2.5 sm:px-5"><a href="{{ route('admin.shops.show', $shop) }}" class="font-medium text-teal-800 hover:underline">{{ $shop->name }}</a></td>
                            <td class="px-4 py-2.5 text-slate-600">{{ $shop->owner?->mobile ?? $shop->owner?->email }}</td>
                            <td class="px-4 py-2.5 text-slate-500">{{ $shop->created_at->diffForHumans() }}</td>
                            <td class="px-4 py-2.5 text-slate-500">{{ isset($lastSales[$shop->id]) ? Carbon::parse($lastSales[$shop->id])->diffForHumans() : '—' }}</td>
                            <td class="px-4 py-2.5">
                                <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $shop->isActive() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">{{ ucfirst($shop->status) }}</span>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endsection
