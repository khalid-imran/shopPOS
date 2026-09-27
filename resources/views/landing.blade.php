@php
    use App\Support\Money;
    $install = $pricing['install_fee'];
    $monthly = $pricing['monthly_fee'];
    $taka = fn (int $amount) => Money::taka($amount * 100);
    $leadErrors = $errors->getBag('lead');
    $sent = session('lead_sent');
    $wa = $contact['whatsapp'];
@endphp
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>ShopKeeper POS — Point of sale for small shops in Bangladesh</title>
    <meta name="description" content="Sell, track stock and see daily reports from your phone, tablet or laptop. Works offline, prints receipts, Bangla & English. Setup {{ $taka($install) }}, then {{ $taka($monthly) }} a month.">
    <meta name="theme-color" content="#0f766e">
    <meta property="og:title" content="ShopKeeper POS — Point of sale for small shops">
    <meta property="og:description" content="Sales, stock and daily reports in one app. Works offline. Bangla & English.">
    <meta property="og:image" content="{{ url('/icons/icon-512.png') }}">
    <link rel="manifest" href="/manifest.webmanifest">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" href="/icons/apple-touch-icon.png">
    @vite(['resources/css/app.css'])
</head>
<body class="bg-white text-slate-800 antialiased">

{{-- ============ Header ============ --}}
<header class="sticky top-0 z-40 border-b border-slate-200/70 bg-white/90 backdrop-blur">
    <div class="mx-auto flex h-16 max-w-6xl items-center gap-2 px-4 sm:gap-4">
        <a href="/" class="flex min-w-0 shrink-0 items-center gap-2 font-bold whitespace-nowrap text-slate-900">
            <img src="/icons/icon-192.png" alt="" class="h-8 w-8 rounded-lg sm:h-9 sm:w-9">
            ShopKeeper <span class="font-semibold text-teal-700 max-[359px]:hidden">POS</span>
        </a>
        <nav class="ml-6 hidden items-center gap-1 text-sm font-medium text-slate-600 md:flex">
            <a href="#features" class="rounded-lg px-3 py-2 hover:bg-slate-100">Features</a>
            <a href="#pricing" class="rounded-lg px-3 py-2 hover:bg-slate-100">Pricing</a>
            <a href="#demo" class="rounded-lg px-3 py-2 hover:bg-slate-100">Live demo</a>
            <a href="#faq" class="rounded-lg px-3 py-2 hover:bg-slate-100">FAQ</a>
            <a href="#contact" class="rounded-lg px-3 py-2 hover:bg-slate-100">Contact</a>
        </nav>
        <div class="ml-auto flex items-center gap-1 sm:gap-2">
            @if ($signedIn)
                <a href="/shop" class="rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold whitespace-nowrap text-white hover:bg-teal-800 sm:px-4">Open my shop</a>
            @else
                <a href="/shop/login" class="hidden rounded-lg px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-100 sm:inline-flex">Log in</a>
                <a href="#contact" data-lead-type="demo" class="rounded-lg bg-teal-700 px-3 py-2 text-sm font-semibold whitespace-nowrap text-white hover:bg-teal-800 sm:px-4">Book a demo</a>
            @endif
            <button type="button" id="menu-toggle" class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-lg hover:bg-slate-100 md:hidden" aria-label="Menu" aria-expanded="false">
                <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>
    </div>
    <nav id="mobile-menu" class="hidden border-t border-slate-100 px-4 py-2 text-sm font-medium md:hidden">
        @foreach (['features' => 'Features', 'pricing' => 'Pricing', 'demo' => 'Live demo', 'faq' => 'FAQ', 'contact' => 'Contact'] as $id => $label)
            <a href="#{{ $id }}" class="block rounded-lg px-3 py-3 hover:bg-slate-50">{{ $label }}</a>
        @endforeach
        @unless ($signedIn)
            <a href="/shop/login" class="block rounded-lg px-3 py-3 text-teal-700 hover:bg-slate-50">Log in</a>
        @endunless
    </nav>
</header>

