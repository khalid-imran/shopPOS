@extends('admin.layout')

@section('title', $shop->name)

@section('content')
    <a href="{{ route('admin.shops.index') }}" class="text-sm text-teal-700 hover:underline">&larr; All shops</a>
    <div class="mb-5 mt-2 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-semibold">{{ $shop->name }}</h1>
        @if ($shop->is_demo)
            <span class="rounded-full bg-violet-100 px-2.5 py-1 text-xs font-medium text-violet-800" title="Shared demo shop on the landing page — reset every night">Public demo</span>
        @endif
        <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $shop->isActive() ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' }}">
            {{ ucfirst($shop->status) }}
        </span>
    </div>

    <div class="mb-6 grid gap-3 sm:grid-cols-3">
        <div class="rounded-xl bg-white p-4 shadow-sm"><div class="text-xs text-slate-500">Products</div><div class="text-xl font-semibold">{{ number_format($stats['products']) }}</div></div>
        <div class="rounded-xl bg-white p-4 shadow-sm"><div class="text-xs text-slate-500">Invoices</div><div class="text-xl font-semibold">{{ number_format($stats['sales']) }}</div></div>
        <div class="rounded-xl bg-white p-4 shadow-sm"><div class="text-xs text-slate-500">Last sale</div><div class="text-xl font-semibold">{{ $stats['last_sale'] ? \Illuminate\Support\Carbon::parse($stats['last_sale'])->diffForHumans() : '—' }}</div></div>
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <form method="POST" action="{{ route('admin.shops.update', $shop) }}" class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
            @csrf @method('PUT')
            <h2 class="font-semibold">Shop &amp; owner login</h2>
            @include('admin.shops._field', ['name' => 'shop_name', 'label' => 'Shop name', 'required' => true, 'value' => $shop->name])
            @include('admin.shops._field', ['name' => 'owner_name', 'label' => 'Owner name', 'required' => true, 'value' => $shop->owner?->name])
            <div class="grid gap-4 sm:grid-cols-2">
                @include('admin.shops._field', ['name' => 'mobile', 'label' => 'Mobile (login)', 'value' => $shop->owner?->mobile])
                @include('admin.shops._field', ['name' => 'email', 'label' => 'Email (login)', 'type' => 'email', 'value' => $shop->owner?->email])
            </div>
            <button class="rounded-lg bg-teal-700 px-5 py-2.5 font-medium text-white hover:bg-teal-800">Save</button>
        </form>

        <div class="space-y-6">
            <form method="POST" action="{{ route('admin.shops.password', $shop) }}" class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
                @csrf
                <h2 class="font-semibold">Reset owner password</h2>
                <p class="text-sm text-slate-500">The owner is signed out on all devices and must use the new password.</p>
                @include('admin.shops._field', ['name' => 'password', 'label' => 'New password', 'required' => true, 'value' => '12345678'])
                <button class="rounded-lg bg-slate-800 px-5 py-2.5 font-medium text-white hover:bg-slate-900">Reset password</button>
            </form>

            <form method="POST" action="{{ route('admin.shops.demo', $shop) }}" onsubmit="const b = this.querySelector('button:last-of-type'); b.disabled = true; b.textContent = 'Loading…'" class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
                @csrf
                <h2 class="font-semibold">Load demo products</h2>
                <p class="text-sm text-slate-500">Adds a ready-made catalogue with prices, stock and barcodes, for demos. Products already in the shop are skipped.</p>
                @include('admin.shops._catalog', ['required' => true])
                <button class="rounded-lg bg-slate-800 px-5 py-2.5 font-medium text-white hover:bg-slate-900">Load products</button>
            </form>

            <form method="POST" action="{{ route('admin.shops.toggle', $shop) }}" class="rounded-xl bg-white p-6 shadow-sm"
                  onsubmit="return confirm('{{ $shop->isActive() ? 'Deactivate this shop? The owner will be signed out and cannot log in.' : 'Activate this shop?' }}')">
                @csrf
                <h2 class="mb-2 font-semibold">{{ $shop->isActive() ? 'Deactivate shop' : 'Activate shop' }}</h2>
                <p class="mb-4 text-sm text-slate-500">
                    {{ $shop->isActive() ? 'A deactivated shop cannot sign in. Its data is kept.' : 'The owner will be able to sign in again.' }}
                </p>
                <button class="rounded-lg px-5 py-2.5 font-medium text-white {{ $shop->isActive() ? 'bg-red-600 hover:bg-red-700' : 'bg-emerald-600 hover:bg-emerald-700' }}">
                    {{ $shop->isActive() ? 'Deactivate' : 'Activate' }}
                </button>
            </form>
        </div>
    </div>
@endsection
