@php($catalogs = \App\Services\DemoCatalog::TYPES)
<div class="space-y-3">
    <label class="block">
        <span class="mb-1 block text-sm font-medium">Demo products @if (! ($required ?? false))<span class="font-normal text-slate-500">(optional)</span>@endif</span>
        <select name="catalog" @if ($required ?? false) required @endif
                class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2.5 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20">
            @unless ($required ?? false)
                <option value="">None — the owner adds their own products</option>
            @endunless
            @foreach ($catalogs as $key => $label)
                <option value="{{ $key }}" @selected(old('catalog', $selected ?? null) === $key)>{{ $label }}</option>
            @endforeach
            <option value="all" @selected(old('catalog') === 'all')>All three catalogues (300 products)</option>
        </select>
    </label>
    <label class="flex items-start gap-2 text-sm">
        <input type="checkbox" name="sample_sales" value="1" class="mt-0.5 rounded border-slate-300" @checked(old('sample_sales', $sampleDefault ?? false))>
        <span>Also generate 30 days of sample sales, so the dashboard has figures to show
            <span class="block text-xs text-slate-500">Takes about 15 seconds per catalogue. Leave unticked for a real customer.</span>
        </span>
    </label>
</div>
