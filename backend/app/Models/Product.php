<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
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
     * Current stock = stock in - (sales + waste)
     */
    public function currentStock(): float
    {
        $in = $this->stockMovements()
            ->where('type', StockMovement::TYPE_IN)
            ->sum('quantity');

        $out = $this->stockMovements()
            ->whereIn('type', [StockMovement::TYPE_SALE, StockMovement::TYPE_WASTE])
            ->sum('quantity');

        return (float) $in - (float) $out;
    }
}
