<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['product_id', 'type', 'quantity', 'moved_on', 'note'])]
class StockMovement extends Model
{
    public const TYPE_IN = 'in';

    public const TYPE_SALE = 'sale';

    public const TYPE_WASTE = 'waste';

    /**
     * Movement types and the names shown on screen.
     */
    public const TYPES = [
        self::TYPE_IN => 'Stock in',
        self::TYPE_SALE => 'Sale',
        self::TYPE_WASTE => 'Waste',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:2',
            'moved_on' => 'date',
        ];
    }

    /**
     * A movement belongs to a company.
     */
    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    /**
     * A movement belongs to a product.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * The type's display name (e.g. "Sale").
     */
    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }
}
