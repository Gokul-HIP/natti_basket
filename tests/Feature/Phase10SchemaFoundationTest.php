<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class Phase10SchemaFoundationTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase10_core_tables_and_order_columns_exist(): void
    {
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);

        foreach ([
            'deal_campaigns',
            'deal_campaign_products',
            'coupons',
            'coupon_product_eligibilities',
            'coupon_category_eligibilities',
            'coupon_redemptions',
            'coupon_customer_daily_redemptions',
            'delivery_instruction_options',
            'last_minute_additions',
            'order_admin_adjustments',
            'order_admin_adjustment_allocations',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing table {$table}");
        }

        foreach ([
            'deal_discount_paise',
            'main_coupon_discount_paise',
            'alternative_coupon_discount_paise',
            'coupon_discount_paise',
            'admin_adjustment_paise',
            'applied_coupon_id',
            'promotion_snapshot',
            'delivery_instructions_snapshot',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('orders', $column), "Missing orders.{$column}");
        }

        foreach ([
            'regular_unit_price_paise',
            'deal_unit_price_paise',
            'deal_campaign_product_id',
            'deal_discount_paise',
            'main_coupon_discount_paise',
            'alternative_coupon_discount_paise',
            'admin_adjustment_paise',
            'net_line_paise',
            'refunded_merchandise_paise',
            'refunded_qty_milli',
        ] as $column) {
            $this->assertTrue(Schema::hasColumn('order_items', $column), "Missing order_items.{$column}");
        }
    }
}
