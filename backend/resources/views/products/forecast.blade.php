@php
    $methodLabels = [
        'ml' => 'Machine learning model',
        'seasonal_average' => 'Average of the same weekday over the last 4 weeks',
        'history_average' => 'Average of the available sales days',
        'no_data' => 'No data',
    ];
    $riskLabels = [
        'none' => ['None', 'text-leaf-700'],
        'low' => ['Low', 'text-leaf-700'],
        'medium' => ['Medium', 'text-mustard-700'],
        'high' => ['High', 'text-tomato-700'],
    ];
    $dayNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
    $shortDayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];

    // 1.50 → 1.5 ; 2.00 → 2
    $qty = fn ($value) => rtrim(rtrim(number_format($value, 2), '0'), '.');

    $days = $forecast['forecast'] ?? [];
    $maxUnits = collect($days)->max('units') ?: 1;
    $hasPromo = collect($days)->contains('on_promo', true);
@endphp

<x-app-layout>
    <x-slot name="title">Forecast: {{ $product->name }}</x-slot>
    <x-slot name="header">
        <x-page-header :title="$product->name" subtitle="Sales forecast, order suggestion and waste risk.">
            <a href="{{ route('promotions.create', ['product_id' => $product->id]) }}" class="btn-secondary">Add campaign</a>
            <a href="{{ route('products.index') }}" class="btn-secondary">Back to products</a>
        </x-page-header>
    </x-slot>

    @if (isset($forecast['error']))
        <div class="alert-warning" role="alert">
            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M8.3 3.1a2 2 0 0 1 3.4 0l6 10.4A2 2 0 0 1 16 16.5H4a2 2 0 0 1-1.7-3l6-10.4ZM10 7a.9.9 0 0 0-.9.9v3a.9.9 0 1 0 1.8 0v-3A.9.9 0 0 0 10 7Zm0 7.2a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
            <span>{{ $forecast['error'] }}</span>
        </div>
    @else
        @foreach ($forecast['warnings'] ?? [] as $warning)
            <div class="alert-warning" role="status">
                <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path fill-rule="evenodd" d="M10 2a8 8 0 1 0 0 16 8 8 0 0 0 0-16Zm-.9 4.5a.9.9 0 1 1 1.8 0v4a.9.9 0 1 1-1.8 0v-4Zm.9 7.9a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"/></svg>
                <span>{{ ucfirst($warning) }}</span>
            </div>
        @endforeach

        <div class="grid gap-6 lg:grid-cols-3">
            {{-- The main decision: order suggestion --}}
            <div class="card overflow-hidden lg:col-span-1">
                <div class="bg-leaf-500 p-6 text-white">
                    <p class="text-sm text-white/80">Order suggestion</p>
                    @if (isset($order['suggested_order']))
                        <p class="mt-2 font-display text-5xl font-semibold tracking-tight tabular-nums">{{ number_format($order['suggested_order'], 0) }}</p>
                        <p class="mt-1 text-white/85">{{ $product->unit }} to order</p>
                    @else
                        <p class="mt-2 font-display text-2xl font-semibold">Could not calculate</p>
                        <p class="mt-1 text-white/85">{{ $order['error'] ?? 'Not enough data' }}</p>
                    @endif
                </div>
                <dl class="divide-y divide-line text-sm">
                    <div class="flex justify-between px-6 py-3">
                        <dt class="text-ink-muted">Stock on hand</dt>
                        <dd class="font-medium tabular-nums">{{ $qty($stock) }} {{ $product->unit }}</dd>
                    </div>
                    @if (isset($order['cover_days']))
                        <div class="flex justify-between px-6 py-3">
                            <dt class="text-ink-muted">Covers</dt>
                            <dd class="font-medium tabular-nums">{{ $order['cover_days'] }} {{ Str::plural('day', $order['cover_days']) }} <span class="text-ink-muted">(until next delivery)</span></dd>
                        </div>
                        <div class="flex justify-between px-6 py-3">
                            <dt class="text-ink-muted">Expected sales</dt>
                            <dd class="font-medium tabular-nums">{{ $qty($order['expected_sales']) ?: '0' }} {{ $product->unit }}</dd>
                        </div>
                        <div class="flex justify-between px-6 py-3">
                            <dt class="text-ink-muted">Safety stock</dt>
                            <dd class="font-medium tabular-nums">{{ $qty($order['safety_stock']) ?: '0' }} {{ $product->unit }}</dd>
                        </div>
                        @if (isset($order['unit_cost']))
                            <div class="flex justify-between px-6 py-3">
                                <dt class="text-ink-muted">Purchase price</dt>
                                <dd class="font-medium tabular-nums">
                                    ₺{{ number_format($order['unit_cost'], 2) }}
                                    @if ($order['cost_is_estimated'])
                                        <span class="text-ink-muted">(estimated, 60% of sale price)</span>
                                    @endif
                                </dd>
                            </div>
                        @endif
                    @endif
                    <div class="flex justify-between px-6 py-3">
                        <dt class="text-ink-muted">Formula</dt>
                        <dd class="font-medium">Sales + safety − stock</dd>
                    </div>
                </dl>
            </div>

            <div class="card card-body">
                <p class="stat-label">Expected sales, next 7 days</p>
                @if ($forecast['total_next_7_days'] !== null)
                    <p class="stat-value">{{ $qty($forecast['total_next_7_days']) }} <span class="text-lg font-medium text-ink-muted">{{ $product->unit }}</span></p>
                    <p class="stat-note">{{ number_format($forecast['total_next_7_days'] / 7, 1) }} per day on average</p>
                @else
                    <p class="stat-value text-ink-muted">—</p>
                    <p class="stat-note">This product has no sales yet.</p>
                @endif
            </div>

            <div class="card card-body">
                <p class="stat-label">Waste risk (stock on hand)</p>
                @if ($waste === null)
                    <p class="stat-value text-ink-muted">—</p>
                    <p class="stat-note">No shelf life entered, so waste risk cannot be calculated.</p>
                @elseif (isset($waste['risk_level']))
                    @php $risk = $riskLabels[$waste['risk_level']] ?? [$waste['risk_level'], 'text-ink']; @endphp
                    <p class="stat-value {{ $risk[1] }}">{{ $risk[0] }}</p>
                    <p class="stat-note">
                        Expected to expire unsold:
                        <span class="font-medium text-ink">{{ $qty($waste['units_at_risk']) }} {{ $product->unit }}</span>
                    </p>
                @else
                    <p class="stat-value text-ink-muted">—</p>
                    <p class="stat-note">{{ $waste['error'] ?? 'Could not calculate' }}</p>
                @endif
            </div>
        </div>

        {{-- Batches in stock: when does each batch expire? --}}
        @if (! empty($waste['batches']))
            <div class="card overflow-hidden">
                <div class="card-body pb-4">
                    <h2 class="card-title">Batches in stock</h2>
                    <p class="mt-1 text-sm text-ink-muted">
                        Sales come out of the oldest batch first. Whatever cannot be sold before it expires is the waste risk.
                    </p>
                </div>
                <div class="overflow-x-auto">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Arrived</th>
                                <th>Expires</th>
                                <th class="num">Remaining</th>
                                <th class="num">Waste risk</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($waste['batches'] as $batch)
                                @php
                                    $arrived = \Illuminate\Support\Carbon::parse($batch['arrived_on']);
                                    $expires = \Illuminate\Support\Carbon::parse($batch['expires_on']);
                                    $atRisk = $batch['units_at_risk'] > 0;
                                @endphp
                                <tr>
                                    <td class="tabular-nums">{{ $arrived->format('d M Y') }}</td>
                                    <td class="tabular-nums">{{ $expires->format('d M Y') }}</td>
                                    <td class="num">{{ $qty($batch['quantity']) }} {{ $product->unit }}</td>
                                    <td class="num {{ $atRisk ? 'font-semibold text-tomato-700' : 'text-ink-muted' }}">
                                        {{ $atRisk ? $qty($batch['units_at_risk']) . ' ' . $product->unit : '—' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif

        {{-- Daily sales forecast --}}
        <div class="card card-body">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="card-title">Daily sales forecast</h2>
                <div class="flex gap-4 text-sm text-ink-soft">
                    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm bg-leaf-500"></span>Normal day</span>
                    <span class="flex items-center gap-1.5"><span class="h-3 w-3 rounded-sm bg-mustard-500"></span>Campaign day</span>
                </div>
            </div>

            @if (empty($days))
                <x-empty-state title="No forecast" text="The forecast appears here once this product has stock movements." />
            @else
                <div class="mt-6 grid grid-cols-7 gap-2 sm:gap-4">
                    @foreach ($days as $day)
                        @php
                            $date = \Illuminate\Support\Carbon::parse($day['date']);
                            $isPromo = $day['on_promo'] ?? false;
                        @endphp
                        <div class="flex flex-col items-center" title="{{ $dayNames[$date->dayOfWeek] }} {{ $date->format('d M Y') }}: {{ number_format($day['units'], 1) }} {{ $product->unit }}">
                            <span class="text-sm font-medium tabular-nums">{{ number_format($day['units'], 0) }}</span>
                            <div class="mt-1.5 flex h-44 w-full items-end">
                                <div class="w-full rounded-t-md {{ $isPromo ? 'bg-mustard-500' : 'bg-leaf-500' }}"
                                     style="height: {{ max(2, round(100 * $day['units'] / $maxUnits)) }}%"></div>
                            </div>
                            <div class="w-full border-t border-line pt-2 text-center">
                                <p class="text-xs font-medium sm:text-sm">
                                    <span class="sm:hidden">{{ $shortDayNames[$date->dayOfWeek] }}</span>
                                    <span class="hidden sm:inline">{{ $dayNames[$date->dayOfWeek] }}</span>
                                </p>
                                <p class="text-xs tabular-nums text-ink-muted">{{ $date->format('d M') }}</p>
                                @if ($isPromo)
                                    <p class="mt-1 hidden text-xs font-medium text-mustard-700 sm:block">Campaign</p>
                                @endif
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="mt-6 space-y-1 border-t border-line pt-4 text-sm text-ink-muted">
                <p>
                    Method: <span class="font-medium text-ink">{{ $methodLabels[$forecast['method']] ?? $forecast['method'] }}</span>.
                    @if (! empty($days))
                        Uses sales up to {{ \Illuminate\Support\Carbon::parse($days[0]['date'])->subDay()->format('d M Y') }}.
                    @endif
                </p>
                @if ($hasPromo)
                    <p>Yellow days have a campaign; the forecast expects higher sales on those days.</p>
                @endif
                @if ($forecast['method'] !== 'ml' && ! empty($days))
                    <p>
                        The machine learning model could not be used for this product (the product is new or the model has not seen it yet).
                        Retrain the model with the latest data (php artisan ml:train) to include it.
                    </p>
                @endif
            </div>
        </div>
    @endif
</x-app-layout>
