<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    /**
     * Lists the products of the logged-in user's company.
     */
    public function index(Request $request): View
    {
        $products = $request->user()->company->products()
            // Gets stock in and stock out (sales + waste) totals for every product in one query.
            ->withSum(['stockMovements as stock_in' => fn ($q) => $q->where('type', StockMovement::TYPE_IN)], 'quantity')
            ->withSum(['stockMovements as stock_out' => fn ($q) => $q->whereIn('type', [StockMovement::TYPE_SALE, StockMovement::TYPE_WASTE])], 'quantity')
            ->orderBy('name')
            ->paginate(15);

        return view('products.index', compact('products'));
    }

    public function create(): View
    {
        return view('products.create');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateProduct($request);

        // Creating through products() fills in company_id automatically.
        $request->user()->company->products()->create($data);

        return redirect()->route('products.index')->with('status', 'Product added.');
    }

    public function edit(Request $request, Product $product): View
    {
        $this->ensureOwnProduct($request, $product);

        return view('products.edit', compact('product'));
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $this->ensureOwnProduct($request, $product);

        $product->update($this->validateProduct($request, $product));

        return redirect()->route('products.index')->with('status', 'Product updated.');
    }

    public function destroy(Request $request, Product $product): RedirectResponse
    {
        $this->ensureOwnProduct($request, $product);

        $product->delete();

        return redirect()->route('products.index')->with('status', 'Product deleted.');
    }

    /**
     * Trying to reach another company's product returns 404.
     */
    private function ensureOwnProduct(Request $request, Product $product): void
    {
        abort_unless($product->company_id === $request->user()->company_id, 404);
    }

    private function validateProduct(Request $request, ?Product $product = null): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'sku' => [
                'nullable', 'string', 'max:100',
                Rule::unique('products')
                    ->where('company_id', $request->user()->company_id)
                    ->ignore($product),
            ],
            'unit' => ['required', Rule::in(Product::UNITS)],
            'price' => ['required', 'numeric', 'min:0'],
            'purchase_price' => ['nullable', 'numeric', 'min:0'],
            'shelf_life_days' => ['nullable', 'integer', 'min:1'],
        ]);
    }
}
