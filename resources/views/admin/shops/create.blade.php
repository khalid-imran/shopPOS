@extends('admin.layout')

@section('title', 'New shop')

@section('content')
    <a href="{{ route('admin.shops.index') }}" class="text-sm text-teal-700 hover:underline">&larr; All shops</a>
    <h1 class="mb-5 mt-2 text-2xl font-semibold">Create shop</h1>

    <form method="POST" action="{{ route('admin.shops.store') }}" onsubmit="const b = this.querySelector('button:last-of-type'); b.disabled = true; b.textContent = 'Creating… (demo products can take a few seconds)'" class="max-w-xl space-y-4 rounded-xl bg-white p-6 shadow-sm">
        @csrf
        @include('admin.shops._field', ['name' => 'shop_name', 'label' => 'Shop name', 'required' => true])
        @include('admin.shops._field', ['name' => 'owner_name', 'label' => 'Owner name', 'required' => true])
        <div class="grid gap-4 sm:grid-cols-2">
            @include('admin.shops._field', ['name' => 'mobile', 'label' => 'Mobile (login)', 'placeholder' => '01XXXXXXXXX'])
            @include('admin.shops._field', ['name' => 'email', 'label' => 'Email (login)', 'type' => 'email'])
        </div>
        <p class="-mt-2 text-xs text-slate-500">The owner can sign in with either the mobile number or the email. At least one is required.</p>
        @include('admin.shops._field', ['name' => 'password', 'label' => 'Starting password', 'required' => true, 'value' => '12345678'])
        <p class="-mt-2 text-xs text-slate-500">Default is 12345678 — ask the owner to change it under Settings → Account after the first login.</p>
        <div class="border-t border-slate-100 pt-4">
            @include('admin.shops._catalog')
        </div>
        <button class="rounded-lg bg-teal-700 px-5 py-2.5 font-medium text-white hover:bg-teal-800">Create shop &amp; owner login</button>
    </form>
@endsection
