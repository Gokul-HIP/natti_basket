<?php

namespace App\Models;

use App\Enums\UnitOfMeasure;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id',
    'quantity',
    'unit_of_measure',
    'selling_price_paise',
    'actual_price_paise',
    'is_default',
    'display_order',
])]
class ProductPackage extends Model
{
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'quantity' => 'decimal:3',
            'unit_of_measure' => UnitOfMeasure::class,
            'selling_price_paise' => 'integer',
            'actual_price_paise' => 'integer',
            'is_default' => 'boolean',
            'display_order' => 'integer',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function label(): string
    {
        $qty = rtrim(rtrim(number_format((float) $this->quantity, 3, '.', ''), '0'), '.');
        $unit = $this->unit_of_measure?->shortLabel() ?? '';

        return trim($qty.' '.$unit);
    }
}
