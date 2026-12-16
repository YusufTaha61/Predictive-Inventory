<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\ForecastService;
use Illuminate\Http\Request;

class ProductForecastController extends Controller
{
    public function __invoke(Request $request, Product $product, ForecastService $service)
    {
        // Another company's product cannot be viewed
        abort_unless((int) $product->company_id === (int) $request->user()->company_id, 404);

        // Treat negative stock as 0 (the Python service does not accept negative stock)
        $stock = max(0, $product->currentStock());

        $forecast = $service->forecast($product->id);
        $order = $service->orderSuggestion($product->id, $stock);

        // Without a shelf life the waste risk cannot be calculated
        $waste = $product->shelf_life_days
            ? $service->wasteRisk($product->id, $stock, $product->shelf_life_days)
            : null;

        return view('products.forecast', compact('product', 'stock', 'forecast', 'order', 'waste'));
    }
}
