@php
    $money = fn ($value) => '₺' . number_format($value, 0);
    $number = fn ($value) => number_format($value, 0);
    $maxDaily = max(array_map(fn ($d) => $d['sale'] + $d['waste'], $daily)) ?: 1;
    $dayCount = count($daily);
@endphp

<x-app-layout>
    <x-slot name="title">Dashboard</x-slot>
    <x-slot name="header">
        <x-page-header title="Dashboard" :subtitle="'Last 30 days: ' . $start->format('d M Y') . ' – ' . $end->format('d M Y')">
            <a href="{{ route('stock-movements.create') }}" class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 4a1 1 0 0 1 1 1v4h4a1 1 0 1 1 0 2h-4v4a1 1 0 1 1-2 0v-4H5a1 1 0 1 1 0-2h4V5a1 1 0 0 1 1-1Z"/></svg>
                Add stock movement
            </a>
        </x-page-header>
    </x-slot>

    @if ($productCount === 0)
        <div class="card">
            <x-empty-state title="No products yet" text="Add your first product, then record stock movements. The dashboard sums up sales and waste here.">
                <a href="{{ route('products.create') }}" class="btn-primary">Add your first product</a>
            </x-empty-state>
        </div>
    @else
        {{-- Summary numbers: four sections in one box --}}
        <div class="card grid grid-cols-1 divide-y divide-line sm:grid-cols-2 sm:divide-y-0 lg:grid-cols-4 lg:divide-x">
            <div class="p-5 sm:p-6">
                <p class="stat-label flex items-center gap-2"><span class="h-2 w-2 rounded-full bg-leaf-500"></span>Sales</p>
                <p class="stat-value">{{ $number($totals['sale']) }} <span class="text-lg font-medium text-ink-muted">units</span></p>
                <p class="stat-note">Revenue {{ $money($totals['revenue']) }}</p>
            </div>
            <div class="p-5 sm:border-l sm:border-line sm:p-6 lg:border-l-0">
                <p class="stat-label flex items-center gap-2"><span class="h-2 w-2 rounded-full bg-tomato-500"></span>Waste</p>
                <p class="stat-value">{{ $number($totals['waste']) }} <span class="text-lg font-medium text-ink-muted">units</span></p>
                <p class="stat-note">Cost {{ $money($totals['waste_cost']) }}</p>
            </div>
            <div class="p-5 sm:border-t sm:border-line sm:p-6 lg:border-t-0">
                <p class="stat-label">Waste rate</p>
                <p class="stat-value">{{ number_format($totals['waste_rate'], 1) }}%</p>
                <p class="stat-note">Of all units sold or wasted</p>
            </div>
            <div class="p-5 sm:border-l sm:border-t sm:border-line sm:p-6 lg:border-t-0">
                <p class="stat-label">Low-stock products</p>
                <p class="stat-value">{{ $lowStock->count() }} <span class="text-lg font-medium text-ink-muted">/ {{ $productCount }}</span></p>
                <p class="stat-note">Stock running out soon</p>
            </div>
        </div>

        {{-- Daily sales and waste chart --}}
        <div class="card card-body">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="card-title">Daily sales and waste</h2>
                <div class="flex gap-4 text-sm text-ink-soft">
                    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm bg-leaf-500"></span>Sales</span>
                    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm bg-tomato-500"></span>Waste</span>
                </div>
            </div>

            <div class="relative mt-6">
                {{-- Horizontal grid lines --}}
                <div class="pointer-events-none absolute inset-0 flex flex-col justify-between" aria-hidden="true">
                    @foreach ([1, 0.5, 0] as $level)
                        <div class="flex items-center gap-2">
                            <span class="w-10 shrink-0 text-right text-xs tabular-nums text-ink-muted">{{ $number($maxDaily * $level) }}</span>
                            <span class="h-px flex-1 {{ $level === 0 ? 'bg-line' : 'bg-line/60' }}"></span>
                        </div>
                    @endforeach
                </div>

                <div class="relative ml-12 flex items-end gap-[3px]" style="height: 200px">
                    @foreach ($daily as $date => $day)
                        @php($label = \Illuminate\Support\Carbon::parse($date)->format('d M Y'))
                        <div class="group relative flex h-full flex-1 flex-col justify-end"
                             title="{{ $label }}: sales {{ $day['sale'] }}, waste {{ $day['waste'] }}">
                            <div class="rounded-t-[3px] bg-tomato-500" style="height: {{ 100 * $day['waste'] / $maxDaily }}%"></div>
                            <div class="bg-leaf-500 group-hover:bg-leaf-600 {{ $day['waste'] ? '' : 'rounded-t-[3px]' }}" style="height: {{ 100 * $day['sale'] / $maxDaily }}%"></div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="ml-12 mt-2 flex justify-between text-xs text-ink-muted">
                @foreach (array_keys($daily) as $i => $date)
                    @if ($i % 7 === 0 || $i === $dayCount - 1)
                        <span>{{ \Illuminate\Support\Carbon::parse($date)->format('d M') }}</span>
                    @endif
                @endforeach
            </div>
        </div>

        <div class="grid grid-cols-1 gap-6 xl:grid-cols-2">
            {{-- Products with the most waste --}}
            <div class="card">
                <div class="card-body pb-3">
                    <h2 class="card-title">Most wasted products</h2>
                </div>
                @if ($topWaste->isEmpty())
                    <p class="px-6 pb-6 text-sm text-ink-muted">No waste in this period.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="num">Waste</th>
                                    <th class="num">Rate</th>
                                    <th class="num">Cost</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($topWaste as $item)
                                    <tr>
                                        <td>
                                            <a href="{{ route('products.forecast', $item['product']) }}" class="font-medium hover:text-leaf-600 hover:underline">{{ $item['product']->name }}</a>
                                        </td>
                                        <td class="num">{{ $number($item['waste']) }}</td>
                                        <td class="num">
                                            {{ number_format($item['rate'], 1) }}%
                                        </td>
                                        <td class="num font-medium">{{ $money($item['cost']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            {{-- Low-stock products --}}
            <div class="card">
                <div class="card-body pb-3">
                    <h2 class="card-title">Running low</h2>
                </div>
                @if ($lowStock->isEmpty())
                    <p class="px-6 pb-6 text-sm text-ink-muted">No stock is about to run out.</p>
                @else
                    <div class="overflow-x-auto">
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th>Product</th>
                                    <th class="num">Stock</th>
                                    <th>Lasts for</th>
                                    <th class="num"><span class="sr-only">Action</span></th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($lowStock as $item)
                                    <tr>
                                        <td class="font-medium">{{ $item['product']->name }}</td>
                                        <td class="num">{{ $number($item['stock']) }} {{ $item['product']->unit }}</td>
                                        <td>
                                            @if ($item['days_left'] < 1)
                                                <span class="badge-red">Under 1 day</span>
                                            @else
                                                <span class="badge-yellow">{{ number_format($item['days_left'], 1) }} days</span>
                                            @endif
                                        </td>
                                        <td class="num">
                                            <a href="{{ route('products.forecast', $item['product']) }}" class="action-link whitespace-nowrap">Order suggestion</a>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <p class="border-t border-line px-6 py-4 text-sm text-ink-muted">
                        Based on average sales over the last 14 days. Lists perishable products with stock for less than {{ $lowStockDaysPerishable }} day
                        and other products with stock for less than {{ $lowStockDays }} days.
                    </p>
                @endif
            </div>
        </div>
    @endif
</x-app-layout>
