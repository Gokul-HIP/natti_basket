<?php

namespace App\Models;

use App\Enums\NutritionType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'product_id',
    'nutrition_type',
    'value',
    'unit',
])]
class ProductNutritionFact extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'product_id' => 'integer',
            'nutrition_type' => NutritionType::class,
            'value' => 'decimal:3',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class, 'product_id');
    }

    public function formattedValue(): string
    {
        $str = (string) $this->value;

        if (str_contains($str, '.')) {
            $str = rtrim(rtrim($str, '0'), '.');
        }

        return $str === '' ? '0' : $str;
    }
}
