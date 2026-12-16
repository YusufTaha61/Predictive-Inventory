<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'sku', 'unit', 'price', 'purchase_price', 'shelf_life_days'])]
class Product extends Model
{
    /**
     * Unit options for a product (the kind of measure, not the amount).
     */
    public const UNITS = ['pcs', 'kg', 'liter', 'pack', 'box'];

    protected function casts(): array
    {
        return [
            'price' => 'decimal:2',
            'purchase_price' => 'decimal:2',
            'shelf_life_days' => 'integer',
        ];
    }

    /**
     * A product belongs to a company.
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * A product can have many stock movements.
     */
    public function stockMovements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /**
     * A product can have many campaigns.
     */
    public function promotions(): HasMany
    {
        return $this->hasMany(Promotion::class);
    }

    /**
     * When no purchase price is entered, the cost is taken as 60% of the
     * sale price (the same assumption the ML service uses).
     */
    public const DEFAULT_COST_RATE = 0.6;

    /**
     * Cost of one unit: the purchase price, or 60% of the sale price.
     */
    public function unitCost(): float
    {
        return $this->purchase_price !== null
            ? (float) $this->purchase_price
            : (float) $this->price * self::DEFAULT_COST_RATE;
    }

    /**
     * Loads stock in and stock out totals in the same query
     * (so currentStock() does not run extra queries per product).
     */
    public function scopeWithStockTotals(Builder $query): Builder
    {
        return $query
            ->withSum(['stockMovements as stock_in' => fn ($q) => $q->where('type', StockMovement::TYPE_IN)], 'quantity')
            ->withSum(['stockMovements as stock_out' => fn ($q) => $q->whereIn('type', [StockMovement::TYPE_SALE, StockMovement::TYPE_WASTE])], 'quantity');
    }

    /**
     * Current stock = stock in - (sales + waste)
     */
    public function currentStock(): float
    {
        if (array_key_exists('stock_in', $this->attributes) && array_key_exists('stock_out', $this->attributes)) {
            return (float) $this->stock_in - (float) $this->stock_out;
        }

        $in = $this->stockMovements()
            ->where('type', StockMovement::TYPE_IN)
            ->sum('quantity');

        $out = $this->stockMovements()
            ->whereIn('type', [StockMovement::TYPE_SALE, StockMovement::TYPE_WASTE])
            ->sum('quantity');

        return (float) $in - (float) $out;
    }
}
