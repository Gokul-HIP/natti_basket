<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DealCampaignProduct extends Model
{
    use HasFactory;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'deal_campaign_id',
        'product_id',
        'regular_price_paise',
        'deal_price_paise',
        'is_active',
        'display_order',
        'active_product_guard',
        'created_by',
        'updated_by',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'regular_price_paise' => 'integer',
            'deal_price_paise' => 'integer',
            'is_active' => 'boolean',
            'display_order' => 'integer',
            'active_product_guard' => 'integer',
        ];
    }

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(DealCampaign::class, 'deal_campaign_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
