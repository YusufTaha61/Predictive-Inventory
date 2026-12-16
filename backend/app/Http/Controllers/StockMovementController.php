<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\StockMovement;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class StockMovementController extends Controller
{
    /**
     * Lists the company's stock movements, newest first.
     */
    public function index(Request $request): View
    {
        $movements = $request->user()->company->stockMovements()
            ->with('product')
            ->latest('moved_on')
            ->latest('id')
            ->paginate(20);

        return view('stock-movements.index', compact('movements'));
    }

    /**
     * New movement form. The product list only has this company's products.
     */
    public function create(Request $request): View
    {
        $products = $request->user()->company->products()->orderBy('name')->get();

        return view('stock-movements.create', compact('products'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => [
                'required',
                // The product must belong to the user's own company.
                Rule::exists('products', 'id')->where('company_id', $request->user()->company_id),
            ],
            'type' => ['required', Rule::in(array_keys(StockMovement::TYPES))],
            'quantity' => ['required', 'numeric', 'gt:0'],
            'moved_on' => ['required', 'date', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        // A sale or waste cannot be more than the stock on hand.
        if ($data['type'] !== StockMovement::TYPE_IN) {
            $product = Product::find($data['product_id']);
            $stock = $product->currentStock();

            if ($data['quantity'] > $stock) {
                $stockText = rtrim(rtrim(number_format($stock, 2), '0'), '.');

                throw ValidationException::withMessages([
                    'quantity' => "Not enough stock. Current stock: {$stockText} ".$product->unit,
                ]);
            }
        }

        // Creating through stockMovements() fills in company_id automatically.
        $request->user()->company->stockMovements()->create($data);

        return redirect()->route('stock-movements.index')->with('status', 'Movement saved.');
    }

    public function destroy(Request $request, StockMovement $stockMovement): RedirectResponse
    {
        // Trying to reach another company's record returns 404.
        abort_unless($stockMovement->company_id === $request->user()->company_id, 404);

        $stockMovement->delete();

        return redirect()->route('stock-movements.index')->with('status', 'Movement deleted.');
    }
}
