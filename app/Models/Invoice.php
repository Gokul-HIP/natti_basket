<?php

namespace App\Models;

use App\Enums\InvoiceStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'order_id',
        'invoice_number',
        'invoice_date',
        'status',
        'currency',
        'customer_snapshot',
        'billing_address_snapshot',
        'delivery_address_snapshot',
        'subtotal_paise',
        'delivery_charge_paise',
        'discount_paise',
        'tax_paise',
        'total_paise',
        'line_items_snapshot',
        'pdf_path',
        'generated_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'order_id' => 'integer',
            'invoice_date' => 'date',
            'status' => InvoiceStatus::class,
            'customer_snapshot' => 'array',
            'billing_address_snapshot' => 'array',
            'delivery_address_snapshot' => 'array',
            'subtotal_paise' => 'integer',
            'delivery_charge_paise' => 'integer',
            'discount_paise' => 'integer',
            'tax_paise' => 'integer',
            'total_paise' => 'integer',
            'line_items_snapshot' => 'array',
            'generated_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
