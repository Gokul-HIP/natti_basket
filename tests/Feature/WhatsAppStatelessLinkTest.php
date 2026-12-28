<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\UnitOfMeasure;
use App\Models\Category;
use App\Models\LocalStore;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\WhatsAppLinkToken;
use App\Services\WhatsappInboundMessageService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class WhatsAppStatelessLinkTest extends TestCase
{
    use RefreshDatabase;

    private string $testKey;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);

        $this->testKey = base64_encode(random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES));
        config([
            'whatsapp.link_key' => $this->testKey,
            'whatsapp.link_ttl_minutes' => 120,
            'whatsjet.base_url' => 'https://wa.example.test/api',
            'whatsjet.vendor_uid' => 'vendor-test',
            'whatsjet.token' => 'secret-token',
            'whatsjet.phone_number_id' => '1234567890',
        ]);
        Cache::flush();
    }

    public function test_token_round_trip_tampering_truncation_expiry_wrong_key_and_missing_key(): void
    {
        $service = app(WhatsAppLinkToken::class);
        $token = $service->issue('+919876543210');

        // Phone digits must never appear in the token string.
        $this->assertStringNotContainsString('9876543210', $token);
        $this->assertStringNotContainsString('919876543210', $token);

        // Round trip.
        $this->assertSame('+919876543210', $service->verify($token));

        // One changed character.
        $last = substr($token, -1);
        $tampered = substr($token, 0, -1).($last === 'A' ? 'B' : 'A');
        $this->assertNull($service->verify($tampered));

        // Truncated.
        $this->assertNull($service->verify(substr($token, 0, 20)));

        // Wrong key.
        config(['whatsapp.link_key' => base64_encode(random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES))]);
        $this->assertNull($service->verify($token));

        // Expired.
        config(['whatsapp.link_key' => $this->testKey]);
        $shortLived = $service->issue('+919876543210', 1);
        $this->travel(2)->minutes();
        $this->assertNull($service->verify($shortLived));

        // Missing key throws loudly (never falls back to APP_KEY).
        config(['whatsapp.link_key' => '']);
        $this->expectException(RuntimeException::class);
        $service->issue('+919876543210');
    }

    public function test_make_link_key_command_outputs_valid_32_byte_base64_key(): void
    {
        $exit = Artisan::call('whatsapp:make-link-key');
        $output = trim(Artisan::output());

        $this->assertSame(0, $exit);
        $decoded = base64_decode($output, true);
        $this->assertNotFalse($decoded);
        $this->assertSame(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES, strlen($decoded));
    }

    public function test_old_w_routes_return_404(): void
    {
        $this->get('/w')->assertNotFound();
        $this->get('/w/cart')->assertNotFound();
        $this->get('/w/checkout')->assertNotFound();
        $this->get('/w/wallet')->assertNotFound();
        $this->get('/w/some-old-token')->assertNotFound();
    }

    public function test_m_pages_send_no_cookies_have_security_headers_and_work_in_two_clients(): void
    {
        $token = app(WhatsAppLinkToken::class)->issue('+919811112222');

        foreach (['', '/cart', '/address', '/checkout', '/wallet'] as $suffix) {
            $response = $this->get('/m/'.$token.$suffix);
            $response->assertOk();
            $this->assertNull($response->headers->get('Set-Cookie'), "Unexpected Set-Cookie on /m/{token}{$suffix}");
            $this->assertSame('no-referrer', $response->headers->get('Referrer-Policy'));
            $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
            $this->assertSame('noindex, nofollow', $response->headers->get('X-Robots-Tag'));
        }

        // Opening the exact same link twice creates only ONE customer record (forwarded link allowed).
        $this->assertSame(1, User::query()->whereMobileNumber('919811112222')->count());
        $this->get('/m/'.$token)->assertOk();
        $this->assertSame(1, User::query()->whereMobileNumber('919811112222')->count());
    }

    public function test_missing_invalid_and_expired_tokens_show_generic_message_and_rate_limit(): void
    {
        $generic = 'This link has expired or is invalid. Send Hi on WhatsApp for a new one.';

        $this->get('/m')
            ->assertNotFound()
            ->assertSee($generic)
            ->assertHeader('Referrer-Policy', 'no-referrer');

        $this->get('/m/totally-invalid-token')
            ->assertNotFound()
            ->assertSee($generic)
            ->assertDontSee('totally-invalid-token');

        $expired = app(WhatsAppLinkToken::class)->issue('+919822223333', 1);
        $this->travel(2)->minutes();
        $this->get('/m/'.$expired)
            ->assertNotFound()
            ->assertSee($generic);

        $this->get('/m/'.$expired.'/order-confirmation/ORD-SECRET-123')
            ->assertNotFound()
            ->assertSee($generic)
            ->assertSee('If you just paid, your order confirmation has been sent on WhatsApp.')
            ->assertDontSee('ORD-SECRET-123');

        // Rate-limit invalid attempts per IP (20/min).
        for ($i = 0; $i < 18; $i++) {
            $this->get('/m/bad-token-'.$i)->assertNotFound();
        }
        $this->get('/m/bad-token-overflow')->assertStatus(429);
    }

    public function test_staff_and_blocked_phones_are_rejected(): void
    {
        $staff = User::factory()->create([
            'mobile_number' => '+919833334444',
            'account_status' => AccountStatus::Active,
        ]);
        $staff->assignRole(AdminRole::Admin->value);

        $staffToken = app(WhatsAppLinkToken::class)->issue('+919833334444');
        $this->get('/m/'.$staffToken)
            ->assertStatus(403)
            ->assertSee('This link has expired or is invalid. Send Hi on WhatsApp for a new one.');

        $blocked = User::factory()->create([
            'mobile_number' => '+919844445555',
            'account_status' => AccountStatus::Suspended,
        ]);
        $blocked->customerProfile()->create([
            'customer_code' => 'CUST-BLOCK-1',
            'registration_source' => 'whatsapp',
        ]);

        $blockedToken = app(WhatsAppLinkToken::class)->issue('+919844445555');
        $this->get('/m/'.$blockedToken)
            ->assertStatus(403)
            ->assertSee('This link has expired or is invalid. Send Hi on WhatsApp for a new one.');
    }

    public function test_hi_flow_sends_stateless_m_link_and_never_writes_whatsapp_order_links(): void
    {
        Http::fake(['*' => Http::response(['status' => 'success'], 200)]);

        $service = app(WhatsappInboundMessageService::class);
        $payload = [
            'message' => [
                'whatsapp_message_id' => 'wamid.stateless.001',
                'body' => 'Hi',
                'whatsapp_business_phone_number_id' => '1234567890',
                'is_new_message' => true,
            ],
            'contact' => [
                'phone_number' => '919855556666',
                'first_name' => 'Asha',
            ],
        ];

        $this->assertSame(WhatsappInboundMessageService::QUEUED, $service->intake($payload));
        $this->assertSame(WhatsappInboundMessageService::DUPLICATE, $service->intake($payload));

        // Never writes to whatsapp_order_links.
        $this->assertSame(0, DB::table('whatsapp_order_links')->count());

        Http::assertSent(function ($request): bool {
            $url = (string) ($request['cta_url']['url'] ?? '');

            return str_contains($url, '/m/') && ! str_contains($url, '/w/');
        });

        // Second greeting within 2 minutes triggers the repeat-guard text instead of a second CTA URL link.
        $payload['message']['whatsapp_message_id'] = 'wamid.stateless.002';
        $this->assertSame(WhatsappInboundMessageService::QUEUED, $service->intake($payload));
        $this->assertSame(0, DB::table('whatsapp_order_links')->count());
    }

    public function test_stateless_cart_api_adds_and_persists_items_without_cookies(): void
    {
        $category = Category::create([
            'name' => 'Vegetables',
            'slug' => 'vegetables-m',
            'depth' => 0,
            'display_order' => 1,
            'is_active' => true,
        ]);
        $product = Product::create([
            'category_id' => $category->id,
            'sku' => 'M-TOM-001',
            'name' => 'Stateless Tomato',
            'slug' => 'stateless-tomato',
            'short_description' => 'Fresh.',
            'unit_quantity' => '1.000',
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 4000,
            'actual_price_paise' => 5000,
            'is_active' => true,
        ]);
        $package = ProductPackage::create([
            'product_id' => $product->id,
            'quantity' => '0.500',
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => 2500,
            'actual_price_paise' => 3000,
            'is_default' => true,
            'status' => 'active',
            'display_order' => 1,
        ]);
        $city = \App\Models\City::create(['name' => 'Bengaluru', 'slug' => 'bengaluru-m', 'state' => 'Karnataka', 'is_active' => true]);
        $area = \App\Models\Area::create(['city_id' => $city->id, 'name' => 'Indiranagar', 'slug' => 'indiranagar-m', 'is_active' => true]);
        $store = LocalStore::create([
            'store_code' => 'TST-M',
            'name' => 'Test Store',
            'contact_person' => 'Lead',
            'mobile_number' => '9876500111',
            'email' => 'tstm@naatibasket.test',
            'address' => 'Hub Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ]);
        StoreInventory::create([
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'quantity_on_hand' => '10.000',
            'reserved_quantity' => '0.000',
            'is_active' => true,
        ]);

        $token = app(WhatsAppLinkToken::class)->issue('+919866667777');

        $response = $this->postJson('/m/'.$token.'/api/cart/items', [
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'quantity' => 2,
        ]);

        $response->assertOk()
            ->assertJson(['ok' => true, 'cart_count' => 2]);
        $this->assertNull($response->headers->get('Set-Cookie'));

        $this->get('/m/'.$token.'/cart')
            ->assertOk()
            ->assertSee('Stateless Tomato');
    }

    public function test_tokens_are_masked_in_helpers_and_audit_logs(): void
    {
        $token = app(WhatsAppLinkToken::class)->issue('+919877778888');
        $prefix = substr($token, 0, 6).'...';

        $this->assertSame($prefix, WhatsAppLinkToken::mask($token));
        $this->assertSame(
            'https://example.com/m/'.$prefix.'/checkout',
            WhatsAppLinkToken::maskUrls('https://example.com/m/'.$token.'/checkout'),
        );

        $log = app(AuditLogger::class)->log(
            action: 'test.mask',
            targetLabel: 'https://example.com/m/'.$token,
            newState: ['url' => 'https://example.com/m/'.$token.'/cart'],
        );

        $this->assertStringNotContainsString($token, (string) $log->target_label);
        $this->assertStringContainsString($prefix, (string) $log->target_label);
        $this->assertStringNotContainsString($token, (string) ($log->new_state['url'] ?? ''));
    }
}
