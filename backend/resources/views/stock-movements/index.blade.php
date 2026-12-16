@php
    $typeBadges = ['in' => 'badge-ink', 'sale' => 'badge-green', 'waste' => 'badge-red'];
@endphp

<x-app-layout>
    <x-slot name="title">Stock movements</x-slot>
    <x-slot name="header">
        <x-page-header title="Stock movements" subtitle="Deliveries, sales and waste. Product stock is calculated from these records.">
            <a href="{{ route('stock-movements.import') }}" class="btn-secondary">
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2M12 4v12m0-12-4 4m4-4 4 4"/></svg>
                Upload file
            </a>
            <a href="{{ route('stock-movements.create') }}" class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 4a1 1 0 0 1 1 1v4h4a1 1 0 1 1 0 2h-4v4a1 1 0 1 1-2 0v-4H5a1 1 0 1 1 0-2h4V5a1 1 0 0 1 1-1Z"/></svg>
                New movement
            </a>
        </x-page-header>
    </x-slot>

    <div class="card">
        @if ($movements->isEmpty())
            <x-empty-state title="No stock movements yet" text="Enter deliveries, sales and waste one by one, or upload many at once as a CSV file from Excel.">
                <a href="{{ route('stock-movements.create') }}" class="btn-primary">New movement</a>
                <a href="{{ route('stock-movements.import') }}" class="btn-secondary">Upload file</a>
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>Product</th>
                            <th>Type</th>
                            <th class="num">Stock change</th>
                            <th>Note</th>
                            <th class="num"><span class="sr-only">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($movements as $movement)
                            @php
                                // Stock in raises stock, sales and waste lower it
                                $effect = $movement->type === \App\Models\StockMovement::TYPE_IN ? $movement->quantity : -$movement->quantity;
                            @endphp
                            <tr>
                                <td class="whitespace-nowrap tabular-nums text-ink-soft">{{ $movement->moved_on->format('d M Y') }}</td>
                                <td class="font-medium">{{ $movement->product->name }}</td>
                                <td><span class="{{ $typeBadges[$movement->type] ?? 'badge-gray' }}">{{ $movement->typeLabel() }}</span></td>
                                <td class="num font-medium {{ $effect > 0 ? 'text-leaf-600' : 'text-ink' }}">{{ $effect > 0 ? '+' : '' }}{{ rtrim(rtrim(number_format($effect, 2), '0'), '.') }} {{ $movement->product->unit }}</td>
                                <td class="max-w-xs truncate text-ink-muted">{{ $movement->note ?? '' }}</td>
                                <td class="num">
                                    <form action="{{ route('stock-movements.destroy', $movement) }}" method="POST"
                                          onsubmit="return confirm('Are you sure you want to delete this movement?')">
                                        @csrf
                                        @method('DELETE')
                                        <button class="action-link-danger">Delete</button>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($movements->hasPages())
                <div class="border-t border-line px-4 py-3">{{ $movements->links() }}</div>
            @endif
        @endif
    </div>
</x-app-layout>
