<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Models\Promotion;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PromotionController extends Controller
{
    /** A campaign can last at most this many days */
    private const MAX_DAYS = 60;

    /**
     * Running and upcoming campaigns first, then the ones that ended.
     */
    public function index(Request $request): View
    {
        $promotions = $request->user()->company->promotions()
            ->with('product')
            ->orderByRaw('CASE WHEN ends_on >= ? THEN 0 ELSE 1 END', [now()->toDateString()])
            ->orderBy('starts_on')
            ->paginate(15);

        return view('promotions.index', compact('promotions'));
    }

    /**
     * New campaign form. The product list only has this company's products.
     */
    public function create(Request $request): View
    {
        $products = $request->user()->company->products()->orderBy('name')->get();
        $selected = $request->integer('product_id') ?: null;

        return view('promotions.create', compact('products', 'selected'));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'product_id' => [
                'required',
                // The product must belong to the user's own company.
                Rule::exists('products', 'id')->where('company_id', $request->user()->company_id),
            ],
            'name' => ['required', 'string', 'max:255'],
            'starts_on' => ['required', 'date'],
            'ends_on' => ['required', 'date', 'after_or_equal:starts_on'],
            'discount_percent' => ['nullable', 'numeric', 'min:1', 'max:90'],
        ], [
            'ends_on.after_or_equal' => 'The end date cannot be before the start date.',
        ]);

        // A campaign cannot be too long
        $promotion = new Promotion($data);
        if ($promotion->days() > self::MAX_DAYS) {
            throw ValidationException::withMessages([
                'ends_on' => 'A campaign can last at most '.self::MAX_DAYS.' days.',
            ]);
        }

        // The same product cannot have two campaigns with overlapping dates
        $product = Product::find($data['product_id']);
        $overlaps = $product->promotions()
            ->whereDate('starts_on', '<=', $data['ends_on'])
            ->whereDate('ends_on', '>=', $data['starts_on'])
            ->exists();
        if ($overlaps) {
            throw ValidationException::withMessages([
                'starts_on' => 'This product already has another campaign on these dates.',
            ]);
        }

        // Creating through promotions() fills in company_id automatically.
        $request->user()->company->promotions()->create($data);

        return redirect()->route('promotions.index')
            ->with('status', 'Campaign added. Forecasts will take these days into account.');
    }

    public function destroy(Request $request, Promotion $promotion): RedirectResponse
    {
        // Trying to reach another company's record returns 404.
        abort_unless($promotion->company_id === $request->user()->company_id, 404);

        $promotion->delete();

        return redirect()->route('promotions.index')->with('status', 'Campaign deleted.');
    }
}
