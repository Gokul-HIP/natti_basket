<?php

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ProductStockIncreased
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public int $productId,
        public ?int $localStoreId = null,
    ) {}
}
