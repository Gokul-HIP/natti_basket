<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UnitOfMeasure;
use App\Models\Category;
use App\Models\LastMinuteAddition;
use App\Models\Product;
use App\Models\User;
use App\Services\LastMinuteAdditionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase10LastMinuteAdditionServiceTest extends TestCase
{
    use RefreshDatabase;

    private LastMinuteAdditionService $service;

    private User $admin;

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);

        $this->service = app(LastMinuteAdditionService::class);
        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->actingAs($this->admin);

        $category = Category::query()->create([
            'name' => 'LMA Cat',
            'slug' => 'lma-cat-'.uniqid(),
            'is_active' => true,
        ]);
        $this->product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'LMA Product',
            'slug' => 'lma-product-'.uniqid(),
            'sku' => 'LMA-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Piece,
            'actual_price_paise' => 5000,
            'selling_price_paise' => 4000,
            'is_active' => true,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_create_enforces_unique_product_and_window(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');

        $row = $this->service->create($this->admin, [
            'product_id' => $this->product->id,
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 18:00:00',
        ]);

        $this->assertTrue($row->isWindowOpen());
        $this->assertSame(1, LastMinuteAddition::query()->count());

        $this->expectException(ValidationException::class);
        $this->service->create($this->admin, [
            'product_id' => $this->product->id,
            'starts_at' => '2026-06-16 10:00:00',
            'ends_at' => '2026-06-16 18:00:00',
        ]);
    }

    public function test_active_offers_respect_window(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $this->service->create($this->admin, [
            'product_id' => $this->product->id,
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 13:00:00',
        ]);

        $this->assertCount(1, $this->service->activeOffers());

        Carbon::setTestNow('2026-06-15 13:00:00');
        $this->assertCount(1, $this->service->activeOffers());

        Carbon::setTestNow('2026-06-15 13:00:01');
        $this->assertCount(0, $this->service->activeOffers());
    }

    public function test_merge_into_cart_increments_existing_line(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $this->service->create($this->admin, [
            'product_id' => $this->product->id,
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 18:00:00',
        ]);

        $cart = [
            ['product_id' => $this->product->id, 'qty_milli' => 1000],
            ['product_id' => 999, 'qty_milli' => 2000],
        ];

        $merged = $this->service->mergeIntoCart($cart, $this->product->id, 500);

        $this->assertCount(2, $merged);
        $this->assertSame(1500, $merged[0]['qty_milli']);
        $this->assertSame(999, $merged[1]['product_id']);
    }

    public function test_merge_rejects_outside_window(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $this->service->create($this->admin, [
            'product_id' => $this->product->id,
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 11:00:00',
        ]);

        $this->expectException(ValidationException::class);
        $this->service->mergeIntoCart([], $this->product->id, 1000);
    }
}
