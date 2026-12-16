@php
    // Sample forecast card on the landing page (not real data, for illustration only)
    $sampleDays = [
        ['Mon', 18, false], ['Tue', 16, false], ['Wed', 17, false], ['Thu', 19, false],
        ['Fri', 24, false], ['Sat', 34, true], ['Sun', 27, false],
    ];
    $sampleMax = max(array_column($sampleDays, 1));

    $steps = [
        ['Record stock movements', 'Enter deliveries, sales and waste one by one, or upload many at once as a CSV file from Excel.'],
        ['Let the model learn your sales', 'Each product gets a sales forecast that accounts for weekdays, seasons and campaign days.'],
        ['Act on the suggestions', 'See how much to order and the waste risk for each product on one page.'],
    ];

    $features = [
        ['Dashboard', 'Sales, revenue, waste rate and waste cost for the last 30 days, plus one list of products running low.', 'M3 13h4v7H3zM10 4h4v16h-4zM17 9h4v11h-4z'],
        ['7-day sales forecast', 'Expected daily sales for the coming week, for every product.', 'M3 17l6-6 4 4 8-8M14 7h7v7'],
        ['Order suggestion', 'How many units to order now, based on stock on hand and expected sales.', 'M20 7 12 3 4 7m16 0-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4'],
        ['Waste risk', 'How much of the stock nearing its expiry date is likely to go unsold.', 'M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z'],
        ['Campaign days', 'Enter discount days; the forecast expects higher sales on those days.', 'M7 7h.01M7 3h5c.5 0 1 .2 1.4.6l7 7a2 2 0 0 1 0 2.8l-7 7a2 2 0 0 1-2.8 0l-7-7A2 2 0 0 1 3 12V7a4 4 0 0 1 4-4Z'],
        ['Each company sees only its own data', 'Many businesses can use the same system without their data ever mixing.', 'M12 15v2m-6 4h12a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2H6a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2Zm10-10V7a4 4 0 0 0-8 0v4h8Z'],
    ];
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Predictive Inventory – stock and waste forecasting for small businesses</title>
    <meta name="description" content="Sales forecasts, order suggestions and waste risk for grocery stores, bakeries and delis.">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=bricolage-grotesque:500,600,700|ibm-plex-sans:400,500,600&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        /* The sample forecast bars grow one after another when the page opens (single animation) */
        @keyframes grow { from { transform: scaleY(0); } to { transform: scaleY(1); } }
        .grow-bar { transform-origin: bottom; animation: grow .7s cubic-bezier(.2, .8, .2, 1) both; }
        @media (prefers-reduced-motion: reduce) { .grow-bar { animation: none; } }
    </style>
