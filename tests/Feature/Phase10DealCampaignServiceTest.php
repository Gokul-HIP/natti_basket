<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\UnitOfMeasure;
use App\Models\AdminAuditLog;
use App\Models\Category;
use App\Models\DealCampaignProduct;
use App\Models\Product;
use App\Models\User;
use App\Services\DealCampaignService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase10DealCampaignServiceTest extends TestCase
{
    use RefreshDatabase;

    private DealCampaignService $service;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);

        $this->service = app(DealCampaignService::class);
        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->actingAs($this->admin);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_create_campaign_sets_guard_when_window_is_open(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $campaign = $this->service->createCampaign($this->admin, [
            'title' => 'Lunch Deal',
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 18:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 7500],
            ],
        ]);

        $row = DealCampaignProduct::query()->where('deal_campaign_id', $campaign->id)->firstOrFail();
        $this->assertSame(1, $row->active_product_guard);
        $this->assertSame(7500, $row->deal_price_paise);
        $this->assertSame(10000, $row->regular_price_paise);
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'deal_campaign.created')->count());
    }

    public function test_rejects_deal_price_not_below_catalogue(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $this->expectException(ValidationException::class);

        $this->service->createCampaign($this->admin, [
            'title' => 'Bad Deal',
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 18:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 10000],
            ],
        ]);
    }

    public function test_rejects_overlapping_active_windows_for_same_product(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $this->service->createCampaign($this->admin, [
            'title' => 'Morning',
            'starts_at' => '2026-06-15 09:00:00',
            'ends_at' => '2026-06-15 15:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 8000],
            ],
        ]);

        $this->expectException(ValidationException::class);

        $this->service->createCampaign($this->admin, [
            'title' => 'Afternoon overlap',
            'starts_at' => '2026-06-15 14:00:00',
            'ends_at' => '2026-06-15 20:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 7000],
            ],
        ]);
    }

    public function test_allows_non_overlapping_sequential_campaigns_for_same_product(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $first = $this->service->createCampaign($this->admin, [
            'title' => 'First window',
            'starts_at' => '2026-06-15 09:00:00',
            'ends_at' => '2026-06-15 14:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 8000],
            ],
        ]);

        $second = $this->service->createCampaign($this->admin, [
            'title' => 'Second window',
            'starts_at' => '2026-06-15 14:00:00',
            'ends_at' => '2026-06-15 20:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 7000],
            ],
        ]);

        $firstRow = DealCampaignProduct::query()->where('deal_campaign_id', $first->id)->firstOrFail();
        $secondRow = DealCampaignProduct::query()->where('deal_campaign_id', $second->id)->firstOrFail();

        $this->assertSame(1, $firstRow->active_product_guard);
        $this->assertNull($secondRow->active_product_guard);

        Carbon::setTestNow('2026-06-15 14:00:00');
        $this->service->reconcileGuardsForProduct($product->id);

        $firstRow->refresh();
        $secondRow->refresh();
        $this->assertNull($firstRow->active_product_guard);
        $this->assertSame(1, $secondRow->active_product_guard);
    }

    public function test_resolve_live_deal_returns_row_when_valid(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $campaign = $this->service->createCampaign($this->admin, [
            'title' => 'Live',
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 18:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 7500],
            ],
        ]);

        $resolved = $this->service->resolveLiveDealForProduct($product);
        $this->assertNotNull($resolved);
        $this->assertSame($campaign->id, $resolved->deal_campaign_id);
        $this->assertSame(7500, $resolved->deal_price_paise);
    }

    public function test_resolve_live_deal_rejects_when_catalogue_price_not_above_deal(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $this->service->createCampaign($this->admin, [
            'title' => 'Live',
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 18:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 7500],
            ],
        ]);

        $product->update(['selling_price_paise' => 7500, 'actual_price_paise' => 7500]);

        $this->assertNull($this->service->resolveLiveDealForProduct($product->fresh()));
    }

    public function test_resolve_live_deal_rejects_stale_guard_after_window_ends(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $campaign = $this->service->createCampaign($this->admin, [
            'title' => 'Ends soon',
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 13:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 7500],
            ],
        ]);

        $row = DealCampaignProduct::query()->where('deal_campaign_id', $campaign->id)->firstOrFail();
        $this->assertSame(1, $row->active_product_guard);

        Carbon::setTestNow('2026-06-15 13:00:00');
        $this->assertNull($this->service->resolveLiveDealForProduct($product));
        $this->assertSame(1, $row->fresh()->active_product_guard);
    }

    public function test_sweep_guards_clears_stale_and_activates_next_window(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $first = $this->service->createCampaign($this->admin, [
            'title' => 'First',
            'starts_at' => '2026-06-15 09:00:00',
            'ends_at' => '2026-06-15 13:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 8000],
            ],
        ]);

        $second = $this->service->createCampaign($this->admin, [
            'title' => 'Second',
            'starts_at' => '2026-06-15 13:00:00',
            'ends_at' => '2026-06-15 20:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 7000],
            ],
        ]);

        Carbon::setTestNow('2026-06-15 13:30:00');

        $exit = Artisan::call('deals:sweep-guards');
        $this->assertSame(0, $exit);

        $firstRow = DealCampaignProduct::query()->where('deal_campaign_id', $first->id)->firstOrFail();
        $secondRow = DealCampaignProduct::query()->where('deal_campaign_id', $second->id)->firstOrFail();
        $this->assertNull($firstRow->active_product_guard);
        $this->assertSame(1, $secondRow->active_product_guard);
    }

    public function test_rejects_ends_at_not_after_starts_at(): void
    {
        $this->expectException(ValidationException::class);

        $this->service->createCampaign($this->admin, [
            'title' => 'Invalid window',
            'starts_at' => '2026-06-15 12:00:00',
            'ends_at' => '2026-06-15 12:00:00',
            'products' => [],
        ]);
    }

    public function test_deactivating_campaign_clears_guard(): void
    {
        Carbon::setTestNow('2026-06-15 12:00:00');
        $product = $this->makeProduct(sellingPricePaise: 10000);

        $campaign = $this->service->createCampaign($this->admin, [
            'title' => 'Active then off',
            'starts_at' => '2026-06-15 10:00:00',
            'ends_at' => '2026-06-15 18:00:00',
            'products' => [
                ['product_id' => $product->id, 'deal_price_paise' => 7500],
            ],
        ]);

        $this->service->updateCampaign($this->admin, $campaign, [
            'is_active' => false,
        ]);

        $row = DealCampaignProduct::query()->where('deal_campaign_id', $campaign->id)->firstOrFail();
        $this->assertNull($row->active_product_guard);
        $this->assertNull($this->service->resolveLiveDealForProduct($product));
        $this->assertSame(1, AdminAuditLog::query()->where('action', 'deal_campaign.updated')->count());
    }

    private function makeProduct(int $sellingPricePaise): Product
    {
        $category = Category::query()->create([
            'name' => 'Deal Cat '.uniqid(),
            'slug' => 'deal-cat-'.uniqid(),
            'is_active' => true,
        ]);

        return Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Deal Product '.uniqid(),
            'slug' => 'deal-product-'.uniqid(),
            'sku' => 'DEAL-'.uniqid(),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellingPricePaise + 1000,
            'selling_price_paise' => $sellingPricePaise,
            'is_active' => true,
        ]);
    }
}