<main>
{{-- ============ Hero ============ --}}
<section class="relative overflow-hidden bg-gradient-to-b from-teal-50 via-white to-white">
    <div class="pointer-events-none absolute -top-32 -right-32 h-96 w-96 rounded-full bg-amber-200/40 blur-3xl"></div>
    <div class="pointer-events-none absolute top-40 -left-40 h-96 w-96 rounded-full bg-teal-200/40 blur-3xl"></div>
    <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pt-14 pb-16 lg:grid-cols-2 lg:pt-20 lg:pb-24">
        <div>
            <span class="inline-flex items-center gap-2 rounded-full bg-white px-3 py-1 text-xs font-semibold text-teal-800 shadow-sm ring-1 ring-teal-100">
                <span class="h-2 w-2 rounded-full bg-emerald-500"></span> Made for shops in Bangladesh
            </span>
            <h1 class="mt-5 text-4xl leading-tight font-extrabold tracking-tight text-slate-900 sm:text-5xl">
                Run your whole shop<br class="hidden sm:block"> from <span class="text-teal-700">one app</span>.
            </h1>
            <p class="mt-2 text-lg font-medium text-slate-500" lang="bn">বিক্রি, স্টক আর হিসাব — এক অ্যাপে।</p>
            <p class="mt-5 max-w-xl text-lg leading-relaxed text-slate-600">
                Scan, sell and print a receipt in seconds. Stock updates itself, the dashboard tells you how the day went,
                and it keeps selling even when the internet is down — on the phone, tablet or laptop you already have.
            </p>
            <div class="mt-8 flex flex-wrap gap-3">
                <form method="POST" action="{{ route('demo') }}">
                    @csrf
                    <button class="inline-flex min-h-12 items-center gap-2 rounded-xl bg-teal-700 px-6 font-semibold text-white shadow-lg shadow-teal-700/20 hover:bg-teal-800">
                        Try the live demo
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                    </button>
                </form>
                <button type="button" data-install class="inline-flex min-h-12 items-center gap-2 rounded-xl border border-slate-300 bg-white px-6 font-semibold text-slate-800 hover:bg-slate-50">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11m0 0 4-4m-4 4-4-4M5 20h14"/></svg>
                    Download the app
                </button>
            </div>
            <p class="mt-4 text-sm text-slate-500">No credit card, no sign-up — the demo opens a ready-made shop with 100 products.</p>
        </div>

        {{-- Device mock-up: POS on a tablet + dashboard on a phone --}}
        <div class="relative mx-auto w-full max-w-xl" aria-hidden="true">
            <div class="rounded-[1.75rem] bg-slate-900 p-3 shadow-2xl shadow-slate-900/30">
                <div class="overflow-hidden rounded-2xl bg-slate-100">
                    <div class="flex items-center gap-2 bg-white px-3 py-2">
                        <div class="h-7 flex-1 rounded-md bg-slate-100 px-2 text-[10px] leading-7 text-slate-400">Scan barcode or search…</div>
                        <div class="h-7 w-7 rounded-md bg-teal-700"></div>
                    </div>
                    <div class="grid grid-cols-5">
                        <div class="col-span-3 grid grid-cols-3 gap-1.5 p-2">
                            @foreach ([['Miniket Rice', '78', 'bg-amber-100'], ['Lux Soap', '60', 'bg-sky-100'], ['Teer Oil 1L', '185', 'bg-yellow-100'], ['Tea 400g', '260', 'bg-emerald-100'], ['Mango Juice', '25', 'bg-orange-100'], ['Sunsilk', '261', 'bg-rose-100']] as [$name, $price, $bg])
                                <div class="overflow-hidden rounded-lg bg-white shadow-sm">
                                    <div class="relative h-9 {{ $bg }}">
                                        @if ($name === 'Sunsilk')<span class="absolute top-1 left-1 rounded-full bg-rose-600 px-1 text-[7px] font-bold text-white">-10%</span>@endif
                                    </div>
                                    <div class="p-1"><div class="truncate text-[8px] font-medium text-slate-700">{{ $name }}</div><div class="text-[8px] font-bold text-teal-800">৳{{ $price }}</div></div>
                                </div>
                            @endforeach
                        </div>
                        <div class="col-span-2 flex flex-col border-l border-slate-200 bg-white p-2">
                            <div class="text-[9px] font-semibold text-slate-700">Cart · 3 items</div>
                            @foreach ([['Miniket Rice', '2 kg', '156'], ['Lux Soap', '×3', '180'], ['Teer Oil 1L', '×1', '185']] as [$n, $q, $t])
                                <div class="mt-1.5 flex justify-between border-b border-slate-100 pb-1 text-[8px]"><span class="text-slate-600">{{ $n }} <span class="text-slate-400">{{ $q }}</span></span><span class="font-semibold">৳{{ $t }}</span></div>
                            @endforeach
                            <div class="mt-auto pt-2">
                                <div class="flex justify-between text-[10px] font-bold"><span>Total</span><span>৳521</span></div>
                                <div class="mt-1.5 rounded-md bg-teal-700 py-1.5 text-center text-[9px] font-semibold text-white">Pay · ৳521</div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="absolute -bottom-8 -left-4 w-36 rounded-[1.4rem] bg-slate-900 p-1.5 shadow-2xl sm:-left-10 sm:w-44">
                <div class="overflow-hidden rounded-[1.1rem] bg-slate-50 p-2.5">
                    <div class="text-[8px] font-medium text-slate-500">TODAY'S SALES</div>
                    <div class="text-base font-extrabold text-slate-900">৳ 14,250</div>
                    <div class="text-[8px] font-semibold text-emerald-600">▲ 12% vs yesterday</div>
                    <div class="mt-2 flex h-10 items-end gap-0.5">
                        @foreach ([30, 45, 35, 60, 50, 75, 90] as $h)<div class="flex-1 rounded-sm bg-teal-400" style="height: {{ $h }}%"></div>@endforeach
                    </div>
                    <div class="mt-2 rounded-md bg-amber-50 px-1.5 py-1 text-[8px] text-amber-800">6 products low on stock</div>
                </div>
            </div>
            <div class="absolute -top-5 -right-3 w-28 rotate-3 rounded-md bg-white p-2 font-mono text-[7px] leading-tight text-slate-700 shadow-xl ring-1 ring-slate-200 sm:w-32">
                <div class="text-center font-bold">Rahim General Store</div>
                <div class="my-1 border-t border-dashed border-slate-300"></div>
                <div class="flex justify-between"><span>Total</span><span>৳521</span></div>
                <div class="flex justify-between"><span>Cash</span><span>৳600</span></div>
                <div class="flex justify-between font-bold"><span>Change</span><span>৳79</span></div>
                <div class="mx-auto mt-1 grid h-6 w-6 grid-cols-3 gap-px">@foreach (range(1, 9) as $i)<div class="{{ in_array($i, [1, 3, 5, 7, 8]) ? 'bg-slate-800' : '' }}"></div>@endforeach</div>
            </div>
        </div>
    </div>
