<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SubscriptionPackItem extends Model
{
    protected $fillable = [
        'pack_id',
        'product_id',
        'product_package_id',
        'name_snapshot',
        'variant_label_snapshot',
        'unit_snapshot',
        'quantity_per_person',
        'unit_price_paise_snapshot',
        'mrp_paise_snapshot',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'quantity_per_person' => 'decimal:3',
            'unit_price_paise_snapshot' => 'integer',
            'mrp_paise_snapshot' => 'integer',
            'sort_order' => 'integer',
        ];
    }

    public function pack(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPack::class, 'pack_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(ProductPackage::class, 'product_package_id');
    }

    public function formatForMembers(int $members): string
    {
        $qty = (float) $this->quantity_per_person * max(1, $members);
        $qtyStr = rtrim(rtrim(number_format($qty, 3, '.', ''), '0'), '.');
        $unit = trim((string) ($this->unit_snapshot ?? ''));

        return trim($this->name_snapshot.' '.$qtyStr.($unit !== '' ? ' '.$unit : ''));
    }
}
