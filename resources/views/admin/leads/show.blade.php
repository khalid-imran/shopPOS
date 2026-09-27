@extends('admin.layout')

@section('title', $lead->name)

@php
    use App\Models\Lead;
    $statusStyle = ['new' => 'bg-amber-100 text-amber-800', 'contacted' => 'bg-sky-100 text-sky-800', 'converted' => 'bg-emerald-100 text-emerald-800', 'closed' => 'bg-slate-200 text-slate-600'];
    $wa = preg_replace('/\D/', '', $lead->mobile);
    $wa = str_starts_with($wa, '880') ? $wa : '88'.$wa;
@endphp

@section('content')
    <a href="{{ route('admin.leads.index') }}" class="text-sm text-teal-700 hover:underline">&larr; All enquiries</a>
    <div class="mt-2 mb-5 flex flex-wrap items-center gap-3">
        <h1 class="text-2xl font-semibold">{{ $lead->name }}</h1>
        <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $lead->type === 'demo' ? 'bg-violet-100 text-violet-800' : 'bg-slate-100 text-slate-700' }}">{{ Lead::TYPES[$lead->type] }}</span>
        <span class="rounded-full px-2.5 py-1 text-xs font-medium {{ $statusStyle[$lead->status] }}">{{ Lead::STATUSES[$lead->status] }}</span>
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <div class="rounded-xl bg-white p-6 shadow-sm">
                <dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-xs text-slate-500">Shop</dt><dd class="font-medium">{{ $lead->shop_name ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Business</dt><dd>{{ Lead::BUSINESS_TYPES[$lead->business_type] ?? '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Mobile</dt><dd><a href="tel:{{ $lead->mobile }}" class="font-medium text-teal-800 hover:underline">{{ $lead->mobile }}</a></dd></div>
                    <div><dt class="text-xs text-slate-500">Email</dt><dd>@if ($lead->email)<a href="mailto:{{ $lead->email }}" class="text-teal-800 hover:underline">{{ $lead->email }}</a>@else — @endif</dd></div>
                    <div><dt class="text-xs text-slate-500">City / area</dt><dd>{{ $lead->city ?: '—' }}</dd></div>
                    <div><dt class="text-xs text-slate-500">Received</dt><dd>{{ $lead->created_at->timezone('Asia/Dhaka')->format('d M Y, h:i a') }} <span class="text-slate-400">({{ $lead->created_at->diffForHumans() }})</span></dd></div>
                </dl>
                @if ($lead->message)
                    <div class="mt-5 border-t border-slate-100 pt-4">
                        <div class="mb-1 text-xs text-slate-500">Message</div>
                        <p class="text-sm whitespace-pre-line text-slate-800">{{ $lead->message }}</p>
                    </div>
                @endif
                <div class="mt-5 flex flex-wrap gap-2 border-t border-slate-100 pt-4">
                    <a href="tel:{{ $lead->mobile }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Call</a>
                    <a href="https://wa.me/{{ $wa }}?text={{ rawurlencode('Hello '.$lead->name.', thanks for your interest in ShopKeeper POS!') }}" target="_blank" rel="noopener" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">WhatsApp</a>
                    @if ($lead->email)
                        <a href="mailto:{{ $lead->email }}?subject={{ rawurlencode('ShopKeeper POS') }}" class="rounded-lg border border-slate-300 px-4 py-2 text-sm hover:bg-slate-50">Email</a>
                    @endif
                </div>
            </div>

            <form method="POST" action="{{ route('admin.leads.update', $lead) }}" class="space-y-4 rounded-xl bg-white p-6 shadow-sm">
                @csrf @method('PUT')
                <h2 class="font-semibold">Follow-up</h2>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">Status</span>
                    <select name="status" class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 sm:w-60">
                        @foreach (Lead::STATUSES as $key => $label)
                            <option value="{{ $key }}" @selected($lead->status === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">
                    <span class="mb-1 block text-sm font-medium">Notes</span>
                    <textarea name="admin_note" rows="4" class="w-full rounded-lg border border-slate-300 px-3 py-2.5" placeholder="Called on …, wants a demo on Saturday …">{{ old('admin_note', $lead->admin_note) }}</textarea>
                </label>
                <button class="rounded-lg bg-slate-800 px-5 py-2.5 font-medium text-white hover:bg-slate-900">Save</button>
            </form>
        </div>

        <div class="space-y-6">
            <div class="rounded-xl bg-white p-6 shadow-sm">
                @if ($lead->shop)
                    <h2 class="mb-2 font-semibold">Customer</h2>
                    <p class="text-sm text-slate-600">Converted {{ $lead->converted_at?->diffForHumans() }} to</p>
                    <a href="{{ route('admin.shops.show', $lead->shop) }}" class="mt-1 block font-medium text-teal-800 hover:underline">{{ $lead->shop->name }} &rarr;</a>
                @else
                    <h2 class="mb-2 font-semibold">Convert to customer</h2>
                    <p class="mb-4 text-sm text-slate-500">Creates their shop and owner login from this enquiry. They can sign in to the portal straight away.</p>
                    <form method="POST" action="{{ route('admin.leads.convert', $lead) }}">
                        @csrf
                        <button class="w-full rounded-lg bg-teal-700 px-5 py-2.5 font-medium text-white hover:bg-teal-800">Convert to customer</button>
                    </form>
                @endif
            </div>
            <div class="rounded-xl bg-white p-6 text-sm shadow-sm">
                <h2 class="mb-3 font-semibold">Timeline</h2>
                <ul class="space-y-2 text-slate-600">
                    <li>Received · {{ $lead->created_at->timezone('Asia/Dhaka')->format('d M, h:i a') }}</li>
                    @if ($lead->contacted_at)<li>Contacted · {{ $lead->contacted_at->timezone('Asia/Dhaka')->format('d M, h:i a') }}</li>@endif
                    @if ($lead->converted_at)<li class="text-emerald-700">Converted · {{ $lead->converted_at->timezone('Asia/Dhaka')->format('d M, h:i a') }}</li>@endif
                </ul>
            </div>
        </div>
    </div>
@endsection