</section>

{{-- ============ Trust strip ============ --}}
<section class="border-y border-slate-100 bg-slate-50">
    <div class="mx-auto grid max-w-6xl grid-cols-2 gap-6 px-4 py-6 text-sm sm:grid-cols-4">
        @foreach ([['Works offline', 'Keeps selling when the internet drops'], ['বাংলা & English', '৳ with 1,82,400 style numbers'], ['Any device', 'Phone, tablet or laptop'], ['Receipts in seconds', '58 / 80 mm thermal & A4']] as [$title, $sub])
            <div>
                <div class="font-semibold text-slate-900">{{ $title }}</div>
                <div class="text-slate-500">{{ $sub }}</div>
            </div>
        @endforeach
    </div>
</section>

{{-- ============ Features ============ --}}
<section id="features" class="scroll-mt-20 py-20">
    <div class="mx-auto max-w-6xl px-4">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-sm font-semibold tracking-wide text-teal-700 uppercase">Everything a small shop needs</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">Sell faster. Never run out. Know your numbers.</h2>
        </div>
        <div class="mt-12 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            @php
                $features = [
                    ['M4 8V5a1 1 0 0 1 1-1h3M16 4h3a1 1 0 0 1 1 1v3M20 16v3a1 1 0 0 1-1 1h-3M8 20H5a1 1 0 0 1-1-1v-3M7 12h10', 'Fast POS with barcode', 'USB or Bluetooth scanner, or the phone camera. Scan the same item again to add one more. Weighed items like dal and rice in kg.'],
                    ['M3 3l18 18M8.5 16.5a5 5 0 0 1 7 0M5 12.9a10 10 0 0 1 4-2.3m6.3.3a10 10 0 0 1 3.7 2M12 20h.01', 'Keeps selling offline', 'Internet down? Keep selling. Sales are saved on the device and sync by themselves when the connection is back.'],
                    ['M21 8 12 3 3 8m18 0v8l-9 5m9-13-9 5m0 8-9-5V8m9 13v-8', 'Stock that updates itself', 'Every sale, return and delivery adjusts stock. Low-stock and out-of-stock alerts before a customer asks.'],
                    ['M6 3h12v18l-3-2-3 2-3-2-3 2V3Zm3 5h6M9 12h6M9 16h3', 'Receipts your way', '58 mm or 80 mm thermal printers — even direct over Bluetooth — or A4. Share by WhatsApp or download PDF.'],
                    ['M9 14 4 9l5-5M4 9h10.5a5.5 5.5 0 0 1 0 11H11', 'Returns & exchange', 'Scan the invoice QR, pick the items, refund exactly what was paid. Damaged items don\'t go back into stock.'],
                    ['M4 20V10M10 20V4M16 20v-7M22 20H2', 'Dashboard & profit', 'Today\'s sales, this month, gross profit, top products and payment split — cash, card, bKash, Nagad.'],
                    ['M3 12V4a1 1 0 0 1 1-1h8l9 9-9 9-9-9Zm5-4.5a1 1 0 1 0 0-.01', 'Offers & discounts', 'Set a % or taka discount on any product. The POS applies it automatically and the receipt shows the saving.'],
                    ['M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18ZM3 12h18M12 3a14 14 0 0 1 0 18M12 3a14 14 0 0 0 0 18', 'Bangla & English', 'Switch language any time. Prices in ৳ with Bangladeshi number grouping, Dhaka time.'],
                    ['M6 11V8a6 6 0 0 1 12 0v3M5 11h14v10H5V11Z', 'Safe in the cloud', 'Your data is backed up every day and only your shop can see it. Log in from any device.'],
                ];
            @endphp
            @foreach ($features as [$icon, $title, $body])
                <div class="rounded-2xl border border-slate-200 bg-white p-6 transition hover:-translate-y-0.5 hover:shadow-lg">
                    <div class="flex h-11 w-11 items-center justify-center rounded-xl bg-teal-50 text-teal-700">
                        <svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="{{ $icon }}"/></svg>
                    </div>
                    <h3 class="mt-4 font-semibold text-slate-900">{{ $title }}</h3>
                    <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $body }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ============ How it works ============ --}}
