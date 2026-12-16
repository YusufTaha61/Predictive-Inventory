@php
    // 1.50 → 1.5 ; 2.00 → 2
    $qty = fn ($value) => rtrim(rtrim(number_format($value, 2), '0'), '.');
@endphp

<x-app-layout>
    <x-slot name="title">Products</x-slot>
    <x-slot name="header">
        <x-page-header title="Products" subtitle="Add and edit your products, and see the sales forecast for each one.">
            <a href="{{ route('products.create') }}" class="btn-primary">
                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true"><path d="M10 4a1 1 0 0 1 1 1v4h4a1 1 0 1 1 0 2h-4v4a1 1 0 1 1-2 0v-4H5a1 1 0 1 1 0-2h4V5a1 1 0 0 1 1-1Z"/></svg>
                New product
            </a>
        </x-page-header>
    </x-slot>

    <div class="card">
        @if ($products->isEmpty())
            <x-empty-state title="No products yet" text="Once you add a product you can record stock movements and get a sales forecast.">
                <a href="{{ route('products.create') }}" class="btn-primary">Add your first product</a>
            </x-empty-state>
        @else
            <div class="overflow-x-auto">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Product</th>
                            <th>Unit</th>
                            <th class="num">Shelf life</th>
                            <th class="num">Price</th>
                            <th class="num">Stock</th>
                            <th class="num"><span class="sr-only">Actions</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($products as $product)
                            @php
                                // Current stock = stock in - (sales + waste)
                                $stock = (float) $product->stock_in - (float) $product->stock_out;
                            @endphp
                            <tr>
                                <td>
                                    <p class="font-medium">{{ $product->name }}</p>
                                    <p class="text-xs text-ink-muted">{{ $product->sku ?? 'No SKU' }}</p>
                                </td>
                                <td><span class="badge-gray">{{ ucfirst($product->unit) }}</span></td>
                                <td class="num text-ink-soft">{{ $product->shelf_life_days ? $product->shelf_life_days.' '.Str::plural('day', $product->shelf_life_days) : '—' }}</td>
                                <td class="num">₺{{ number_format($product->price, 2) }}</td>
                                <td class="num font-medium {{ $stock <= 0 ? 'text-tomato-600' : '' }}">{{ $qty($stock) }}</td>
                                <td class="num">
                                    <div class="flex items-center justify-end gap-4 whitespace-nowrap">
                                        <a href="{{ route('products.forecast', $product) }}" class="btn-secondary px-3 py-1.5 text-xs">Forecast</a>
                                        <a href="{{ route('products.edit', $product) }}" class="action-link">Edit</a>
                                        <form action="{{ route('products.destroy', $product) }}" method="POST"
                                              onsubmit="return confirm('Are you sure you want to delete this product?')">
                                            @csrf
                                            @method('DELETE')
                                            <button class="action-link-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($products->hasPages())
                <div class="border-t border-line px-4 py-3">{{ $products->links() }}</div>
            @endif
        @endif
    </div>
</x-app-layout>
