<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title', 'Admin') · ShopKeeper POS</title>
    @vite(['resources/css/app.css'])
</head>
<body class="min-h-screen bg-slate-100 text-slate-800 antialiased">
    @auth('admin')
        <header class="bg-slate-900 text-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3">
                <div class="flex items-center gap-6">
                    <a href="{{ route('admin.dashboard') }}" class="flex items-center gap-2 font-semibold">
                        <img src="/icons/icon-192.png" alt="" class="h-7 w-7 rounded">
                        <span class="hidden sm:inline">ShopKeeper POS</span> <span class="rounded bg-white/15 px-2 py-0.5 text-xs font-normal">Admin</span>
                    </a>
                    <nav class="flex items-center gap-0.5 text-sm sm:gap-1">
                        @php($newLeads = \App\Models\Lead::where('status', 'new')->count())
                        @foreach (['admin.dashboard' => ['Dashboard', 'admin.dashboard'], 'admin.shops.index' => ['Shops', 'admin.shops.*'], 'admin.leads.index' => ['Enquiries', 'admin.leads.*']] as $route => [$label, $pattern])
                            <a href="{{ route($route) }}"
                               class="relative rounded px-3 py-1.5 {{ request()->routeIs($pattern) ? 'bg-white/15 text-white' : 'text-slate-300 hover:bg-white/10 hover:text-white' }}">
                                {{ $label }}
                                @if ($route === 'admin.leads.index' && $newLeads)
                                    <span class="ml-1 rounded-full bg-amber-400 px-1.5 text-xs font-bold text-slate-900">{{ $newLeads }}</span>
                                @endif
                            </a>
                        @endforeach
                    </nav>
                </div>
                <div class="flex items-center gap-4 text-sm">
                    <span class="hidden text-slate-300 sm:inline">{{ auth('admin')->user()->email }}</span>
                    <form method="POST" action="{{ route('admin.logout') }}">
                        @csrf
                        <button class="rounded px-3 py-1.5 hover:bg-white/10">Log out</button>
                    </form>
                </div>
            </div>
        </header>
    @endauth

    <main class="mx-auto max-w-6xl px-4 py-6">
        @if (session('status'))
            <div class="mb-4 rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="mb-4 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">
                <ul class="list-inside list-disc">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @yield('content')
    </main>
</body>
</html>