<section class="bg-slate-900 py-20 text-white">
    <div class="mx-auto max-w-6xl px-4">
        <h2 class="text-center text-3xl font-bold tracking-tight sm:text-4xl">Selling on day one</h2>
        <div class="mt-12 grid gap-8 md:grid-cols-3">
            @foreach ([['1', 'We set up your shop', 'We create your account, add your shop name, logo and invoice layout, and show you around.'], ['2', 'Add your products', 'Type them in, scan barcodes, snap photos — or send us your list and we import it.'], ['3', 'Start selling', 'Install the app on your phone or counter tablet, connect a printer, and make your first sale.']] as [$n, $title, $body])
                <div>
                    <div class="flex h-10 w-10 items-center justify-center rounded-full bg-amber-400 font-bold text-slate-900">{{ $n }}</div>
                    <h3 class="mt-4 text-lg font-semibold">{{ $title }}</h3>
                    <p class="mt-1.5 leading-relaxed text-slate-300">{{ $body }}</p>
                </div>
            @endforeach
        </div>
    </div>
</section>

{{-- ============ Pricing ============ --}}
<section id="pricing" class="scroll-mt-20 py-20">
    <div class="mx-auto max-w-6xl px-4">
        <div class="mx-auto max-w-2xl text-center">
            <p class="text-sm font-semibold tracking-wide text-teal-700 uppercase">Pricing</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">One simple plan. Everything included.</h2>
            <p class="mt-3 text-slate-600">No per-invoice fees, no limits on products or sales.</p>
        </div>

        <div class="mx-auto mt-12 max-w-4xl overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-xl shadow-slate-200/60 lg:grid lg:grid-cols-5">
            <div class="p-8 lg:col-span-3">
                <h3 class="text-xl font-bold text-slate-900">ShopKeeper POS</h3>
                <p class="mt-1 text-slate-600">For one shop — all features, every update.</p>
                <ul class="mt-6 grid gap-3 text-sm text-slate-700 sm:grid-cols-2">
                    @foreach (['Unlimited products & invoices', 'Works offline, syncs automatically', 'Barcode scanning & label printing', 'Thermal & Bluetooth receipt printing', 'Returns, exchanges & discounts', 'Dashboard & profit reports', 'Bangla & English', 'Daily cloud backup', 'Phone & WhatsApp support', 'Free updates'] as $item)
                        <li class="flex gap-2">
                            <svg class="mt-0.5 shrink-0 text-teal-600" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 10 17l9-10"/></svg>
                            {{ $item }}
                        </li>
                    @endforeach
                </ul>
            </div>
            <div class="flex flex-col justify-center gap-6 bg-teal-50 p-8 lg:col-span-2">
                <div>
                    <div class="text-sm font-medium text-slate-600">Setup &amp; installation</div>
                    <div class="mt-1 flex items-baseline gap-1.5">
                        <span class="text-4xl font-extrabold tracking-tight text-slate-900">{{ $taka($install) }}</span>
                        <span class="text-sm text-slate-500">one-time</span>
                    </div>
                    <div class="mt-1 text-xs text-slate-500">Account setup, product import and training</div>
                </div>
                <div class="border-t border-teal-100 pt-6">
                    <div class="text-sm font-medium text-slate-600">Monthly subscription</div>
                    <div class="mt-1 flex items-baseline gap-1.5">
                        <span class="text-4xl font-extrabold tracking-tight text-teal-800">{{ $taka($monthly) }}</span>
                        <span class="text-sm text-slate-500">/ month</span>
                    </div>
                    <div class="mt-1 text-xs text-slate-500">First year {{ $taka($install + $monthly * 12) }} in total · cancel any time</div>
                </div>
                <a href="#contact" data-lead-type="enquiry" class="inline-flex min-h-12 items-center justify-center rounded-xl bg-teal-700 px-6 font-semibold text-white hover:bg-teal-800">Get started</a>
            </div>
        </div>
    </div>
