@extends('admin.layout')

@section('title', 'New shop')

@section('content')
    <a href="{{ $lead ? route('admin.leads.show', $lead) : route('admin.shops.index') }}" class="text-sm text-teal-700 hover:underline">
        &larr; {{ $lead ? 'Back to enquiry' : 'All shops' }}
    </a>
    <h1 class="mb-5 mt-2 text-2xl font-semibold">{{ $lead ? 'Convert enquiry to customer' : 'Create shop' }}</h1>

    @if ($lead)
        <div class="mb-4 max-w-xl rounded-lg border border-sky-200 bg-sky-50 px-4 py-3 text-sm text-sky-900">
            Pre-filled from <strong>{{ $lead->name }}</strong>'s {{ strtolower(\App\Models\Lead::TYPES[$lead->type] ?? 'enquiry') }}
            ({{ $lead->created_at->format('d M Y') }}). Check the details, then create the shop — the owner can log in straight away.
        </div>
    @endif

    <form method="POST" action="{{ route('admin.shops.store') }}" onsubmit="const b = this.querySelector('button:last-of-type'); b.disabled = true; b.textContent = 'Creating… (demo products can take a few seconds)'" class="max-w-xl space-y-4 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @if ($lead)
            <input type="hidden" name="lead_id" value="{{ $lead->id }}">
        @endif
        @include('admin.shops._field', ['name' => 'shop_name', 'label' => 'Shop name', 'required' => true, 'value' => $lead?->shop_name])
        @include('admin.shops._field', ['name' => 'owner_name', 'label' => 'Owner name', 'required' => true, 'value' => $lead?->name])
        <div class="grid gap-4 sm:grid-cols-2">
            @include('admin.shops._field', ['name' => 'mobile', 'label' => 'Mobile (login)', 'placeholder' => '01XXXXXXXXX', 'value' => $lead?->mobile])
            @include('admin.shops._field', ['name' => 'email', 'label' => 'Email (login)', 'type' => 'email', 'value' => $lead?->email])
        </div>
        <p class="-mt-2 text-xs text-slate-500">The owner can sign in with either the mobile number or the email. At least one is required.</p>
        @include('admin.shops._field', ['name' => 'address', 'label' => 'Shop address', 'value' => $lead?->city])
        @include('admin.shops._field', ['name' => 'password', 'label' => 'Starting password', 'required' => true, 'value' => '12345678'])
        <p class="-mt-2 text-xs text-slate-500">Default is 12345678 — ask the owner to change it under Settings → Account after the first login.</p>
        <div class="border-t border-slate-100 pt-4">
            @include('admin.shops._catalog')
            @if ($lead?->suggestedCatalog())
                <p class="mt-2 text-xs text-slate-500">
                    They run a <strong>{{ strtolower(\App\Models\Lead::BUSINESS_TYPES[$lead->business_type]) }}</strong> — the
                    “{{ \Illuminate\Support\Str::before(\App\Services\DemoCatalog::TYPES[$lead->suggestedCatalog()], ' (') }}” catalogue is a good starting point if they want sample products.
                </p>
            @endif
        </div>
        <button class="rounded-lg bg-teal-700 px-5 py-2.5 font-medium text-white hover:bg-teal-800">Create shop &amp; owner login</button>
    </form>
@endsection
