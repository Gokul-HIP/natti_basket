<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Storefront\Login;
use App\Livewire\Storefront\Register;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\User;
use App\Services\Auth\PasswordLoginService;
use App\Services\Auth\UserMobileDirectory;
use App\Services\CustomerManagementService;
use App\Services\CustomerPortalService;
use App\Services\StaffManagementService;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MobileNumberCanonicalTest extends TestCase
{
    use RefreshDatabase;

    private const CANONICAL = '+919845011111';

    /**
     * Every way a person may type the same number.
     *
     * @return list<string>
     */
    private function variantsOfTheSameNumber(): array
    {
        return ['9845011111', '98450 11111', '+91 98450 11111', '+919845011111', '919845011111', '09845011111'];
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    private function admin(): User
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        return $admin;
    }

    /**
     * @return array<string, mixed>
     */
    private function customerData(string $email, string $mobile): array
    {
        return [
            'name' => 'Test Customer',
            'email' => $email,
            'mobile_number' => $mobile,
            'account_status' => AccountStatus::Active->value,
        ];
    }

    public function test_every_write_path_stores_the_canonical_form(): void
    {
        $user = User::factory()->create(['mobile_number' => '98450 11111']);
        $this->assertSame(self::CANONICAL, $user->fresh()->mobile_number);

        $user->update(['mobile_number' => '+91 98450 22222']);
        $this->assertSame('+919845022222', $user->fresh()->mobile_number);

        $profile = CustomerProfile::create([
            'user_id' => $user->id,
            'customer_code' => 'NB-CUS-MN0001',
            'alternate_mobile_number' => '9845033333',
        ]);
        $this->assertSame('+919845033333', $profile->fresh()->alternate_mobile_number);

        $address = new CustomerAddress(['recipient_mobile' => '9845044444', 'alternate_mobile' => '919845055555']);
        $this->assertSame('+919845044444', $address->recipient_mobile);
        $this->assertSame('+919845055555', $address->alternate_mobile);

        $store = new LocalStore(['mobile_number' => '9845066666']);
        $this->assertSame('+919845066666', $store->mobile_number);
    }

    public function test_blank_mobile_numbers_stay_null(): void
    {
        $user = User::factory()->create(['mobile_number' => null]);

        $this->assertNull($user->fresh()->mobile_number);
    }

    public function test_registration_rejects_every_variant_of_an_existing_customer_number(): void
    {
        User::factory()->create(['mobile_number' => self::CANONICAL]);
        $usersBefore = User::query()->count();

        foreach ($this->variantsOfTheSameNumber() as $index => $variant) {
            $component = Livewire::test(Register::class)
                ->set('name', 'Second Account')
                ->set('mobile_number', $variant)
                ->set('email', "second{$index}@example.com")
                ->set('password', 'SecretPass123!')
                ->set('password_confirmation', 'SecretPass123!')
                ->set('terms', true)
                ->call('register')
                ->assertHasErrors('mobile_number');

            $this->assertSame(
                ['This mobile number is already registered. Please log in.'],
                $component->errors()->get('mobile_number'),
                "Variant {$variant} was not rejected as already registered.",
            );
        }

        $this->assertSame($usersBefore, User::query()->count());
    }

    public function test_registration_is_also_blocked_by_a_staff_account_holding_the_number(): void
    {
        $staff = User::factory()->create(['mobile_number' => self::CANONICAL]);
        $staff->assignRole(AdminRole::OrderManager->value);

        Livewire::test(Register::class)
            ->set('name', 'Customer')
            ->set('mobile_number', '9845011111')
            ->set('email', 'customer@example.com')
            ->set('password', 'SecretPass123!')
            ->set('password_confirmation', 'SecretPass123!')
            ->set('terms', true)
            ->call('register')
            ->assertHasErrors('mobile_number');

        $this->assertDatabaseMissing('users', ['email' => 'customer@example.com']);
    }

    public function test_registration_rejects_an_invalid_number_and_saves_a_valid_one_in_canonical_form(): void
    {
        Livewire::test(Register::class)
            ->set('name', 'Customer')
            ->set('mobile_number', '12345')
            ->set('email', 'customer@example.com')
            ->set('password', 'SecretPass123!')
            ->set('password_confirmation', 'SecretPass123!')
            ->set('terms', true)
            ->call('register')
            ->assertHasErrors('mobile_number');

        Livewire::test(Register::class)
            ->set('name', 'Customer')
            ->set('mobile_number', '98450 11111')
            ->set('email', 'customer@example.com')
            ->set('password', 'SecretPass123!')
            ->set('password_confirmation', 'SecretPass123!')
            ->set('terms', true)
            ->call('register')
            ->assertHasNoErrors();

        $this->assertSame(self::CANONICAL, User::where('email', 'customer@example.com')->value('mobile_number'));
    }

    public function test_portal_registration_service_rejects_duplicates_in_any_format(): void
    {
        User::factory()->create(['mobile_number' => self::CANONICAL]);

        $this->expectException(ValidationException::class);

        app(CustomerPortalService::class)->registerFromStorefront([
            'name' => 'Dup',
            'email' => 'dup@example.com',
            'mobile_number' => '09845011111',
            'password' => 'SecretPass123!',
        ]);
    }

    public function test_admin_customer_create_rejects_duplicates_and_stores_canonical(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $service = app(CustomerManagementService::class);

        $created = $service->createCustomer($admin, $this->customerData('first@example.com', '+91 98450 11111'));
        $this->assertSame(self::CANONICAL, $created['profile']->user->mobile_number);

        foreach ($this->variantsOfTheSameNumber() as $index => $variant) {
            try {
                $service->createCustomer($admin, $this->customerData("again{$index}@example.com", $variant));
                $this->fail("Duplicate {$variant} was accepted.");
            } catch (ValidationException $exception) {
                $this->assertArrayHasKey('mobile_number', $exception->errors());
            }
        }

        $this->assertSame(1, CustomerProfile::query()->count());
    }

    public function test_admin_customer_edit_rejects_another_accounts_number_but_allows_own_number_in_any_format(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $service = app(CustomerManagementService::class);

        $first = $service->createCustomer($admin, $this->customerData('first@example.com', '9845011111'))['profile'];
        $second = $service->createCustomer($admin, $this->customerData('second@example.com', '9845022222'))['profile'];
        $second->user->forceFill(['mobile_verified_at' => now()])->save();

        try {
            $service->updateCustomer($admin, $second->fresh('user'), $this->customerData('second@example.com', '+91 98450 11111'));
            $this->fail('Taking another account\'s number must be rejected.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('mobile_number', $exception->errors());
        }

        $service->updateCustomer($admin, $second->fresh('user'), $this->customerData('second@example.com', '098450 22222'));

        $second = $second->fresh('user');
        $this->assertSame('+919845022222', $second->user->mobile_number);
        $this->assertNotNull($second->user->mobile_verified_at, 'Re-saving the same number in another format must not reset verification.');
        $this->assertSame(self::CANONICAL, $first->fresh('user')->user->mobile_number);
    }

    public function test_admin_staff_create_rejects_a_customers_number(): void
    {
        $actor = User::factory()->create(['account_status' => AccountStatus::Active]);
        $actor->assignRole(AdminRole::SuperAdmin->value);
        $customer = User::factory()->create(['mobile_number' => self::CANONICAL]);
        $customer->assignRole(CustomerRole::Customer->value);

        $this->expectException(ValidationException::class);

        app(StaffManagementService::class)->createStaff($actor, [
            'name' => 'New Staff',
            'email' => 'newstaff@example.com',
            'mobile_number' => '+91 98450 11111',
            'employee_code' => 'NB-MN-1',
            'designation' => 'Packer',
            'department' => 'Hub',
            'joining_date' => '',
            'role' => AdminRole::PackingStaff->value,
        ]);
    }

    public function test_password_login_and_otp_lookup_find_the_account_by_every_format(): void
    {
        $user = User::factory()->create(['mobile_number' => self::CANONICAL, 'password' => 'SecretPass123!']);
        $user->assignRole(CustomerRole::Customer->value);
        $service = app(PasswordLoginService::class);

        foreach ($this->variantsOfTheSameNumber() as $variant) {
            $this->assertSame($user->id, $service->findByIdentifier($variant)?->id, "Lookup failed for {$variant}.");
        }

        $this->assertNull($service->findByIdentifier('9845099999'));
        $this->assertNull($service->findByIdentifier('12345'));

        Livewire::test(Login::class)
            ->set('identifier', '098450 11111')
            ->set('password', 'SecretPass123!')
            ->call('login')
            ->assertHasNoErrors();
        $this->assertAuthenticatedAs($user);
    }

    public function test_mobile_directory_reports_taken_numbers_across_roles_and_ignores_the_owner(): void
    {
        $partner = User::factory()->create(['mobile_number' => self::CANONICAL]);
        $partner->assignRole(AdminRole::DeliveryPartner->value);
        $directory = app(UserMobileDirectory::class);

        foreach ($this->variantsOfTheSameNumber() as $variant) {
            $this->assertTrue($directory->isTaken($variant), $variant);
            $this->assertFalse($directory->isTaken($variant, $partner->id), $variant);
        }

        $this->assertFalse($directory->isTaken('9845077777'));
        $this->assertSame('+919845077777', $directory->assertAvailable('98450 77777'));
        $this->assertNull($directory->assertAvailableOrBlank('  '));
    }

    public function test_admin_customer_search_finds_a_customer_by_a_pasted_number_in_any_format(): void
    {
        $admin = $this->admin();
        $customer = User::factory()->create(['name' => 'Searchable Sundar', 'mobile_number' => self::CANONICAL]);
        $customer->assignRole(CustomerRole::Customer->value);
        CustomerProfile::create(['user_id' => $customer->id, 'customer_code' => 'NB-CUS-MN0002']);

        foreach (['9845011111', '+91 98450 11111', '09845011111'] as $term) {
            Livewire::actingAs($admin)
                ->test(CustomersIndex::class)
                ->set('search', $term)
                ->assertSee('Searchable Sundar');
        }
    }
}
