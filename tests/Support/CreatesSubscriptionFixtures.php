<?php

namespace Tests\Support;

use App\Enums\AccountStatus;
use App\Enums\AdminRole;
use App\Enums\DeliverySlot;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\PartnerAvailabilityStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPackStatus;
use App\Enums\UnitOfMeasure;
use App\Enums\VehicleType;
use App\Models\Area;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\LocalStoreDeliveryPartner;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use App\Models\SubscriptionPack;
use App\Models\SubscriptionPackItem;
use App\Models\SubscriptionSlot;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

trait CreatesSubscriptionFixtures
{
    protected function makeSubAdmin(string $role = AdminRole::SuperAdmin->value): User
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole($role);

        return $admin;
    }

    /**
     * @return array{city: City, area: Area, serviceArea: ServiceArea, store: LocalStore}
     */
    protected function makeGeoAndStore(string $suffix = ''): array
    {
        $tag = $suffix !== '' ? $suffix : strtoupper(Str::random(4));
        $city = City::query()->firstOrCreate(['name' => 'Bengaluru'], ['is_active' => true]);
        $area = Area::query()->firstOrCreate(['city_id' => $city->id, 'name' => 'Indiranagar'], ['is_active' => true]);
        $serviceArea = ServiceArea::query()->firstOrCreate(
            ['area_id' => $area->id, 'pincode' => '560038'],
            ['delivery_charge_paise' => 0, 'is_active' => true],
        );
        $store = LocalStore::query()->create([
            'store_code' => 'ST-'.$tag,
            'name' => 'Store '.$tag,
            'contact_person' => 'Lead',
            'mobile_number' => '+91'.fake()->numerify('9#########'),
            'email' => 'store-'.strtolower($tag).'@naati.test',
            'address' => 'Hub Rd',
            'city_id' => $city->id,
            'area_id' => $area->id,
            'is_active' => true,
        ]);
        $store->serviceAreas()->attach($serviceArea->id);

        return compact('city', 'area', 'serviceArea', 'store');
    }

    /**
     * @return array{user: User, profile: CustomerProfile, address: CustomerAddress}
     */
    protected function makeCustomerWithProfileAndAddress(ServiceArea $serviceArea, ?string $mobile = null, string $name = 'Gokul'): array
    {
        $phone = $mobile ?? '+91'.fake()->numerify('9#########');
        $user = User::factory()->create([
            'name' => $name,
            'mobile_number' => $phone,
            'account_status' => AccountStatus::Active,
        ]);
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => 'CUST-'.$user->id.'-'.Str::random(3),
        ]);
        $address = CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'service_area_id' => $serviceArea->id,
            'label' => 'Home',
            'recipient_name' => $name,
            'recipient_mobile' => $phone,
            'address_line_1' => '23 Main Rd',
            'address_line_2' => 'Apt 4B',
            'landmark' => 'Near Park',
            'city' => 'Bengaluru',
            'pincode' => $serviceArea->pincode,
            'is_active' => true,
            'is_default' => true,
        ]);

        return compact('user', 'profile', 'address');
    }

    protected function makeSubscriptionSlot(string $name = 'Morning', string $orderSlot = DeliverySlot::Morning->value): SubscriptionSlot
    {
        return SubscriptionSlot::query()->create([
            'name' => $name,
            'order_slot' => $orderSlot,
            'starts_at' => '06:00',
            'ends_at' => '08:00',
            'is_active' => true,
            'sort_order' => 1,
        ]);
    }

    protected function makeSubscriptionProduct(
        ?Category $category = null,
        string $name = 'Tomato',
        UnitOfMeasure $unit = UnitOfMeasure::Kilogram,
        int $sellingPricePaise = 4000,
        int $actualPricePaise = 5000,
        bool $isActive = true,
    ): Product {
        $cat = $category ?? Category::query()->firstOrCreate(
            ['slug' => 'veg-test'],
            ['name' => 'Vegetables', 'is_active' => true],
        );
        $slug = Str::slug($name).'-'.strtolower(Str::random(4));

        return Product::query()->create([
            'category_id' => $cat->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'SKU-'.strtoupper(Str::random(6)),
            'unit_quantity' => 1,
            'unit_of_measure' => $unit,
            'selling_price_paise' => $sellingPricePaise,
            'actual_price_paise' => $actualPricePaise,
            'is_active' => $isActive,
        ]);
    }

    protected function makeStoreInventoryForProduct(LocalStore $store, Product $product, string $onHand = '10.000', string $reserved = '0.000'): StoreInventory
    {
        return StoreInventory::query()->create([
            'local_store_id' => $store->id,
            'product_id' => $product->id,
            'quantity_on_hand' => $onHand,
            'reserved_quantity' => $reserved,
            'is_active' => true,
        ]);
    }

    protected function makeProductPackageForProduct(Product $product, string $quantity = '1.000', int $sellingPaise = 4000, int $actualPaise = 5000): ProductPackage
    {
        return ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => $quantity,
            'unit_of_measure' => $product->unit_of_measure,
            'selling_price_paise' => $sellingPaise,
            'actual_price_paise' => $actualPaise,
            'is_default' => true,
            'display_order' => 0,
        ]);
    }

    protected function makeDeliveryPartnerForStore(LocalStore $store, ServiceArea $serviceArea, string $name = 'Raju Rider'): DeliveryPartner
    {
        $user = User::factory()->create([
            'name' => $name,
            'account_status' => AccountStatus::Active,
        ]);
        $user->assignRole(AdminRole::DeliveryPartner->value);

        $partner = DeliveryPartner::query()->create([
            'user_id' => $user->id,
            'partner_code' => 'DP-'.strtoupper(Str::random(5)),
            'vehicle_type' => VehicleType::Motorcycle,
            'vehicle_registration_number' => 'KA01AB'.fake()->numerify('####'),
            'availability_status' => PartnerAvailabilityStatus::Available,
            'auto_assign_enabled' => true,
            'is_active' => true,
        ]);
        $partner->serviceAreas()->attach($serviceArea->id);

        LocalStoreDeliveryPartner::query()->create([
            'local_store_id' => $store->id,
            'delivery_partner_id' => $partner->id,
            'is_active' => true,
            'linked_at' => now(),
        ]);

        return $partner;
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    protected function makeSubscriptionOrder(
        CustomerProfile $profile,
        CustomerAddress $address,
        ServiceArea $serviceArea,
        ?LocalStore $store = null,
        array $overrides = [],
    ): Order {
        return Order::query()->create(array_merge([
            'order_code' => 'NB-SUB-'.strtoupper(Str::random(6)),
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $serviceArea->id,
            'assigned_store_id' => $store?->id,
            'delivery_address_snapshot' => [
                'label' => $address->label,
                'recipient_name' => $address->recipient_name,
                'phone' => $address->recipient_mobile,
                'address_line_1' => $address->address_line_1,
                'address_line_2' => $address->address_line_2,
                'landmark' => $address->landmark,
                'pincode' => $address->pincode,
                'area_name' => $serviceArea->area?->name,
                'city_name' => $serviceArea->area?->city?->name,
            ],
            'order_status' => OrderStatus::Confirmed,
            'payment_status' => OrderPaymentStatus::Paid,
            'reservation_status' => OrderReservationStatus::Unreserved,
            'delivery_status' => $store !== null ? OrderDeliveryStatus::StoreAssigned : OrderDeliveryStatus::Unassigned,
            'subtotal_paise' => 0,
            'discount_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => 0,
            'currency' => 'INR',
            'source_channel' => 'subscription',
            'is_subscription' => true,
            'placed_at' => now(),
        ], $overrides));
    }

    /**
     * @return array{sub: Subscription, delivery: SubscriptionDelivery, pack: SubscriptionPack}
     */
    protected function makeDuePackScenario(
        User $admin,
        User $customer,
        CustomerAddress $address,
        LocalStore $store,
        SubscriptionSlot $slot,
        Product $product,
        int $members = 2,
        float $qtyPerPerson = 0.5,
        string $packName = 'Morning Pack',
    ): array {
        $tomorrow = CarbonImmutable::now('Asia/Kolkata')->startOfDay()->addDay();
        $sub = Subscription::factory()->upcoming()->create([
            'user_id' => $customer->id,
            'customer_name' => $customer->name,
            'customer_phone' => $customer->mobile_number,
            'customer_address_id' => $address->id,
            'delivery_slot_id' => $slot->id,
            'local_store_id' => $store->id,
            'members' => $members,
            'plan_days' => 30,
            'start_date' => $tomorrow->toDateString(),
            'end_date' => $tomorrow->addDays(29)->toDateString(),
        ]);

        $delivery = SubscriptionDelivery::query()->create([
            'subscription_id' => $sub->id,
            'delivery_date' => $tomorrow->toDateString(),
            'local_store_id' => $store->id,
            'status' => SubscriptionDeliveryStatus::Scheduled,
        ]);

        $pack = SubscriptionPack::query()->create([
            'delivery_date' => $tomorrow->toDateString(),
            'active_delivery_date' => $tomorrow->toDateString(),
            'name' => $packName,
            'status' => SubscriptionPackStatus::Published,
            'created_by' => $admin->id,
        ]);

        SubscriptionPackItem::query()->create([
            'pack_id' => $pack->id,
            'product_id' => $product->id,
            'name_snapshot' => $product->name,
            'unit_snapshot' => $product->unit_of_measure?->value ?? 'kg',
            'quantity_per_person' => $qtyPerPerson,
            'unit_price_paise_snapshot' => $product->selling_price_paise,
            'mrp_paise_snapshot' => $product->actual_price_paise,
            'sort_order' => 0,
        ]);

        return compact('sub', 'delivery', 'pack');
    }
}
