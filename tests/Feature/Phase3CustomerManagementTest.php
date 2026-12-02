<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\ContactChannel;
use App\Enums\CustomerNoteCategory;
use App\Enums\CustomerRole;
use App\Enums\CustomerType;
use App\Enums\RegistrationSource;
use App\Livewire\Admin\Customers\AddressesIndex;
use App\Livewire\Admin\Customers\Form as CustomerForm;
use App\Livewire\Admin\Customers\Index as CustomersIndex;
use App\Livewire\Admin\Customers\Show as CustomerShow;
use App\Models\Area;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\ServiceArea;
use App\Models\User;
use App\Notifications\CustomerAccountActivationNotification;
use App\Services\CustomerAddressService;
use App\Services\CustomerManagementService;
use App\Services\CustomerNoteService;
use App\Services\CustomerPortalService;
use Database\Seeders\RoleSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class Phase3CustomerManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
    }

    public function test_customer_role_has_zero_permissions_and_is_blocked_from_all_admin_routes(): void
    {
        $customerRole = Role::findByName(CustomerRole::Customer->value, 'web');
        $this->assertCount(0, $customerRole->permissions);

        $profile = app(CustomerPortalService::class)->registerFromStorefront([
            'name' => 'Storefront Customer',
            'email' => 'buyer@naatibasket.com',
            'mobile_number' => '+919845000001',
            'password' => 'BuyerPass#2026',
        ]);

        $customerUser = $profile->user;
        $this->assertTrue($customerUser->isCustomer());
        $this->assertSame('NB-CUS-000001', $profile->customer_code);

        // Customers are blocked from every /admin/* route
        $this->actingAs($customerUser)->get(route('admin.dashboard'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.profile'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.customers.index'))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.customers.show', $profile))->assertForbidden();
        $this->actingAs($customerUser)->get(route('admin.staff.index'))->assertForbidden();
    }

    public function test_admin_can_create_customer_generate_sequential_code_and_reject_duplicates(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $serviceArea = $this->createServiceableLocation('Shivamogga', 'Vidyanagar', '577201');

        Livewire::actingAs($admin)
            ->test(CustomerForm::class)
            ->set('name', 'Ravi Kumar')
            ->set('email', 'ravi@example.com')
            ->set('mobile_number', '+919845012345')
            ->set('customer_type', CustomerType::Retail->value)
            ->set('registration_source', RegistrationSource::Admin->value)
            ->set('preferred_contact_method', ContactChannel::Whatsapp->value)
            ->set('account_status', AccountStatus::PendingActivation->value)
            ->set('addInitialAddress', true)
            ->set('address_type', AddressType::Home->value)
            ->set('address_label', 'Home')
            ->set('recipient_name', 'Ravi Kumar')
            ->set('recipient_mobile', '+919845012345')
            ->set('address_line_1', '14, 2nd Cross, Vidyanagar')
            ->set('address_city_id', $serviceArea->area->city_id)
            ->set('address_area_id', $serviceArea->area_id)
            ->set('address_service_area_id', $serviceArea->id)
            ->call('save')
            ->assertRedirect(route('admin.customers.index'));

        $customerUser = User::where('email', 'ravi@example.com')->firstOrFail();
        $profile = $customerUser->customerProfile;

        $this->assertNotNull($profile);
        $this->assertSame(sprintf('NB-CUS-%06d', $profile->id), $profile->customer_code);
        $this->assertTrue($customerUser->hasRole(CustomerRole::Customer->value));
        $this->assertCount(1, $profile->addresses);
        $this->assertTrue($profile->addresses->first()->is_default);
        $this->assertNotNull($profile->preference);

        Notification::assertSentTo($customerUser, CustomerAccountActivationNotification::class);

        // Log out admin before simulating customer clicking their password setup link
        auth()->logout();

        // Complete password setup link -> transitions PendingActivation to Active
        $token = Password::createToken($customerUser);
        $this->post(route('password.update'), [
            'token' => $token,
            'email' => 'ravi@example.com',
            'password' => 'CustomerPass#2026',
            'password_confirmation' => 'CustomerPass#2026',
        ])->assertRedirect(route('login'));

        $this->assertSame(AccountStatus::Active, $customerUser->fresh()->account_status);

        // Duplicate email and mobile rejected
        Livewire::actingAs($admin)
            ->test(CustomerForm::class)
            ->set('name', 'Duplicate Person')
            ->set('email', 'ravi@example.com')
            ->set('mobile_number', '+919845012345')
            ->call('save')
            ->assertHasErrors(['email', 'mobile_number']);

        // Second customer gets sequential next PK code (InnoDB AUTO_INCREMENT persists across rolled-back test transactions)
        $second = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Ananya S',
            'email' => 'ananya@example.com',
            'mobile_number' => '+919741088201',
            'account_status' => AccountStatus::Active->value,
        ]);

        $this->assertSame($profile->id + 1, $second['profile']->id);
        $this->assertSame(sprintf('NB-CUS-%06d', $profile->id + 1), $second['profile']->customer_code);
    }

    public function test_multiple_addresses_and_single_default_address_invariant_work(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $created = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Suresh Patel',
            'email' => 'suresh@example.com',
            'mobile_number' => '+918088245512',
            'account_status' => AccountStatus::Active->value,
        ]);

        $profile = $created['profile'];
        $addressService = app(CustomerAddressService::class);

        $addr1 = $addressService->addAddress($admin, $profile, [
            'address_type' => AddressType::Home->value,
            'recipient_name' => 'Suresh Patel',
            'recipient_mobile' => '+918088245512',
            'address_line_1' => '100 Main Road',
            'city' => 'Shivamogga',
            'pincode' => '577201',
        ]);

        $addr2 = $addressService->addAddress($admin, $profile, [
            'address_type' => AddressType::Work->value,
            'address_label' => 'Office',
            'recipient_name' => 'Suresh Patel',
            'recipient_mobile' => '+918088245512',
            'address_line_1' => 'Tech Park Block B',
            'city' => 'Shivamogga',
            'pincode' => '577204',
            'is_default' => true,
        ]);

        $this->assertFalse($addr1->fresh()->is_default);
        $this->assertTrue($addr2->fresh()->is_default);
        $this->assertSame(1, CustomerAddress::where('customer_profile_id', $profile->id)->where('is_default', true)->count());

        // Deleting default promotes remaining active address cleanly
        $addressService->deleteAddress($admin, $addr2);

        $this->assertSoftDeleted('customer_addresses', ['id' => $addr2->id]);
        $this->assertTrue($addr1->fresh()->is_default);
    }

    public function test_customer_cannot_access_or_modify_another_customers_address_or_profile(): void
    {
        $portal = app(CustomerPortalService::class);

        $custA = $portal->registerFromStorefront([
            'name' => 'Customer A',
            'email' => 'custa@example.com',
            'mobile_number' => '+919900000001',
            'password' => 'PassA#2026',
        ]);

        $custB = $portal->registerFromStorefront([
            'name' => 'Customer B',
            'email' => 'custb@example.com',
            'mobile_number' => '+919900000002',
            'password' => 'PassB#2026',
        ]);

        $addressB = $portal->addOwnAddress($custB->user, [
            'address_type' => AddressType::Home->value,
            'recipient_name' => 'Customer B',
            'recipient_mobile' => '+919900000002',
            'address_line_1' => '45 Lake View',
            'city' => 'Shivamogga',
            'pincode' => '577201',
        ]);

        $this->assertTrue(Gate::forUser($custB->user)->allows('update', $addressB));
        $this->assertFalse(Gate::forUser($custA->user)->allows('update', $addressB));
        $this->assertFalse(Gate::forUser($custA->user)->allows('view', $custB));

        $this->expectException(AuthorizationException::class);
        $portal->updateOwnAddress($custA->user, $addressB, [
            'recipient_name' => 'Hijacked',
            'recipient_mobile' => '+919900000001',
            'address_line_1' => 'Evil St',
            'city' => 'Shivamogga',
            'pincode' => '577201',
        ]);
    }

    public function test_internal_notes_are_recorded_with_author_and_hidden_from_customers(): void
    {
        $support = User::factory()->create(['account_status' => AccountStatus::Active]);
        $support->assignRole(AdminRole::SupportStaff->value);

        $customerProfile = app(CustomerPortalService::class)->registerFromStorefront([
            'name' => 'Priya Hegde',
            'email' => 'priya.hegde@example.com',
            'mobile_number' => '+919448100344',
            'password' => 'Customer#2026',
        ]);

        Livewire::actingAs($support)
            ->test(CustomerShow::class, ['customer' => $customerProfile])
            ->call('setTab', 'notes')
            ->set('note_category', CustomerNoteCategory::AddressVerification->value)
            ->set('note_body', 'Verified gate landmark via outbound call.')
            ->call('addNote');

        $this->assertDatabaseHas('customer_notes', [
            'customer_profile_id' => $customerProfile->id,
            'created_by' => $support->id,
            'visibility' => 'internal',
        ]);

        // Customers can never view or create internal notes and portal payload never exposes notes
        $this->assertFalse(Gate::forUser($customerProfile->user)->allows('viewNotes', $customerProfile));
        $this->assertFalse(Gate::forUser($customerProfile->user)->allows('createNotes', $customerProfile));

        $payload = app(CustomerPortalService::class)->getCustomerProfilePayload($customerProfile->user);
        $this->assertArrayNotHasKey('notes', $payload);
        $this->assertArrayNotHasKey('audit_logs', $payload);

        $this->expectException(AuthorizationException::class);
        app(CustomerNoteService::class)->createNote($customerProfile->user, $customerProfile, [
            'note' => 'Customer trying to inject note',
        ]);
    }

    public function test_preferences_separate_operational_updates_and_marketing_consent(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Meera Nair',
            'email' => 'meera@example.com',
            'mobile_number' => '+919880011223',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        $this->assertFalse($profile->preference->marketing_whatsapp_consent);
        $this->assertNull($profile->preference->marketing_consent_updated_at);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('setTab', 'preferences')
            ->set('pref_channel', ContactChannel::Email->value)
            ->set('pref_marketing_whatsapp', true)
            ->set('pref_delivery_instructions', 'Call on arrival')
            ->call('savePreferences');

        $freshPref = $profile->preference->fresh();
        $this->assertSame(ContactChannel::Email, $freshPref->preferred_channel);
        $this->assertTrue($freshPref->marketing_whatsapp_consent);
        $this->assertNotNull($freshPref->marketing_consent_updated_at);
    }

    public function test_role_permissions_and_lifecycle_blocking_are_enforced(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $support = User::factory()->create(['account_status' => AccountStatus::Active]);
        $support->assignRole(AdminRole::SupportStaff->value);

        $packing = User::factory()->create(['account_status' => AccountStatus::Active]);
        $packing->assignRole(AdminRole::PackingStaff->value);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Lifecycle Test',
            'email' => 'lifecycle@example.com',
            'mobile_number' => '+919911223344',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        // Packing staff blocked from customer routes & directory
        $this->actingAs($packing)->get(route('admin.customers.index'))->assertForbidden();
        $this->actingAs($packing)->get(route('admin.customer-addresses.index'))->assertForbidden();

        // Support staff can view directory & details, but cannot create or suspend customers
        $this->actingAs($support)->get(route('admin.customers.index'))->assertOk();
        $this->actingAs($support)->get(route('admin.customers.create'))->assertForbidden();

        // Suspend customer -> cannot authenticate
        app(CustomerManagementService::class)->changeStatus($admin, $profile, AccountStatus::Suspended, 'Fraud review');
        $this->assertSame(AccountStatus::Suspended, $profile->user->fresh()->account_status);
        $this->assertFalse($profile->user->fresh()->canAuthenticate());

        $this->assertDatabaseHas('admin_audit_logs', [
            'action' => 'customer.suspended',
            'subject_id' => $profile->id,
            'reason' => 'Fraud review',
        ]);

        // Directory and address directory render for Admin
        Livewire::actingAs($admin)->test(CustomersIndex::class)->assertSee($profile->customer_code);
        Livewire::actingAs($admin)->test(AddressesIndex::class)->assertOk();
    }

    public function test_restrictive_foreign_key_prevents_hard_deleting_user_with_customer_profile(): void
    {
        $profile = app(CustomerPortalService::class)->registerFromStorefront([
            'name' => 'Protected User',
            'email' => 'protected@example.com',
            'mobile_number' => '+919777777777',
            'password' => 'StrongPass#2026',
        ]);

        $this->expectException(QueryException::class);
        $profile->user->delete();
    }

    public function test_add_address_livewire_workflow_opens_closes_and_refreshes_first_and_second_addresses(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Aarav Rao',
            'email' => 'aarav.address@example.com',
            'mobile_number' => '+919845098450',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        $sa1 = $this->createServiceableLocation('Bengaluru', 'Indiranagar', '560038');
        $sa2 = $this->createServiceableLocation('Bengaluru', 'MG Road', '560001');
        $sa3 = $this->createServiceableLocation('Bengaluru', 'Jayanagar', '560011');

        // 1st address added via CustomerShow Livewire modal -> auto-becomes default
        $component = Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->assertSee('Addresses (0)')
            ->call('openAddAddressModal')
            ->assertDispatched('open-modal', name: 'customer-address-modal')
            ->assertSet('addr_recipient_name', 'Aarav Rao')
            ->assertSet('addr_recipient_mobile', '+919845098450')
            ->set('addr_type', AddressType::Home->value)
            ->set('addr_label', 'Primary Home')
            ->set('addr_line_1', '14, 1st Cross, Indiranagar')
            ->set('addr_city_id', $sa1->area->city_id)
            ->set('addr_area_id', $sa1->area_id)
            ->set('addr_service_area_id', $sa1->id)
            ->set('addr_is_default', false)
            ->call('saveAddress')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal', name: 'customer-address-modal')
            ->assertDispatched('naati-toast')
            ->assertSee('Addresses (1)')
            ->assertSee('Primary Home');

        $firstAddress = CustomerAddress::where('customer_profile_id', $profile->id)->firstOrFail();
        $this->assertTrue($firstAddress->is_default);
        $this->assertSame($sa1->id, $firstAddress->service_area_id);

        // 2nd address added (is_default = false) -> preserves existing default, refreshes list & count
        $component
            ->call('openAddAddressModal')
            ->assertDispatched('open-modal', name: 'customer-address-modal')
            ->set('addr_type', AddressType::Work->value)
            ->set('addr_label', 'Office Studio')
            ->set('addr_line_1', '220, MG Road')
            ->set('addr_city_id', $sa2->area->city_id)
            ->set('addr_area_id', $sa2->area_id)
            ->set('addr_service_area_id', $sa2->id)
            ->set('addr_is_default', false)
            ->call('saveAddress')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal', name: 'customer-address-modal')
            ->assertSee('Addresses (2)')
            ->call('setTab', 'addresses')
            ->assertSee('Primary Home')
            ->assertSee('Office Studio');

        $secondAddress = CustomerAddress::where('customer_profile_id', $profile->id)
            ->where('id', '!=', $firstAddress->id)
            ->firstOrFail();

        $this->assertTrue($firstAddress->fresh()->is_default);
        $this->assertFalse($secondAddress->is_default);

        // 3rd address added with is_default = true -> unsets old default & updates Overview default card
        $component
            ->call('setTab', 'overview')
            ->call('openAddAddressModal')
            ->set('addr_type', AddressType::Other->value)
            ->set('addr_label', 'Parents Villa')
            ->set('addr_line_1', '88, Jayanagar 4th Block')
            ->set('addr_city_id', $sa3->area->city_id)
            ->set('addr_area_id', $sa3->area_id)
            ->set('addr_service_area_id', $sa3->id)
            ->set('addr_is_default', true)
            ->call('saveAddress')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal', name: 'customer-address-modal')
            ->assertSee('Addresses (3)')
            ->assertSee('Parents Villa');

        $this->assertFalse($firstAddress->fresh()->is_default);
        $this->assertFalse($secondAddress->fresh()->is_default);
        $this->assertSame(
            1,
            CustomerAddress::where('customer_profile_id', $profile->id)->where('is_default', true)->count(),
        );
    }

    public function test_add_address_validation_rejects_invalid_pincode_and_missing_required_fields(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $sa = $this->createServiceableLocation('Bengaluru', 'Koramangala', '560034');

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Validation User',
            'email' => 'val.addr@example.com',
            'mobile_number' => '+919845011111',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openAddAddressModal')
            ->set('addr_line_1', '45 Test Street')
            ->set('addr_city_id', $sa->area->city_id)
            ->set('addr_area_id', $sa->area_id)
            ->set('addr_service_area_id', 999999)
            ->call('saveAddress')
            ->assertHasErrors(['addr_service_area_id'])
            ->assertNotDispatched('close-modal');

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openAddAddressModal')
            ->set('addr_recipient_name', '')
            ->set('addr_recipient_mobile', '')
            ->set('addr_line_1', '')
            ->set('addr_city_id', null)
            ->set('addr_area_id', null)
            ->set('addr_service_area_id', null)
            ->call('saveAddress')
            ->assertHasErrors([
                'addr_recipient_name',
                'addr_recipient_mobile',
                'addr_line_1',
                'addr_city_id',
                'addr_area_id',
                'addr_service_area_id',
            ])
            ->assertNotDispatched('close-modal');

        $this->assertSame(0, CustomerAddress::where('customer_profile_id', $profile->id)->count());
    }

    public function test_unauthorized_staff_cannot_add_address_and_cross_customer_edit_is_isolated(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $accounts = User::factory()->create(['account_status' => AccountStatus::Active]);
        $accounts->assignRole(AdminRole::AccountsStaff->value);

        $readOnlyViewerRole = Role::create(['name' => 'Customer Auditor', 'guard_name' => 'web']);
        $readOnlyViewerRole->givePermissionTo(['dashboard.view', 'customers.view']);

        $viewer = User::factory()->create(['account_status' => AccountStatus::Active]);
        $viewer->assignRole($readOnlyViewerRole);

        $customerA = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Customer A',
            'email' => 'cust.a@example.com',
            'mobile_number' => '+919845022221',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        $customerB = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Customer B',
            'email' => 'cust.b@example.com',
            'mobile_number' => '+919845022222',
            'account_status' => AccountStatus::Active->value,
        ])['profile'];

        $addressB = app(CustomerAddressService::class)->addAddress($admin, $customerB, [
            'recipient_name' => 'Customer B',
            'recipient_mobile' => '+919845022222',
            'address_line_1' => 'B Road 9',
            'city' => 'Mysuru',
            'pincode' => '570001',
        ]);

        // AccountsStaff lacks customers.view and is blocked from CustomerShow entirely
        Livewire::actingAs($accounts)
            ->test(CustomerShow::class, ['customer' => $customerA])
            ->assertForbidden();

        // Read-only viewer can view CustomerShow, cannot call openAddAddressModal or saveAddress
        Livewire::actingAs($viewer)
            ->test(CustomerShow::class, ['customer' => $customerA])
            ->assertDontSee('Add Address')
            ->call('openAddAddressModal')
            ->assertForbidden();

        $sa = $this->createServiceableLocation('Bengaluru', 'Indiranagar', '560038');

        Livewire::actingAs($viewer)
            ->test(CustomerShow::class, ['customer' => $customerA])
            ->set('addr_recipient_name', 'Blocked')
            ->set('addr_recipient_mobile', '+919845022221')
            ->set('addr_line_1', 'Unauthorized Lane')
            ->set('addr_city_id', $sa->area->city_id)
            ->set('addr_area_id', $sa->area_id)
            ->set('addr_service_area_id', $sa->id)
            ->call('saveAddress')
            ->assertForbidden();

        $this->assertSame(0, CustomerAddress::where('customer_profile_id', $customerA->id)->count());

        // Cross-customer isolation: CustomerShow for Customer A cannot open Customer B's address
        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $customerA])
            ->call('openEditAddressModal', $addressB->id)
            ->assertNotFound();

        $this->assertSame('Mysuru', $addressB->fresh()->city);
    }

    public function test_customer_creation_saves_all_initial_address_fields_and_displays_them_on_overview_and_addresses_tab(): void
    {
        Notification::fake();

        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $serviceArea = $this->createServiceableLocation('Shivamogga', 'Gopala', '577205');

        Livewire::actingAs($admin)
            ->test(CustomerForm::class)
            ->set('name', 'Kiran Hegde')
            ->set('email', 'kiran.initial@example.com')
            ->set('mobile_number', '+919845099887')
            ->set('addInitialAddress', true)
            ->assertSet('recipient_name', 'Kiran Hegde')
            ->assertSet('recipient_mobile', '+919845099887')
            ->set('address_type', AddressType::Work->value)
            ->set('address_label', 'Studio Office')
            ->set('address_alternate_mobile', '+919845099888')
            ->set('address_city_id', $serviceArea->area->city_id)
            ->set('address_area_id', $serviceArea->area_id)
            ->set('address_service_area_id', $serviceArea->id)
            ->set('address_line_1', '21, 3rd Main Road')
            ->set('address_line_2', '2nd Floor, Green Plaza')
            ->set('landmark', 'Near Gandhi Park')
            ->set('delivery_instructions', 'Ring office bell twice')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.customers.index'));

        $customerUser = User::where('email', 'kiran.initial@example.com')->firstOrFail();
        $profile = $customerUser->customerProfile()->with('addresses')->firstOrFail();

        $this->assertCount(1, $profile->addresses);
        $address = $profile->addresses->first();

        $this->assertSame(AddressType::Work, $address->address_type);
        $this->assertSame('Studio Office', $address->address_label);
        $this->assertSame('Kiran Hegde', $address->recipient_name);
        $this->assertSame('+919845099887', $address->recipient_mobile);
        $this->assertSame('+919845099888', $address->alternate_mobile);
        $this->assertSame('21, 3rd Main Road', $address->address_line_1);
        $this->assertSame('2nd Floor, Green Plaza', $address->address_line_2);
        $this->assertSame('Near Gandhi Park', $address->landmark);
        $this->assertSame($serviceArea->area->city_id, $address->city_id);
        $this->assertSame($serviceArea->area_id, $address->area_id);
        $this->assertNull($address->pincode_id);
        $this->assertSame($serviceArea->id, $address->service_area_id);
        $this->assertSame('Shivamogga', $address->city);
        $this->assertSame('Gopala', $address->area);
        $this->assertSame('577205', $address->pincode);
        $this->assertSame('Ring office bell twice', $address->delivery_instructions);
        $this->assertTrue($address->is_default);
        $this->assertTrue($address->is_active);

        Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->assertSee('Addresses (1)')
            ->assertSee('Studio Office')
            ->assertSee('Edit Default')
            ->assertSee('577205')
            ->call('setTab', 'addresses')
            ->assertSee('Studio Office')
            ->assertSee('+919845099888')
            ->assertSee('21, 3rd Main Road')
            ->assertSee('Near Gandhi Park')
            ->assertSee('Ring office bell twice');
    }

    public function test_edit_address_prepopulates_all_fields_updates_without_duplication_and_keeps_add_address_clean(): void
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::Admin->value);

        $saMalappuram = $this->createServiceableLocation('Malappuram', 'Up Hill', '676505');
        $saManjeri = $this->createServiceableLocation('Manjeri', 'Town', '676121');
        $saKozhikode = $this->createServiceableLocation('Kozhikode', 'Station', '673001');

        $profile = app(CustomerManagementService::class)->createCustomer($admin, [
            'name' => 'Divya Menon',
            'email' => 'divya.edit@example.com',
            'mobile_number' => '+919448001122',
            'account_status' => AccountStatus::Active->value,
        ], [
            'address_type' => AddressType::Home->value,
            'address_label' => 'Home Villa',
            'recipient_name' => 'Divya Menon',
            'recipient_mobile' => '+919448001122',
            'alternate_mobile' => '+919448001133',
            'address_line_1' => '12 Coconut Grove',
            'address_line_2' => 'East Wing',
            'landmark' => 'Opp Temple Gate',
            'city_id' => $saMalappuram->area->city_id,
            'area_id' => $saMalappuram->area_id,
            'service_area_id' => $saMalappuram->id,
            'delivery_instructions' => 'Leave at porch',
        ])['profile'];

        $address = $profile->addresses->firstOrFail();

        $secondary = app(CustomerAddressService::class)->addAddress($admin, $profile, [
            'address_type' => AddressType::Work->value,
            'address_label' => 'Clinic',
            'recipient_name' => 'Divya Menon',
            'recipient_mobile' => '+919448001122',
            'address_line_1' => '90 Station Road',
            'city_id' => $saKozhikode->area->city_id,
            'area_id' => $saKozhikode->area_id,
            'service_area_id' => $saKozhikode->id,
            'is_default' => false,
        ]);

        // Edit existing address -> every saved field & cascading ID prepopulates cleanly
        $component = Livewire::actingAs($admin)
            ->test(CustomerShow::class, ['customer' => $profile])
            ->call('openEditAddressModal', $address->id)
            ->assertDispatched('open-modal', name: 'customer-address-modal')
            ->assertSet('editingAddressId', $address->id)
            ->assertSet('addr_type', AddressType::Home->value)
            ->assertSet('addr_label', 'Home Villa')
            ->assertSet('addr_recipient_name', 'Divya Menon')
            ->assertSet('addr_recipient_mobile', '+919448001122')
            ->assertSet('addr_alternate_mobile', '+919448001133')
            ->assertSet('addr_line_1', '12 Coconut Grove')
            ->assertSet('addr_line_2', 'East Wing')
            ->assertSet('addr_landmark', 'Opp Temple Gate')
            ->assertSet('addr_city_id', $saMalappuram->area->city_id)
            ->assertSet('addr_area_id', $saMalappuram->area_id)
            ->assertSet('addr_service_area_id', $saMalappuram->id)
            ->assertSet('addr_delivery_instructions', 'Leave at porch')
            ->assertSet('addr_is_default', true)
            ->assertSet('addr_is_active', true)
            ->set('addr_landmark', 'Near Clock Tower')
            ->set('addr_city_id', $saManjeri->area->city_id)
            ->set('addr_area_id', $saManjeri->area_id)
            ->set('addr_service_area_id', $saManjeri->id)
            ->call('saveAddress')
            ->assertHasNoErrors()
            ->assertDispatched('close-modal', name: 'customer-address-modal')
            ->assertSee('Addresses (2)')
            ->assertSee('Manjeri');

        // Updates existing record without creating a duplicate and preserves default status
        $this->assertSame(2, CustomerAddress::where('customer_profile_id', $profile->id)->count());
        $freshAddress = $address->fresh();
        $this->assertSame('Near Clock Tower', $freshAddress->landmark);
        $this->assertSame('Manjeri', $freshAddress->city);
        $this->assertSame($saManjeri->id, $freshAddress->service_area_id);
        $this->assertTrue($freshAddress->is_default);
        $this->assertFalse($secondary->fresh()->is_default);

        // Subsequent Add Address opens a clean empty address form (does not copy edited address)
        $component
            ->call('openAddAddressModal')
            ->assertDispatched('open-modal', name: 'customer-address-modal')
            ->assertSet('editingAddressId', null)
            ->assertSet('addr_recipient_name', 'Divya Menon')
            ->assertSet('addr_recipient_mobile', '+919448001122')
            ->assertSet('addr_city_id', null)
            ->assertSet('addr_area_id', null)
            ->assertSet('addr_service_area_id', null)
            ->assertSet('addr_line_1', '')
            ->assertSet('addr_landmark', '')
            ->assertSet('addr_is_default', false);

        // Deactivating current default via Edit Address promotes remaining active address
        $component
            ->call('openEditAddressModal', $address->id)
            ->set('addr_is_active', false)
            ->call('saveAddress')
            ->assertHasNoErrors();

        $this->assertFalse($address->fresh()->is_active);
        $this->assertFalse($address->fresh()->is_default);
        $this->assertTrue($secondary->fresh()->is_default);
    }

    private function createServiceableLocation(string $cityName, string $areaName, string $pincode): ServiceArea
    {
        $city = City::firstOrCreate(['name' => $cityName], ['is_active' => true]);
        $area = Area::firstOrCreate(['city_id' => $city->id, 'name' => $areaName], ['is_active' => true]);

        return ServiceArea::firstOrCreate(
            ['area_id' => $area->id, 'pincode' => $pincode],
            ['delivery_charge_paise' => 1000, 'daily_capacity' => null, 'is_active' => true],
        );
    }
}
