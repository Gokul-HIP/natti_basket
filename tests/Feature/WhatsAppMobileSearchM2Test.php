<?php

namespace Tests\Feature;

use App\Enums\UnitOfMeasure;
use App\Services\StorefrontSearchService;
use App\Services\WhatsAppLinkToken;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\CreatesSubscriptionFixtures;
use Tests\TestCase;

class WhatsAppMobileSearchM2Test extends TestCase
{
    use CreatesSubscriptionFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        StorefrontSearchService::clearCache();
    }

    public function test_search_api_requires_valid_token_and_sets_no_cookies(): void
    {
        $this->getJson('/m/invalid-tampered-token/api/search?q=tomato')
            ->assertNotFound()
            ->assertJson(['ok' => false]);

        $geo = $this->makeGeoAndStore('M2A');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543301');
        $product = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $this->makeStoreInventoryForProduct($geo['store'], $product, '10.000');

        $token = app(WhatsAppLinkToken::class)->issue($cust['user']->mobile_number);
        $res = $this->getJson("/m/{$token}/api/search?q=tomato")->assertOk();

        $this->assertFalse($res->headers->has('Set-Cookie'), '/m search API must not set cookies.');
        $res->assertJsonStructure([
            'data' => [['id', 'slug', 'name', 'category', 'pack', 'price', 'img', 'in_stock', 'url']],
            'query',
            'suggestion',
            'fuzzy',
        ]);
    }

    public function test_ranking_order_excludes_inactive_and_matches_storefront_shape(): void
    {
        $geo = $this->makeGeoAndStore('M2B');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543302');

        $pContains = $this->makeSubscriptionProduct(null, 'Spicy Pea Curry', UnitOfMeasure::Kilogram);
        $pWordStart = $this->makeSubscriptionProduct(null, 'Green Pea', UnitOfMeasure::Kilogram);
        $pStarts = $this->makeSubscriptionProduct(null, 'Pea Pods', UnitOfMeasure::Kilogram);
        $pExact = $this->makeSubscriptionProduct(null, 'Pea', UnitOfMeasure::Kilogram);
        $this->makeSubscriptionProduct(null, 'Pea Hidden', UnitOfMeasure::Kilogram, 4000, 5000, false);

        foreach ([$pContains, $pWordStart, $pStarts, $pExact] as $p) {
            $this->makeStoreInventoryForProduct($geo['store'], $p, '5.000');
        }

        $token = app(WhatsAppLinkToken::class)->issue($cust['user']->mobile_number);
        $mResp = $this->getJson("/m/{$token}/api/search?q=pea")->assertOk()->json();
        $sfResp = $this->getJson('/api/storefront/search/suggest?q=pea')->assertOk()->json();

        $names = array_column($mResp['data'], 'name');
        $this->assertSame(['Pea', 'Pea Pods', 'Green Pea', 'Spicy Pea Curry'], $names);
        $this->assertNotContains('Pea Hidden', $names);

        $this->assertSame(array_keys($sfResp['data'][0]), array_keys($mResp['data'][0]));
    }

    public function test_fuzzy_typo_match_and_q_length_cap(): void
    {
        $geo = $this->makeGeoAndStore('M2C');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543303');
        $tomato = $this->makeSubscriptionProduct(null, 'Tomato', UnitOfMeasure::Kilogram);
        $this->makeStoreInventoryForProduct($geo['store'], $tomato, '5.000');

        $token = app(WhatsAppLinkToken::class)->issue($cust['user']->mobile_number);

        $fuzzy = $this->getJson("/m/{$token}/api/search?q=tomatoe")->assertOk()->json();
        $this->assertTrue($fuzzy['fuzzy']);
        $this->assertSame(['Tomato'], array_column($fuzzy['data'], 'name'));

        $longQuery = str_repeat('a', 100);
        $capped = $this->getJson("/m/{$token}/api/search?q={$longQuery}")->assertOk()->json();
        $this->assertSame(64, mb_strlen($capped['query']));
    }

    public function test_m_search_results_page_renders_matches(): void
    {
        $geo = $this->makeGeoAndStore('M2D');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543304');
        $carrot = $this->makeSubscriptionProduct(null, 'Carrot', UnitOfMeasure::Kilogram);
        $this->makeStoreInventoryForProduct($geo['store'], $carrot, '5.000');

        $token = app(WhatsAppLinkToken::class)->issue($cust['user']->mobile_number);

        $this->get("/m/{$token}/search?q=Carrot")
            ->assertOk()
            ->assertSee('Carrot');
    }

    public function test_blank_or_missing_q_on_search_redirects_to_home_without_q(): void
    {
        $geo = $this->makeGeoAndStore('M2E');
        $cust = $this->makeCustomerWithProfileAndAddress($geo['serviceArea'], '+919876543305');
        $token = app(WhatsAppLinkToken::class)->issue($cust['user']->mobile_number);
        $expectedHome = route('whatsapp.m.home', ['token' => $token]);

        $missing = $this->get("/m/{$token}/search")->assertRedirect($expectedHome);
        $this->assertStringContainsString($token, (string) $missing->headers->get('Location'));
        $this->assertStringNotContainsString('q=', (string) $missing->headers->get('Location'));

        $blank = $this->get("/m/{$token}/search?q=%20%20")->assertRedirect($expectedHome);
        $this->assertStringContainsString($token, (string) $blank->headers->get('Location'));
        $this->assertStringNotContainsString('q=', (string) $blank->headers->get('Location'));
    }
}