</section>

{{-- ============ Live demo ============ --}}
<section id="demo" class="scroll-mt-20 bg-gradient-to-br from-teal-700 to-teal-900 py-16 text-white sm:py-20">
    <div class="mx-auto grid max-w-6xl grid-cols-1 items-center gap-8 px-4 sm:gap-10 lg:grid-cols-2">
        <div class="min-w-0">
            <p class="text-sm font-semibold tracking-wide text-teal-200 uppercase">Live demo</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight sm:text-4xl">Try it yourself — right now.</h2>
            <p class="mt-4 max-w-lg leading-relaxed text-teal-50/90">
                Walk into <strong>Rahim General Store</strong>, a demo grocery with 100 products and a month of sales.
                Make a sale, print a receipt, do a return, check the dashboard. Nothing you do affects anyone — the demo is reset every night.
            </p>
            @if (session('demo_error'))
                <p class="mt-4 rounded-lg bg-white/10 px-4 py-3 text-sm">{{ session('demo_error') }}</p>
            @endif
        </div>
        <div class="min-w-0 rounded-2xl bg-white p-4 text-slate-800 shadow-2xl sm:rounded-3xl sm:p-8">
            <h3 class="font-semibold text-slate-900">Demo shop login</h3>
            <dl class="mt-4 space-y-3 text-sm">
                @foreach (['Mobile or email' => $demo['login'], 'Password' => $demo['password']] as $label => $value)
                    <div class="flex items-center gap-2 rounded-xl bg-slate-50 px-3 py-2.5 ring-1 ring-slate-200 sm:gap-3 sm:px-4 sm:py-3">
                        <div class="min-w-0 flex-1 sm:flex sm:items-center sm:gap-3">
                            <dt class="text-xs text-slate-500 sm:w-32 sm:shrink-0 sm:text-sm">{{ $label }}</dt>
                            <dd class="truncate font-mono font-semibold text-slate-900 sm:min-w-0 sm:flex-1">{{ $value }}</dd>
                        </div>
                        <button type="button" data-copy="{{ $value }}" class="shrink-0 rounded-md px-2.5 py-2 text-xs font-semibold text-teal-700 hover:bg-teal-50">Copy</button>
                    </div>
                @endforeach
            </dl>
            <form method="POST" action="{{ route('demo') }}" class="mt-5 sm:mt-6">
                @csrf
                <button class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-teal-700 px-6 font-semibold text-white hover:bg-teal-800">
                    Open the demo shop
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg>
                </button>
            </form>
            <p class="mt-3 text-center text-xs leading-relaxed text-slate-500">Or log in yourself at <a href="/shop/login" class="font-medium break-all text-teal-700 hover:underline">{{ parse_url(url('/shop/login'), PHP_URL_HOST) }}/shop/login</a> — handy on the installed app. Please don't enter real customer data.</p>
        </div>
    </div>
</section>

{{-- ============ Install ============ --}}
<section id="install" class="scroll-mt-20 py-20">
    <div class="mx-auto max-w-6xl px-4">
        <div class="grid items-center gap-10 lg:grid-cols-2">
            <div>
                <p class="text-sm font-semibold tracking-wide text-teal-700 uppercase">Install the app</p>
                <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">No Play Store needed.</h2>
                <p class="mt-4 max-w-lg leading-relaxed text-slate-600">
                    ShopKeeper installs straight from your browser in a few seconds. It gets its own icon on your home screen,
                    opens full-screen and works without internet — just like any other app, and it always stays up to date.
                </p>
                <button type="button" data-install class="mt-6 inline-flex min-h-12 items-center gap-2 rounded-xl bg-slate-900 px-6 font-semibold text-white hover:bg-slate-800">
                    <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11m0 0 4-4m-4 4-4-4M5 20h14"/></svg>
                    Download the app
                </button>
                <p id="install-status" class="mt-3 text-sm text-slate-500"></p>
            </div>
            <div class="grid gap-4 sm:grid-cols-3 lg:grid-cols-1 xl:grid-cols-3">
                @foreach ([['Android', 'Open this page in Chrome and tap “Download the app”, then “Install”.'], ['iPhone / iPad', 'Open in Safari, tap the Share button, then “Add to Home Screen”.'], ['Computer', 'In Chrome or Edge, click the install icon in the address bar, or “Download the app”.']] as [$os, $how])
                    <div class="rounded-2xl border border-slate-200 p-5">
                        <div class="font-semibold text-slate-900">{{ $os }}</div>
                        <p class="mt-1.5 text-sm leading-relaxed text-slate-600">{{ $how }}</p>
                    </div>
                @endforeach
            </div>
        </div>
    </div>
