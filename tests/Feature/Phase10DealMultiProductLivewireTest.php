<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Deals\Index as DealsIndex;
use App\Models\AdminAuditLog;
use App\Models\Category;
use App\Models\DealCampaign;
use App\Models\DealCampaignProduct;
use App\Models\Product;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class Phase10DealMultiProductLivewireTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);
    }

    public function test_create_campaign_with_three_products(): void
    {
        $products = [
            $this->makeProduct(10000),
            $this->makeProduct(20000),
            $this->makeProduct(30000),
        ];

        $component = Livewire::actingAs($this->admin)->test(DealsIndex::class)
            ->set('title', 'Triple Deal')
            ->set('isActive', true);

        foreach ($products as $index => $product) {
            $component->call('addProduct', $product->id)
                ->set('selectedProducts.'.$index.'.deal_price_rupees', number_format(($product->selling_price_paise - 1000) / 100, 2, '.', ''));
        }

        $component->call('saveCampaign')->assertHasNoErrors();

        $campaign = DealCampaign::query()->where('title', 'Triple Deal')->firstOrFail();
        $this->assertSame(3, $campaign->products()->where('is_active', true)->count());

        foreach ($products as $product) {
            $this->assertDatabaseHas('deal_campaign_products', [
                'deal_campaign_id' => $campaign->id,
                'product_id' => $product->id,
                'is_active' => 1,
            ]);
        }

        $this->assertSame(1, AdminAuditLog::query()->where('action', 'deal_campaign.created')->count());
    }

    public function test_row_above_catalogue_price_rejects_whole_save(): void
    {
        $good = $this->makeProduct(10000);
        $bad = $this->makeProduct(20000);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->set('title', 'Bad Row Deal')
            ->call('addProduct', $good->id)
            ->set('selectedProducts.0.deal_price_rupees', '80.00')
            ->call('addProduct', $bad->id)
            ->set('selectedProducts.1.deal_price_rupees', '250.00')
            ->call('saveCampaign')
            ->assertHasErrors(['selectedProducts.1.deal_price_rupees']);

        $this->assertDatabaseMissing('deal_campaigns', ['title' => 'Bad Row Deal']);
        $this->assertSame(0, DealCampaignProduct::query()->count());
    }

    public function test_overlapping_window_on_one_product_is_rejected(): void
    {
        $shared = $this->makeProduct(10000);
        $other = $this->makeProduct(15000);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->set('title', 'First Window')
            ->set('startsAt', now()->format('Y-m-d\TH:i'))
            ->set('endsAt', now()->addDays(2)->format('Y-m-d\TH:i'))
            ->call('addProduct', $shared->id)
            ->set('selectedProducts.0.deal_price_rupees', '80.00')
            ->call('saveCampaign')
            ->assertHasNoErrors();

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->set('title', 'Overlap Window')
            ->set('startsAt', now()->addDay()->format('Y-m-d\TH:i'))
            ->set('endsAt', now()->addDays(3)->format('Y-m-d\TH:i'))
            ->call('addProduct', $shared->id)
            ->set('selectedProducts.0.deal_price_rupees', '70.00')
            ->call('addProduct', $other->id)
            ->set('selectedProducts.1.deal_price_rupees', '120.00')
            ->call('saveCampaign')
            ->assertHasErrors();

        $this->assertDatabaseMissing('deal_campaigns', ['title' => 'Overlap Window']);
    }

    public function test_editing_adds_and_removes_products_with_audit(): void
    {
        $keep = $this->makeProduct(10000);
        $remove = $this->makeProduct(12000);
        $add = $this->makeProduct(14000);

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->set('title', 'Editable Deal')
            ->call('addProduct', $keep->id)
            ->set('selectedProducts.0.deal_price_rupees', '80.00')
            ->call('addProduct', $remove->id)
            ->set('selectedProducts.1.deal_price_rupees', '90.00')
            ->call('saveCampaign')
            ->assertHasNoErrors();

        $campaign = DealCampaign::query()->where('title', 'Editable Deal')->firstOrFail();

        Livewire::actingAs($this->admin)
            ->test(DealsIndex::class)
            ->call('startEdit', $campaign->id)
            ->assertSet('editingCampaignId', $campaign->id)
            ->call('removeProduct', $remove->id)
            ->call('addProduct', $add->id)
            ->set('selectedProducts.1.deal_price_rupees', '110.00')
            ->call('saveCampaign')
            ->assertHasNoErrors();

        $activeIds = $campaign->products()->where('is_active', true)->pluck('product_id')->sort()->values()->all();
        $this->assertSame([$keep->id, $add->id], $activeIds);
        $this->assertFalse(
            (bool) $campaign->products()->where('product_id', $remove->id)->value('is_active')
        );

        $updateLog = AdminAuditLog::query()
            ->where('action', 'deal_campaign.updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($updateLog);
        $this->assertContains($add->id, $updateLog->new_state['products_added'] ?? []);
        $this->assertContains($remove->id, $updateLog->new_state['products_removed'] ?? []);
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
