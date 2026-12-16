<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

#[Fillable(['product_id', 'name', 'starts_on', 'ends_on', 'discount_percent'])]
class Promotion extends Model
{
    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'discount_percent' => 'decimal:2',
        ];
    }

    /**
     * A campaign belongs to a company.
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * A campaign belongs to a product.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The product's sale price during the campaign.
     */
    public function priceFor(Product $product): float
    {
        $price = (float) $product->price;

        return $this->discount_percent
            ? round($price * (1 - (float) $this->discount_percent / 100), 2)
            : $price;
    }

    /**
     * How many days the campaign lasts (start and end days included).
     */
    public function days(): int
    {
        return (int) $this->starts_on->diffInDays($this->ends_on) + 1;
    }

    /**
     * "active" (running), "upcoming" (in the future) or "past" (ended).
     */
    public function status(?Carbon $today = null): string
    {
        $today = ($today ?? Carbon::today())->copy()->startOfDay();

        if ($this->ends_on->lt($today)) {
            return 'past';
        }

        return $this->starts_on->gt($today) ? 'upcoming' : 'active';
    }
}
