<label class="block">
    <span class="mb-1 block text-sm font-medium">{{ $label }} @if ($required ?? false)<span class="text-red-600">*</span>@endif</span>
    <input type="{{ $type ?? 'text' }}" name="{{ $name }}" value="{{ old($name, $value ?? '') }}" placeholder="{{ $placeholder ?? '' }}"
           @if ($required ?? false) required @endif
           class="w-full rounded-lg border border-slate-300 px-3 py-2.5 focus:border-teal-600 focus:outline-none focus:ring-2 focus:ring-teal-600/20">
</label>
