@php
    $statusLabels = [
        'active' => ['Running', 'badge-green'],
        'upcoming' => ['Upcoming', 'badge-yellow'],
        'past' => ['Ended', 'badge-gray'],
    ];
@endphp

<x-app-layout>
    <x-slot name="title">Campaigns</x-slot>
    <x-slot name="header">
        <x-page-header title="Campaigns"
                       subtitle="Enter campaign and discount days. The forecast expects higher sales on those days; entering past campaigns too helps the model learn their effect.">
            <a href="{{ route('promotions.create') }}" class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 4a1 1 0 0 1 1 1v4h4a1 1 0 1 1 0 2h-4v4a1 1 0 1 1-2 0v-4H5a1 1 0 1 1 0-2h4V5a1 1 0 0 1 1-1Z"/></svg>
                New campaign
            </a>
        </x-page-header>
    </x-slot>

    <div class="card">
        @if ($promotions->isEmpty())
            <x-empty-state title="No campaigns yet" text="Enter your discount days and the sales forecast will take them into account.">
                <a href="{{ route('promotions.create') }}" class="btn-primary">Add your first campaign</a>
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Campaign</th>
                            <th>Dates</th>
                            <th>Discount</th>
                            <th>Status</th>
                            <th class="num"><span class="sr-only">Action</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($promotions as $promotion)
                            @php($status = $statusLabels[$promotion->status()])
                            <tr>
                                <td class="font-medium">{{ $promotion->product->name }}</td>
                                <td>{{ $promotion->name }}</td>
                                <td class="whitespace-nowrap">
                                    <span class="tabular-nums">{{ $promotion->starts_on->format('d M Y') }} – {{ $promotion->ends_on->format('d M Y') }}</span>
                                    <span class="block text-xs text-ink-muted">{{ $promotion->days() }} {{ Str::plural('day', $promotion->days()) }}</span>
                                </td>
                                <td class="whitespace-nowrap">
                                    @if ($promotion->discount_percent)
                                        <span class="font-medium">{{ rtrim(rtrim(number_format($promotion->discount_percent, 2), '0'), '.') }}% off</span>
                                        <span class="block text-xs text-ink-muted">₺{{ number_format($promotion->priceFor($promotion->product), 2) }}</span>
                                    @else
                                        <span class="text-ink-muted">Same price</span>
                                    @endif
                                </td>
                                <td><span class="{{ $status[1] }}">{{ $status[0] }}</span></td>
                                <td class="num">
                                    <form action="{{ route('promotions.destroy', $promotion) }}" method="POST"
                                          onsubmit="return confirm('Are you sure you want to delete this campaign?')">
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

            @if ($promotions->hasPages())
                <div class="border-t border-line px-4 py-3">{{ $promotions->links() }}</div>
            @endif
        @endif
    </div>
</x-app-layout>
