<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CouponApplicationMode;
use App\Enums\CouponDiscountType;
use App\Enums\CouponEligibilityScope;
use App\Livewire\Admin\Coupons\Index as CouponsIndex;
use App\Models\AdminAuditLog;
use App\Models\User;
use App\Services\CouponAdminService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class Phase10CouponAutomaticPrefixSettingsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private CouponAdminService $service;

    protected function setUp(): void
    {
        parent::setUp();
        $this->assertSame('naatibasket_test', DB::selectOne('select database() as d')->d);
        $this->seed(RoleSeeder::class);

        $this->admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $this->admin->assignRole(AdminRole::Admin->value);
        $this->actingAs($this->admin);
        $this->service = app(CouponAdminService::class);
    }

    public function test_default_prefix_is_nb_fresh_and_changing_it_affects_new_automatic_coupons_only(): void
    {
        $this->assertSame('NB-FRESH-', $this->service->automaticCodePrefix());

        $original = $this->service->create($this->admin, $this->automaticPayload('Keep Old Prefix'));
        $this->assertStringStartsWith('NB-FRESH-', (string) $original->code);
        $originalCode = $original->code;

        $this->service->updateAutomaticCodePrefix($this->admin, 'NB-NEW-');
        $this->assertSame('NB-NEW-', $this->service->automaticCodePrefix());

        $fresh = $this->service->create($this->admin, $this->automaticPayload('Uses New Prefix'));
        $this->assertStringStartsWith('NB-NEW-', (string) $fresh->code);

        $this->assertSame($originalCode, $original->fresh()->code);
        $this->assertStringStartsWith('NB-FRESH-', (string) $original->fresh()->code);
    }

    public function test_invalid_prefix_is_rejected(): void
    {
        foreach (['A', 'TOOLONGPREFIX-', 'nb fresh-', 'BAD', '!!-', ''] as $invalid) {
            try {
                $this->service->updateAutomaticCodePrefix($this->admin, $invalid);
                $this->fail("Expected ValidationException for invalid prefix [{$invalid}]");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('automatic_coupon_prefix', $e->errors());
            }
        }

        $this->assertSame('NB-FRESH-', $this->service->automaticCodePrefix());
    }

    public function test_prefix_conflicting_with_existing_manual_code_is_rejected(): void
    {
        $this->service->create($this->admin, [
            'title' => 'Manual Promo',
            'code' => 'PROMO-123',
            'application_mode' => CouponApplicationMode::Manual->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
        ]);

        try {
            $this->service->updateAutomaticCodePrefix($this->admin, 'PROMO-');
            $this->fail('Expected ValidationException for prefix conflicting with manual code');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('automatic_coupon_prefix', $e->errors());
            $this->assertStringContainsString('PROMO-', $e->errors()['automatic_coupon_prefix'][0]);
        }

        $this->assertSame('NB-FRESH-', $this->service->automaticCodePrefix());
    }

    public function test_manual_codes_cannot_start_with_current_previous_nb_auto_or_nb_fresh_prefixes(): void
    {
        $this->service->updateAutomaticCodePrefix($this->admin, 'NB-NOW-');

        $cases = [
            'NB-NOW-ABC' => 'NB-NOW-',
            'NB-FRESH-XYZ' => 'NB-FRESH-',
            'NB-AUTO-999' => 'NB-AUTO-',
        ];

        foreach ($cases as $code => $expectedPrefix) {
            try {
                $this->service->create($this->admin, [
                    'title' => 'Blocked '.$code,
                    'code' => $code,
                    'application_mode' => CouponApplicationMode::Manual->value,
                    'discount_type' => CouponDiscountType::Fixed->value,
                    'discount_value_paise' => 500,
                    'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
                ]);
                $this->fail("Expected ValidationException for reserved manual code [{$code}]");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('code', $e->errors());
                $this->assertStringContainsString($expectedPrefix, $e->errors()['code'][0]);
            }
        }
    }

    public function test_prefix_change_is_audited(): void
    {
        $this->service->updateAutomaticCodePrefix($this->admin, 'NB-AUD-');

        $log = AdminAuditLog::query()
            ->where('action', 'coupon.automatic_prefix_updated')
            ->latest('id')
            ->first();

        $this->assertNotNull($log);
        $this->assertSame($this->admin->id, $log->actor_id);
        $this->assertSame('NB-FRESH-', $log->previous_state['automatic_coupon_prefix'] ?? null);
        $this->assertSame('NB-AUD-', $log->new_state['automatic_coupon_prefix'] ?? null);
    }

    public function test_livewire_coupon_settings_modal_saves_prefix(): void
    {
        Livewire::actingAs($this->admin)
            ->test(CouponsIndex::class)
            ->call('openCouponSettings')
            ->assertSet('automaticCouponPrefix', 'NB-FRESH-')
            ->set('automaticCouponPrefix', 'nb-lw-')
            ->call('saveCouponSettings')
            ->assertHasNoErrors()
            ->assertSet('automaticCouponPrefix', 'NB-LW-');

        $this->assertSame('NB-LW-', $this->service->automaticCodePrefix());

        $coupon = $this->service->create($this->admin, $this->automaticPayload('From Livewire Prefix'));
        $this->assertStringStartsWith('NB-LW-', (string) $coupon->code);
    }

    /**
     * @return array<string, mixed>
     */
    private function automaticPayload(string $title): array
    {
        return [
            'title' => $title,
            'application_mode' => CouponApplicationMode::Automatic->value,
            'discount_type' => CouponDiscountType::Fixed->value,
            'discount_value_paise' => 1000,
            'eligibility_scope' => CouponEligibilityScope::AllProducts->value,
            'is_active' => true,
            'priority' => 10,
        ];
    }
}
