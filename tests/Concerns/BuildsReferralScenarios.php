<?php

namespace Tests\Concerns;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentMethod;
use App\Enums\UnitOfMeasure;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\OrderDeliveryService;
use App\Services\OrderRefundService;
use App\Services\ReferralService;
use App\Services\ReferralSettings;
use App\Services\SystemSettingService;

/**
 * Referral test scenarios: staff, customers, referral settings and real sandbox orders that can be delivered and
 * refunded through the production services.
 */
trait BuildsReferralScenarios
{
    private const PRICE_PAISE = 100000;

    private User $superAdmin;

    private User $admin;

    private User $accountsStaff;

    private int $mobileCounter = 0;

    private function setUpReferralScenarios(): void
    {
        $this->superAdmin = $this->makeStaff(AdminRole::SuperAdmin);
        $this->admin = $this->makeStaff(AdminRole::Admin);
        $this->accountsStaff = $this->makeStaff(AdminRole::AccountsStaff);
        $this->setMinimumOrderValue(0);
    }

    private function configure(bool $enabled = true, int $referrer = 5000, int $friend = 0, int $min = 0, int $cap = 0): void
    {
        $values = [
            ReferralSettings::KEY_ENABLED => $enabled ? '1' : '0',
            ReferralSettings::KEY_REFERRER_REWARD_PAISE => (string) $referrer,
            ReferralSettings::KEY_REFERRED_REWARD_PAISE => (string) $friend,
            ReferralSettings::KEY_MIN_FIRST_ORDER_PAISE => (string) $min,
            ReferralSettings::KEY_MAX_REWARDS_PER_REFERRER => (string) $cap,
        ];

        foreach ($values as $key => $value) {
            SystemSetting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
    }

    /**
     * A referrer and a friend whose pending referral is already attached.
     *
     * @return array{0: User, 1: User, 2: CustomerProfile}
     */
    private function referredPair(string $code): array
    {
        [$referrer] = $this->makeCustomer($code.'-R');
        [$friend, $friendProfile] = $this->makeCustomer($code.'-F');
        $result = app(ReferralService::class)->attach($friend, app(ReferralService::class)->codeFor($referrer)->code);
        $this->assertTrue($result['ok'], $result['message']);

        return [$referrer, $friend, $friendProfile];
    }

    private function deliver(Order $order): void
    {
        $order->update(['delivery_status' => OrderDeliveryStatus::OutForDelivery]);
        app(OrderDeliveryService::class)->markDelivered($this->superAdmin, $order->fresh(), 'Handed over');
    }

    private function refundAndApprove(Order $order, int $amountPaise, string $key): OrderRefund
    {
        $refund = app(OrderRefundService::class)->requestRefund($this->admin, $order, $amountPaise, 'Refund', 'manual', $key);

        return app(OrderRefundService::class)->approveAndProcessRefund($this->accountsStaff, $refund);
    }

    private function placeOrder(User $user, CustomerProfile $profile, string $key): Order
    {
        $address = CustomerAddress::query()->where('customer_profile_id', $profile->id)->first()
            ?? $this->makeAddress($profile, $this->makeServiceArea());
        [$product, $package] = $this->product();
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        return app(CheckoutPaymentAttemptService::class)->initiateAndCompleteSandbox($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => DeliverySlot::Morning->value,
            'payment_method' => OrderPaymentMethod::Upi->value,
            'idempotency_key' => $key,
            'use_wallet' => false,
        ]);
    }

    private function setMinimumOrderValue(int $paise): void
    {
        SystemSetting::query()->updateOrCreate(['key' => SystemSettingService::KEY_MINIMUM_ORDER_VALUE_PAISE], ['value' => (string) $paise]);
    }

    private function makeStaff(AdminRole $role): User
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole($role->value);

        return $user;
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code, ?string $mobile = null): array
    {
        $this->mobileCounter++;
        $user = User::factory()->create([
            'account_status' => AccountStatus::Active,
            'mobile_number' => $mobile ?? '+9190000'.str_pad((string) $this->mobileCounter, 5, '0', STR_PAD_LEFT),
        ]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::query()->create(['user_id' => $user->id, 'customer_code' => $code]);
        $user->setRelation('customerProfile', $profile);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function product(): array
    {
        $existing = Product::query()->where('slug', 'referral-tomato')->first();
        if ($existing !== null) {
            return [$existing, $existing->packages()->firstOrFail()];
        }

        $category = Category::query()->firstOrCreate(['slug' => 'referral-greens'], ['name' => 'Greens', 'is_active' => true]);
        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => 'Referral Tomato',
            'slug' => 'referral-tomato',
            'sku' => 'RF-TOMATO',
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => self::PRICE_PAISE + 1000,
            'selling_price_paise' => self::PRICE_PAISE,
            'is_active' => true,
            'short_description' => 'Referral Tomato',
        ]);
        $package = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => self::PRICE_PAISE,
            'actual_price_paise' => self::PRICE_PAISE + 1000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Referral Hub Area'], ['is_active' => true]);
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'Referral Hub'],
            [
                'store_code' => 'RFL01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500888',
                'email' => 'referral@naatibasket.test',
                'address' => 'Test Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );
        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => '500.000', 'reserved_quantity' => '0.000', 'is_active' => true],
        );

        return [$product, $package];
    }

    private function makeServiceArea(): ServiceArea
    {
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true]);
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Referral Checkout Area'], ['is_active' => true]);
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->firstOrCreate(
            ['area_id' => $area->id, 'pincode' => '560599'],
            ['delivery_charge_paise' => 0, 'is_active' => true],
        )->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Referral Customer',
            'recipient_mobile' => '+919876540099',
            'address_line_1' => '99 Referral Lane',
            'city_id' => $serviceArea->area->city_id,
            'area_id' => $serviceArea->area_id,
            'service_area_id' => $serviceArea->id,
            'city' => $serviceArea->area->city->name,
            'area' => $serviceArea->area->name,
            'pincode' => $serviceArea->pincode,
            'is_default' => true,
            'is_active' => true,
        ]);
    }
}