</section>

{{-- ============ FAQ ============ --}}
<section id="faq" class="scroll-mt-20 bg-slate-50 py-20">
    <div class="mx-auto max-w-3xl px-4">
        <h2 class="text-center text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">Questions shop owners ask</h2>
        <div class="mt-10 space-y-3">
            @foreach ([
                ['Do I need internet all the time?', 'No. You can keep selling and printing receipts offline. Sales are stored on the device and sent to the cloud automatically when you are back online. You need internet to log in the first time and to see live reports.'],
                ['What devices and printers work?', 'Any Android phone or tablet, iPhone, iPad, Windows or Mac computer with a modern browser. USB and Bluetooth barcode scanners work, and receipts print on 58 mm or 80 mm thermal printers (including direct Bluetooth printing) or regular A4 printers.'],
                ['What does the setup fee cover?', 'We create your shop, set up your logo and invoice layout, import your product list and train you (and your staff) on the counter. Most shops are selling the same day.'],
                ['Is my data safe?', 'Your data is stored securely in the cloud, backed up every day, and only your shop can see it. If a phone breaks or is lost, just log in on another device — nothing is lost.'],
                ['Can I use it in Bangla?', 'Yes. The whole app works in Bangla and English, with prices in ৳ and Bangladeshi number formatting.'],
                ['Can I cancel?', 'Yes. The subscription is monthly with no lock-in. We can export your products and sales for you if you leave.'],
            ] as [$q, $a])
                <details class="group rounded-2xl border border-slate-200 bg-white p-5 open:shadow-sm">
                    <summary class="flex cursor-pointer list-none items-center justify-between gap-4 font-semibold text-slate-900">
                        {{ $q }}
                        <svg class="shrink-0 text-slate-400 transition group-open:rotate-180" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 9l6 6 6-6"/></svg>
                    </summary>
                    <p class="mt-3 leading-relaxed text-slate-600">{{ $a }}</p>
                </details>
            @endforeach
        </div>
    </div>
</section>

