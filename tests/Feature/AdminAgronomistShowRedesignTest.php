<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\ProductVerificationStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Agronomists\Show as AgronomistShow;
use App\Models\Agronomist;
use App\Models\Category;
use App\Models\Product;
use App\Models\ProductVerification;
use App\Models\User;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AdminAgronomistShowRedesignTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_show_page_avoids_double_escaping_shows_stats_filters_search_and_pagination(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $agronomist = Agronomist::create([
            'agronomist_code' => 'AGR-DEMO-04',
            'name' => 'Dr. Siddharth Hegde',
            'qualification' => 'B.Sc. Agriculture & MBA Agribusiness, UAS Bengaluru',
            'credentials' => '7 years experience · Region: Ramanagara & Tumakuru · GAP Lead',
            'short_bio' => 'Coordinates GAP compliance.',
            'is_active' => true,
        ]);

        $category = Category::create([
            'parent_id' => null,
            'depth' => 0,
            'name' => 'Vegetables',
            'slug' => 'show-test-veg',
            'display_order' => 1,
            'is_active' => true,
        ]);

        // Create 12 products: 10 Verified, 1 Pending, 1 Rejected
        for ($i = 1; $i <= 12; $i++) {
            $product = Product::create([
                'category_id' => $category->id,
                'sku' => 'AG-'.str_pad((string) $i, 3, '0', STR_PAD_LEFT),
                'name' => $i === 11 ? 'Special Kale' : "Produce Item {$i}",
                'slug' => "ag-item-{$i}",
                'short_description' => 'Fresh',
                'description' => 'Fresh produce.',
                'shelf_life' => '3 days',
                'unit_quantity' => '0.500',
                'unit_of_measure' => UnitOfMeasure::Kilogram,
                'selling_price_paise' => 2500,
                'actual_price_paise' => 3000,
                'is_active' => true,
            ]);

            $status = match ($i) {
                11 => ProductVerificationStatus::Pending,
                12 => ProductVerificationStatus::RejectedByAdmin,
                default => ProductVerificationStatus::ApprovedByAdmin,
            };

            ProductVerification::create([
                'product_id' => $product->id,
                'agronomist_id' => $agronomist->id,
                'status' => $status,
                'is_current' => true,
                'verified_at' => $status === ProductVerificationStatus::ApprovedByAdmin ? now()->subDays($i) : null,
            ]);
        }

        // Full page GET checks single-escaping and stats
        $response = $this->actingAs($admin)->get(route('admin.agronomists.show', $agronomist));
        $response->assertOk()
            ->assertSee('B.Sc. Agriculture &amp; MBA Agribusiness, UAS Bengaluru', false)
            ->assertDontSee('&amp;amp;', false)
            ->assertSee('7 years experience')
            ->assertSee('Region: Ramanagara &amp; Tumakuru', false)
            ->assertSee('GAP Lead')
            ->assertSee('data-testid="stat-verified">10<', false)
            ->assertSee('data-testid="stat-pending">1<', false)
            ->assertSee('data-testid="stat-rejected">1<', false);

        // Livewire filter tabs, search, and pagination (10 per page)
        $component = Livewire::actingAs($admin)
            ->test(AgronomistShow::class, ['agronomist' => $agronomist])
            ->assertViewHas('verifications', fn ($p) => $p->count() === 10 && $p->total() === 12);

        $component->call('setHistoryStatus', 'pending')
            ->assertViewHas('verifications', fn ($p) => $p->total() === 1)
            ->assertSee('Special Kale');

        $component->call('setHistoryStatus', 'rejected')
            ->assertViewHas('verifications', fn ($p) => $p->total() === 1)
            ->assertSee('Produce Item 12');

        $component->call('setHistoryStatus', 'all')
            ->set('historySearch', 'AG-011')
            ->assertViewHas('verifications', fn ($p) => $p->total() === 1)
            ->assertSee('Special Kale')
            ->assertDontSee('Produce Item 12');
    }
}