</head>
<body class="font-sans antialiased">

    {{-- Top menu --}}
    <header class="bg-ink text-white">
        <div class="mx-auto flex h-16 max-w-6xl items-center justify-between px-4 sm:px-6">
            <a href="/" class="flex items-center gap-2.5 font-display text-lg font-semibold">
                <x-application-logo class="h-8 w-8 text-leaf-300" />
                Predictive Inventory
            </a>
            @if (Route::has('login'))
                <nav class="flex items-center gap-2">
                    @auth
                        <a href="{{ route('dashboard') }}" class="btn bg-leaf-300 text-ink hover:bg-leaf-200">Go to dashboard</a>
                    @else
                        <a href="{{ route('login') }}" class="btn text-white/85 hover:bg-white/10 hover:text-white">Log in</a>
                        @if (Route::has('register'))
                            <a href="{{ route('register') }}" class="btn hidden bg-leaf-300 text-ink hover:bg-leaf-200 sm:inline-flex">Create account</a>
                        @endif
                    @endauth
                </nav>
            @endif
        </div>
    </header>

    <main>
        {{-- Hero section --}}
        <section class="relative overflow-hidden bg-ink text-white">
            {{-- Shelf lines in the background --}}
            <div class="pointer-events-none absolute inset-0 opacity-[0.07]"
                 style="background-image: repeating-linear-gradient(to bottom, transparent 0 95px, #fff 95px 97px);"></div>

            <div class="relative mx-auto grid max-w-6xl items-center gap-12 px-4 pb-20 pt-12 sm:px-6 lg:grid-cols-[1.1fr_1fr] lg:pb-28 lg:pt-20">
                <div>
                    <h1 class="font-display text-4xl font-bold leading-[1.05] tracking-tight sm:text-5xl lg:text-[3.6rem]">
                        Know how much to order, and throw less away.
                    </h1>
                    <p class="mt-6 max-w-xl text-lg leading-relaxed text-white/75">
                        Predictive Inventory learns from your grocery store's, bakery's or deli's sales.
                        For every product it shows the next 7 days of sales, how much to order now,
                        and the stock that will not sell before it expires.
                    </p>

                    <div class="mt-8 flex flex-wrap items-center gap-3">
                        @auth
                            <a href="{{ route('dashboard') }}" class="btn bg-leaf-300 px-5 py-3 text-base text-ink hover:bg-leaf-200">Go to dashboard</a>
                        @else
                            <a href="{{ route('login') }}" class="btn bg-leaf-300 px-5 py-3 text-base text-ink hover:bg-leaf-200">Log in</a>
                            @if (Route::has('register'))
                                <a href="{{ route('register') }}" class="btn border border-white/25 px-5 py-3 text-base text-white hover:bg-white/10">Create account</a>
                            @endif
                        @endauth
                    </div>

                    {{-- Demo account details are only shown on a local machine (APP_ENV=local) --}}
                    @env('local')
                        @guest
                            <p class="mt-5 text-sm text-white/55">
                                Try the demo account: <span class="text-white/85">{{ config('demo.email') }}</span>, password <span class="text-white/85">{{ config('demo.password') }}</span>
                            </p>
                        @endguest
                    @endenv
                </div>

                {{-- Sample forecast card --}}
                <div class="relative">
                    <div class="rounded-2xl bg-white p-5 text-ink shadow-lift sm:p-6">
                        <div class="flex items-start justify-between gap-4">
                            <div>
                                <p class="text-sm text-ink-muted">Sales forecast</p>
                                <p class="font-display text-xl font-semibold">Milk 1 L</p>
                            </div>
                            <span class="badge-gray">Next 7 days</span>
                        </div>

                        <div class="mt-6 flex h-40 items-end gap-2 sm:gap-3" aria-hidden="true">
                            @foreach ($sampleDays as $i => [$day, $units, $promo])
                                <div class="flex h-full flex-1 flex-col items-center justify-end gap-1.5">
                                    <span class="text-xs tabular-nums text-ink-muted">{{ $units }}</span>
                                    <div class="grow-bar w-full rounded-t-md {{ $promo ? 'bg-mustard-500' : 'bg-leaf-500' }}"
                                         style="height: {{ round(100 * $units / $sampleMax) }}%; animation-delay: {{ 150 + $i * 70 }}ms"></div>
                                </div>
                            @endforeach
                        </div>
                        <div class="mt-2 flex gap-2 border-t border-line pt-2 sm:gap-3" aria-hidden="true">
                            @foreach ($sampleDays as [$day])
                                <span class="flex-1 text-center text-xs text-ink-muted">{{ $day }}</span>
                            @endforeach
                        </div>
                        <p class="mt-3 flex items-center gap-2 text-xs text-ink-muted">
                            <span class="inline-block h-2.5 w-2.5 rounded-sm bg-mustard-500"></span>
                            Campaign on Saturday, sales go up
                        </p>

                        <div class="mt-5 grid grid-cols-2 gap-3">
                            <div class="rounded-xl bg-leaf-50 p-4">
                                <p class="text-sm text-leaf-800">Order</p>
                                <p class="mt-1 font-display text-2xl font-semibold text-leaf-800">96 pcs</p>
                            </div>
                            <div class="rounded-xl bg-tomato-50 p-4">
                                <p class="text-sm text-tomato-700">Waste risk</p>
                                <p class="mt-1 font-display text-2xl font-semibold text-tomato-700">4 pcs</p>
                            </div>
                        </div>
                    </div>
                    <p class="mt-3 text-center text-xs text-white/45">Sample view</p>
                </div>
            </div>
        </section>

        {{-- How it works: steps in order --}}
        <section class="mx-auto max-w-6xl px-4 py-20 sm:px-6">
            <h2 class="font-display text-3xl font-semibold tracking-tight">How does it work?</h2>
            <ol class="mt-10 grid gap-10 md:grid-cols-3 md:gap-8">
                @foreach ($steps as $i => [$title, $text])
                    <li class="relative">
                        <span class="font-display text-5xl font-bold text-leaf-200">{{ $i + 1 }}</span>
                        <h3 class="mt-2 text-lg font-semibold">{{ $title }}</h3>
                        <p class="mt-2 leading-relaxed text-ink-soft">{{ $text }}</p>
                    </li>
                @endforeach
            </ol>
        </section>

        {{-- Features --}}
        <section class="border-y border-line bg-white">
            <div class="mx-auto max-w-6xl px-4 py-20 sm:px-6">
                <div class="max-w-2xl">
                    <h2 class="font-display text-3xl font-semibold tracking-tight">Built for small businesses</h2>
                    <p class="mt-3 text-lg text-ink-soft">
                        Grocery stores, bakeries and delis often order out of habit.
                        With perishable products that leads either to waste or to empty shelves.
                    </p>
                </div>

                <dl class="mt-12 grid gap-x-12 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($features as [$title, $text, $icon])
                        <div class="flex gap-4 border-t border-line py-6">
                            <svg class="mt-0.5 h-6 w-6 shrink-0 text-leaf-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="{{ $icon }}"/>
                            </svg>
                            <div>
                                <dt class="font-semibold">{{ $title }}</dt>
                                <dd class="mt-1 text-sm leading-relaxed text-ink-soft">{{ $text }}</dd>
                            </div>
                        </div>
                    @endforeach
                </dl>
            </div>
        </section>

        {{-- Final call to action --}}
        <section class="mx-auto max-w-6xl px-4 py-20 text-center sm:px-6">
            <h2 class="mx-auto max-w-2xl font-display text-3xl font-semibold tracking-tight">
                Enter your sales data and see your first forecast in minutes.
            </h2>
            <div class="mt-8 flex flex-wrap justify-center gap-3">
                @auth
                    <a href="{{ route('dashboard') }}" class="btn-primary px-5 py-3 text-base">Go to dashboard</a>
                @else
                    @if (Route::has('register'))
                        <a href="{{ route('register') }}" class="btn-primary px-5 py-3 text-base">Create account</a>
                    @endif
                    <a href="{{ route('login') }}" class="btn-secondary px-5 py-3 text-base">Log in</a>
                @endauth
            </div>
        </section>
    </main>

    <footer class="border-t border-line">
        <div class="mx-auto flex max-w-6xl flex-col gap-2 px-4 py-8 text-sm text-ink-muted sm:flex-row sm:items-center sm:justify-between sm:px-6">
            <span class="flex items-center gap-2">
                <x-application-logo class="h-5 w-5 text-leaf-500" />
                Predictive Inventory
            </span>
            <span>Stock and waste forecasting for small businesses. Graduation project, {{ date('Y') }}.</span>
        </div>
    </footer>
</body>
</html>
