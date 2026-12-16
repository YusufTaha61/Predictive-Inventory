<x-app-layout>
    <x-slot name="title">New stock movement</x-slot>
    <x-slot name="header">
        <x-page-header title="New stock movement" subtitle="Record a delivery, a sale or waste. The product's stock updates automatically.">
            <a href="{{ route('stock-movements.index') }}" class="btn-secondary">Back to stock movements</a>
        </x-page-header>
    </x-slot>

    <div class="max-w-2xl">
        <div class="card card-body">
            @if ($products->isEmpty())
                <p class="text-ink-soft">
                    Add a product first.
                    <a href="{{ route('products.create') }}" class="text-link">Add product</a>
                </p>
            @else
                <form method="POST" action="{{ route('stock-movements.store') }}">
                    @csrf

                    <div>
                        <x-input-label for="product_id" value="Product" />
                        <select id="product_id" name="product_id" required class="field-input mt-1.5 block w-full">
                            <option value="">Choose…</option>
                            @foreach ($products as $product)
                                <option value="{{ $product->id }}" @selected(old('product_id') == $product->id)>
                                    {{ $product->name }} ({{ ucfirst($product->unit) }})
                                </option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('product_id')" class="mt-2" />
                    </div>

                    <div class="mt-5">
                        <x-input-label for="type" value="Movement type" />
                        <select id="type" name="type" required class="field-input mt-1.5 block w-full">
                            @foreach (\App\Models\StockMovement::TYPES as $value => $label)
                                <option value="{{ $value }}" @selected(old('type') === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                        <x-input-error :messages="$errors->get('type')" class="mt-2" />
                    </div>

                    <div class="mt-5">
                        <x-input-label for="quantity" value="Quantity" />
                        <x-text-input id="quantity" name="quantity" type="number" step="any" min="0" class="mt-1.5 block w-full"
                                      :value="old('quantity')" required />
                        <p class="field-hint">For units like kg or liter you can enter decimals (e.g. 1.5).</p>
                        <x-input-error :messages="$errors->get('quantity')" class="mt-2" />
                    </div>

                    <div class="mt-5">
                        <x-input-label for="moved_on" value="Date" />
                        <x-text-input id="moved_on" name="moved_on" type="date" class="mt-1.5 block w-full"
                                      :value="old('moved_on', now()->toDateString())" max="{{ now()->toDateString() }}" required />
                        <x-input-error :messages="$errors->get('moved_on')" class="mt-2" />
                    </div>

                    <div class="mt-5">
                        <x-input-label for="note" value="Note (optional)" />
                        <x-text-input id="note" name="note" class="mt-1.5 block w-full" :value="old('note')" />
                        <x-input-error :messages="$errors->get('note')" class="mt-2" />
                    </div>

                    <div class="mt-8 flex items-center gap-3 border-t border-line pt-6">
                        <x-primary-button>Save</x-primary-button>
                        <a href="{{ route('stock-movements.index') }}" class="btn-secondary">Cancel</a>
                    </div>
                </form>
            @endif
        </div>
    </div>
</x-app-layout>