{{-- ============ Contact / enquiry ============ --}}
<section id="contact" class="scroll-mt-20 py-20">
    <div class="mx-auto grid max-w-6xl gap-12 px-4 lg:grid-cols-5">
        <div class="lg:col-span-2">
            <p class="text-sm font-semibold tracking-wide text-teal-700 uppercase">Talk to us</p>
            <h2 class="mt-2 text-3xl font-bold tracking-tight text-slate-900 sm:text-4xl">Ask a question or book a free demo.</h2>
            <p class="mt-4 leading-relaxed text-slate-600">Leave your number and we'll call you back — usually the same day. We can visit your shop or show you everything on a video call.</p>
            <ul class="mt-8 space-y-4 text-sm">
                <li class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-full bg-teal-50 text-teal-700"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a1 1 0 0 1-1 1A16 16 0 0 1 4 5a1 1 0 0 1 1-1Z"/></svg></span><a href="tel:{{ preg_replace('/[^\d+]/', '', $contact['phone']) }}" class="font-medium text-slate-800 hover:text-teal-700">{{ $contact['phone'] }}</a></li>
                <li class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-full bg-teal-50 text-teal-700"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l1.3-4A8 8 0 1 1 8 18.7L4 20Z"/></svg></span><a href="https://wa.me/{{ $wa }}" target="_blank" rel="noopener" class="font-medium text-slate-800 hover:text-teal-700">WhatsApp us</a></li>
                <li class="flex items-center gap-3"><span class="flex h-10 w-10 items-center justify-center rounded-full bg-teal-50 text-teal-700"><svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 6h16v12H4zM4 7l8 6 8-6"/></svg></span><a href="mailto:{{ $contact['email'] }}" class="font-medium text-slate-800 hover:text-teal-700">{{ $contact['email'] }}</a></li>
            </ul>
        </div>

        <div class="lg:col-span-3">
            @if ($sent)
                <div class="rounded-3xl border border-emerald-200 bg-emerald-50 p-8 text-center">
                    <div class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
                        <svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12.5 10 17l9-10"/></svg>
                    </div>
                    <h3 class="mt-4 text-xl font-semibold text-slate-900">{{ $sent === 'demo' ? 'Demo request received!' : 'Thanks — we got your message!' }}</h3>
                    <p class="mt-2 text-slate-600">We'll call you back shortly. Meanwhile, why not try the live demo?</p>
                    <form method="POST" action="{{ route('demo') }}" class="mt-5">
                        @csrf
                        <button class="rounded-xl bg-teal-700 px-6 py-3 font-semibold text-white hover:bg-teal-800">Open the demo shop</button>
                    </form>
                </div>
            @else
                <form method="POST" action="{{ route('enquiry') }}" class="rounded-3xl border border-slate-200 bg-white p-6 shadow-xl shadow-slate-200/60 sm:p-8" novalidate>
                    @csrf
                    {{-- Honeypot for bots --}}
                    <div class="hidden" aria-hidden="true"><label>Website <input type="text" name="website" tabindex="-1" autocomplete="off"></label></div>

                    <div class="grid grid-cols-2 gap-2 rounded-xl bg-slate-100 p-1" role="radiogroup" aria-label="What do you need?">
                        @foreach (['enquiry' => 'Ask a question', 'demo' => 'Book a free demo'] as $value => $label)
                            <label class="cursor-pointer">
                                <input type="radio" name="type" value="{{ $value }}" class="peer sr-only" @checked(old('type', 'demo') === $value)>
                                <span class="block rounded-lg px-3 py-2.5 text-center text-sm font-semibold text-slate-600 transition peer-checked:bg-white peer-checked:text-teal-800 peer-checked:shadow-sm peer-focus-visible:ring-2 peer-focus-visible:ring-teal-600">{{ $label }}</span>
                            </label>
                        @endforeach
                    </div>

                    <div class="mt-6 grid gap-4 sm:grid-cols-2">
                        @php
                            $field = fn ($name) => 'mt-1 block min-h-11 w-full rounded-lg border px-3 py-2 text-slate-900 focus:outline-none focus:ring-2 '
                                .($leadErrors->has($name) ? 'border-red-400 focus:ring-red-500/20' : 'border-slate-300 focus:border-teal-600 focus:ring-teal-600/20');
                        @endphp
                        <label class="block text-sm font-medium text-slate-700">Your name *
                            <input name="name" value="{{ old('name') }}" required autocomplete="name" class="{{ $field('name') }}">
                            @if ($leadErrors->has('name'))<span class="mt-1 block text-xs text-red-600">{{ $leadErrors->first('name') }}</span>@endif
                        </label>
                        <label class="block text-sm font-medium text-slate-700">Mobile number *
                            <input name="mobile" value="{{ old('mobile') }}" required type="tel" inputmode="tel" autocomplete="tel" placeholder="01XXXXXXXXX" class="{{ $field('mobile') }}">
                            @if ($leadErrors->has('mobile'))<span class="mt-1 block text-xs text-red-600">{{ $leadErrors->first('mobile') }}</span>@endif
                        </label>
                        <label class="block text-sm font-medium text-slate-700">Shop name
                            <input name="shop_name" value="{{ old('shop_name') }}" class="{{ $field('shop_name') }}">
                        </label>
                        <label class="block text-sm font-medium text-slate-700">What do you sell?
                            <select name="business_type" class="{{ $field('business_type') }} bg-white">
                                <option value="">Choose…</option>
                                @foreach ($businessTypes as $value => $label)
                                    <option value="{{ $value }}" @selected(old('business_type') === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </label>
                        <label class="block text-sm font-medium text-slate-700">Email <span class="font-normal text-slate-400">(optional)</span>
                            <input name="email" value="{{ old('email') }}" type="email" autocomplete="email" class="{{ $field('email') }}">
                            @if ($leadErrors->has('email'))<span class="mt-1 block text-xs text-red-600">{{ $leadErrors->first('email') }}</span>@endif
                        </label>
                        <label class="block text-sm font-medium text-slate-700">City / area
                            <input name="city" value="{{ old('city') }}" placeholder="e.g. Jashore" class="{{ $field('city') }}">
                        </label>
                        <label class="block text-sm font-medium text-slate-700 sm:col-span-2">Message <span class="font-normal text-slate-400">(optional)</span>
                            <textarea name="message" rows="3" placeholder="A good time to call, how many counters you have, anything else…" class="{{ $field('message') }}">{{ old('message') }}</textarea>
                        </label>
                    </div>
                    <button class="mt-6 inline-flex min-h-12 w-full items-center justify-center rounded-xl bg-teal-700 px-6 font-semibold text-white hover:bg-teal-800">Send</button>
                    <p class="mt-3 text-center text-xs text-slate-500">We only use your number to contact you about ShopKeeper.</p>
                </form>
            @endif
        </div>
    </div>
</section>
</main>

<footer class="border-t border-slate-200 bg-slate-50">
    <div class="mx-auto flex max-w-6xl flex-col gap-4 px-4 py-8 text-sm text-slate-500 sm:flex-row sm:items-center sm:justify-between">
        <div class="flex items-center gap-2">
            <img src="/icons/icon-192.png" alt="" class="h-7 w-7 rounded-md">
            <span>&copy; {{ date('Y') }} ShopKeeper POS</span>
        </div>
        <div class="flex flex-wrap gap-x-5 gap-y-2">
            <a href="#pricing" class="hover:text-slate-800">Pricing</a>
            <a href="#demo" class="hover:text-slate-800">Live demo</a>
            <a href="/shop/login" class="hover:text-slate-800">Shop login</a>
        </div>
    </div>
</footer>

{{-- Install help (shown when the browser can't install directly) --}}
<dialog id="install-help" class="m-auto w-[min(28rem,calc(100%-2rem))] rounded-2xl p-0 shadow-2xl backdrop:bg-slate-900/50">
    <div class="p-6">
        <h3 class="text-lg font-semibold text-slate-900">Install ShopKeeper POS</h3>
        <p id="install-help-text" class="mt-2 text-sm leading-relaxed text-slate-600"></p>
        <ul class="mt-4 space-y-2 text-sm text-slate-700">
            <li><strong>Android (Chrome):</strong> menu ⋮ → “Install app” or “Add to Home screen”.</li>
            <li><strong>iPhone / iPad (Safari):</strong> Share button → “Add to Home Screen”.</li>
            <li><strong>Computer (Chrome / Edge):</strong> the install icon at the right of the address bar.</li>
        </ul>
        <div class="mt-6 flex justify-end gap-2">
            <a href="/shop" class="rounded-lg px-4 py-2 text-sm font-semibold text-teal-700 hover:bg-teal-50">Open in browser</a>
            <button type="button" data-close-dialog class="rounded-lg bg-slate-900 px-4 py-2 text-sm font-semibold text-white">OK</button>
        </div>
    </div>
</dialog>

<script>
(() => {
    // Mobile menu
    const toggle = document.getElementById('menu-toggle');
    const menu = document.getElementById('mobile-menu');
    toggle?.addEventListener('click', () => {
        const open = menu.classList.toggle('hidden') === false;
        toggle.setAttribute('aria-expanded', String(open));
    });
    menu?.querySelectorAll('a').forEach((a) => a.addEventListener('click', () => menu.classList.add('hidden')));

    // "Book a demo" / "Get started" pre-select the form type
    document.querySelectorAll('[data-lead-type]').forEach((link) => link.addEventListener('click', () => {
        const radio = document.querySelector(`input[name="type"][value="${link.dataset.leadType}"]`);
        if (radio) radio.checked = true;
    }));

    // Copy buttons
    document.querySelectorAll('[data-copy]').forEach((btn) => btn.addEventListener('click', async () => {
        try {
            await navigator.clipboard.writeText(btn.dataset.copy);
            const label = btn.textContent;
            btn.textContent = 'Copied';
            setTimeout(() => (btn.textContent = label), 1500);
        } catch { /* clipboard blocked */ }
    }));

    // PWA install. The service worker also pre-caches the shop portal, so the installed app opens instantly.
    const status = document.getElementById('install-status');
    const dialog = document.getElementById('install-help');
    const helpText = document.getElementById('install-help-text');
    const standalone = matchMedia('(display-mode: standalone)').matches || navigator.standalone === true;
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    let deferred = null;

    if ('serviceWorker' in navigator && window.isSecureContext) {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    }
    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
        if (status) status.textContent = 'Ready to install on this device.';
    });
    window.addEventListener('appinstalled', () => {
        deferred = null;
        if (status) status.textContent = 'Installed! Open ShopKeeper from your home screen or app list.';
    });
    if (standalone && status) status.textContent = 'You are already using the installed app.';

    dialog?.querySelector('[data-close-dialog]').addEventListener('click', () => dialog.close());
    dialog?.addEventListener('click', (e) => { if (e.target === dialog) dialog.close(); });

    document.querySelectorAll('[data-install]').forEach((btn) => btn.addEventListener('click', async () => {
        if (standalone) { location.href = '/shop'; return; }
        if (deferred) {
            deferred.prompt();
            await deferred.userChoice;
            deferred = null;
            return;
        }
        helpText.textContent = !window.isSecureContext
            ? 'Installing needs a secure (https://) address. Open this site over https and try again — or use it right in the browser.'
            : ios
                ? 'On iPhone and iPad, apps are added from Safari’s Share menu:'
                : 'Your browser didn’t offer a one-tap install here. You can still add it from the browser menu:';
        dialog.showModal();
    }));
})();
</script>
</body>
</html>
