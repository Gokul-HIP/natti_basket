<?php

namespace Tests\Feature;

use App\Enums\AccountStatus;
use App\Enums\AddressType;
use App\Enums\AdminRole;
use App\Enums\CustomerRole;
use App\Enums\InventoryReservationStatus;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentMethod;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\UnitOfMeasure;
use App\Livewire\Admin\Orders\Show as AdminOrderShow;
use App\Livewire\Storefront\Checkout;
use App\Models\Area;
use App\Models\CartItem;
use App\Models\Category;
use App\Models\City;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\InventoryReservation;
use App\Models\Invoice;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ProductPackage;
use App\Models\ServiceArea;
use App\Models\StoreInventory;
use App\Models\User;
use App\Services\CartService;
use App\Services\InventoryService;
use App\Services\InvoiceService;
use App\Services\OrderDeliveryService;
use App\Services\OrderFulfillmentService;
use App\Services\OrderPaymentService;
use App\Services\StorefrontCartCommitmentService;
use App\Services\StorefrontCheckoutService;
use App\Support\QuantityScale;
use Database\Seeders\RoleSeeder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class S5StorefrontFulfillmentTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleSeeder::class);
        $this->travelTo(Carbon::parse('2026-12-15 10:00:00', 'Asia/Kolkata'));
    }

    public function test_storefront_reservation_merges_package_basket_and_gift_milli_and_clears_only_committed_rows(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-1');
        [$product, $package] = $this->makeProduct('Beans', 's5-beans', 50000, '0.500');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 2);

        $order = app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => 'morning',
            'delivery_instructions' => 'Leave at the gate',
            'idempotency_key' => 'place-merge-1',
        ]);

        $packageLine = $order->items()->where('line_type', OrderItemLineType::ProductPackage->value)->firstOrFail();
        $this->assertSame(500, (int) $packageLine->package_quantity_milli_snapshot);

        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::WeeklyBasket,
            'product_name_snapshot' => 'Week Basket',
            'unit_price_paise' => 0,
            'quantity' => '1.000',
            'line_subtotal_paise' => 0,
            'components_snapshot' => [[
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => 2,
                'package_quantity_milli' => 500,
            ]],
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::FreeGift,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'product_name_snapshot' => 'Gift Beans',
            'package_label_snapshot' => '0.5 kg',
            'package_quantity_milli_snapshot' => 500,
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 0,
            'quantity' => '1.000',
            'line_subtotal_paise' => 0,
        ]);

        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $store = $this->assignHub($order);

        app(OrderPaymentService::class)->processOwnedCheckoutPayment(
            $user,
            $order->fresh(),
            OrderPaymentMethod::Upi,
            'pay-merge-1',
        );

        $order->refresh();
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Confirmed, $order->order_status);
        $this->assertSame('Leave at the gate', $order->delivery_instructions);
        $this->assertNull($order->delivery_instructions_snapshot);

        $order->update(['admin_notes' => 'Kitchen note for the store']);
        $this->assertSame('Leave at the gate', $order->fresh()->delivery_instructions);

        $reservations = $this->activeReservations($order);
        $this->assertCount(1, $reservations);
        $this->assertSame(2500, QuantityScale::fromDb((string) $reservations->first()->quantity));
        $this->assertSame(2500, $this->reservedMilli($store, $product));

        app(InventoryService::class)->reserveStorefrontOrder($user, $order->fresh(), $store, 'repeat');
        $this->assertSame(2500, $this->reservedMilli($store, $product));
        $this->assertCount(1, $this->activeReservations($order));

        $this->assertSame(0, CartItem::query()->where('committed_order_id', $order->id)->count());
        $twin = CartItem::query()->whereNull('committed_order_id')->first();
        $this->assertNotNull($twin);
        $this->assertSame(1, (int) $twin->quantity);

        app(StorefrontCartCommitmentService::class)->clearCommittedSources($order->fresh());
        $this->assertSame(0, CartItem::query()->where('committed_order_id', $order->id)->count());
        $this->assertSame(1, (int) $twin->fresh()->quantity);
    }

    public function test_storefront_package_reserves_package_milli_not_the_commercial_quantity(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-2');
        [$product, $package] = $this->makeProduct('Carrot', 's5-carrot', 100000, '0.500');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 2);
        $order = $this->place($user, $address, 'place-milli-1');
        $store = $this->assignHub($order);

        $result = app(InventoryService::class)->reserveStorefrontOrder($user, $order, $store, 'milli');

        $this->assertTrue($result['success']);
        $this->assertSame(1000, $this->reservedMilli($store, $product));
        $this->assertNotSame(2000, $this->reservedMilli($store, $product));
    }

    public function test_storefront_reservation_is_all_or_nothing(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-3');
        [$beans, $beanPack] = $this->makeProduct('Beans', 's5-beans-short', 100000, '0.500');
        [$peas, $peaPack] = $this->makeProduct('Peas', 's5-peas-short', 100000, '0.500');
        $this->stockProduct($beans, '10.000');
        $this->stockProduct($peas, '0.000');
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $beans->id, $beanPack->id, 2);
        $order = $this->place($user, $address, 'place-short-1');
        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::ProductPackage,
            'product_id' => $peas->id,
            'product_package_id' => $peaPack->id,
            'product_name_snapshot' => $peas->name,
            'package_quantity_milli_snapshot' => 500,
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 0,
            'quantity' => '2.000',
            'line_subtotal_paise' => 0,
        ]);
        $store = $this->assignHub($order);

        $result = app(InventoryService::class)->reserveStorefrontOrder($user, $order->fresh(), $store, 'short');

        $this->assertFalse($result['success']);
        $this->assertSame(0, $this->activeReservations($order)->count());
        $this->assertSame(0, $this->reservedMilli($store, $beans));
        $this->assertSame(1, CartItem::query()->where('committed_order_id', $order->id)->count());
    }

    public function test_legacy_payment_still_reserves_product_uom_quantity(): void
    {
        [$customer, $profile] = $this->makeCustomer('S5-FUL-4');
        $admin = $this->makeSuperAdmin();
        [$product] = $this->makeProduct('Legacy Greens', 's5-legacy-greens', 50000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($profile, $this->makeServiceArea(0));
        $order = Order::query()->create([
            'order_code' => 'NB-LEG-'.substr(uniqid(), -6),
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $address->service_area_id,
            'delivery_address_snapshot' => ['recipient_name' => 'Checkout Customer'],
            'order_status' => OrderStatus::PendingPayment,
            'payment_status' => OrderPaymentStatus::Unpaid,
            'reservation_status' => OrderReservationStatus::Unreserved,
            'delivery_status' => OrderDeliveryStatus::Unassigned,
            'subtotal_paise' => 100000,
            'discount_paise' => 0,
            'deal_discount_paise' => 0,
            'main_coupon_discount_paise' => 0,
            'alternative_coupon_discount_paise' => 0,
            'coupon_discount_paise' => 0,
            'admin_adjustment_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => 100000,
            'currency' => 'INR',
            'scheduled_delivery_date' => '2026-12-16',
            'source_channel' => 'admin',
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::LegacyProduct,
            'product_id' => $product->id,
            'product_name_snapshot' => $product->name,
            'sku_code_snapshot' => $product->sku,
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 50000,
            'quantity' => '2.000',
            'line_subtotal_paise' => 100000,
        ]);
        $store = $this->assignHub($order);

        app(OrderPaymentService::class)->processPayment(
            $admin,
            $order->fresh(),
            OrderPaymentMethod::Upi,
            'pay-legacy-1',
        );

        $this->assertSame(2000, $this->reservedMilli($store, $product));
        $this->assertSame(2000, QuantityScale::fromDb((string) $this->activeReservations($order)->firstOrFail()->quantity));
        $this->assertSame($customer->id, $profile->user_id);
    }

    public function test_unpaid_cancel_merges_commitment_twins_and_is_idempotent(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-5');
        $admin = $this->makeSuperAdmin();
        [$product, $package] = $this->makeProduct('Tomato', 's5-tomato', 50000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 2);
        $order = $this->place($user, $address, 'place-cancel-1');
        app(CartService::class)->add($user, $product->id, $package->id, 3);

        app(OrderFulfillmentService::class)->cancelOrder($admin, $order, 'Customer changed plans');

        $this->assertSame(OrderStatus::Cancelled, $order->fresh()->order_status);
        $this->assertSame(0, CartItem::query()->where('committed_order_id', $order->id)->count());
        $remaining = CartItem::query()->where('cart_id', CartItem::query()->where('product_id', $product->id)->value('cart_id'))->get();
        $this->assertCount(1, $remaining);
        $this->assertNull($remaining->first()->committed_order_id);
        $this->assertSame(5, (int) $remaining->first()->quantity);

        app(StorefrontCartCommitmentService::class)->releaseUnpaidCommitments($order->fresh());
        $this->assertSame(5, (int) $remaining->first()->fresh()->quantity);

        $threw = false;
        try {
            app(OrderFulfillmentService::class)->cancelOrder($admin, $order->fresh(), 'Again');
        } catch (ValidationException $exception) {
            $threw = true;
            $this->assertArrayHasKey('order', $exception->errors());
        }
        $this->assertTrue($threw);
        $this->assertSame(5, (int) $remaining->first()->fresh()->quantity);
    }

    public function test_cancel_without_a_twin_unstamps_the_committed_row(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-6');
        $admin = $this->makeSuperAdmin();
        [$product, $package] = $this->makeProduct('Okra', 's5-okra', 100000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 2);
        $order = $this->place($user, $address, 'place-cancel-2');

        app(OrderFulfillmentService::class)->cancelOrder($admin, $order, 'No longer needed');

        $row = CartItem::query()->where('product_id', $product->id)->firstOrFail();
        $this->assertNull($row->committed_order_id);
        $this->assertSame(2, (int) $row->quantity);
    }

    public function test_paid_order_does_not_release_commitments(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-7');
        [$product, $package] = $this->makeProduct('Spinach', 's5-spinach', 100000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $order = $this->place($user, $address, 'place-paid-guard');
        $order->update(['payment_status' => OrderPaymentStatus::Paid]);

        app(StorefrontCartCommitmentService::class)->releaseUnpaidCommitments($order->fresh());

        $this->assertSame(1, CartItem::query()->where('committed_order_id', $order->id)->count());
    }

    public function test_invoice_is_issued_once_only_after_delivery_and_snapshots_do_not_follow_later_edits(): void
    {
        [$user, $profile] = $this->makeCustomer('S5-FUL-8');
        $admin = $this->makeSuperAdmin();
        [$product, $package] = $this->makeProduct('Cabbage', 's5-cabbage', 100000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($profile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $order = $this->place($user, $address, 'place-invoice-1', 'Ring once');
        $this->assignHub($order);
        app(OrderPaymentService::class)->processOwnedCheckoutPayment($user, $order->fresh(), OrderPaymentMethod::Card, 'pay-invoice-1');
        $order->refresh();

        $this->assertNull($order->invoice);
        $this->actingAs($user)->get(route('storefront.orders.invoice', $order->order_code))->assertNotFound();

        try {
            app(InvoiceService::class)->issueForDeliveredOrder($order);
            $this->fail('An invoice was issued before delivery.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('order', $exception->errors());
        }

        Storage::fake('local');
        $order->update(['delivery_status' => OrderDeliveryStatus::OutForDelivery]);
        app(OrderDeliveryService::class)->markDelivered($admin, $order->fresh(), 'Left with the guard');

        $invoice = Invoice::query()->where('order_id', $order->id)->firstOrFail();
        $again = app(InvoiceService::class)->issueForDeliveredOrder($order->fresh());
        $this->assertSame($invoice->id, $again->id);
        $this->assertSame(1, Invoice::query()->where('order_id', $order->id)->count());
        Storage::disk('local')->assertExists($invoice->pdf_path);

        $originalName = $invoice->line_items_snapshot[0]['name'];
        $originalCustomer = $invoice->customer_snapshot['name'];
        $product->update(['name' => 'Renamed Cabbage']);
        $order->items()->update(['product_name_snapshot' => 'Changed later']);
        $user->update(['name' => 'Renamed Customer']);
        $order->update(['delivery_instructions' => 'Ring once']);

        $invoice->refresh();
        $this->assertSame($originalName, $invoice->line_items_snapshot[0]['name']);
        $this->assertSame($originalCustomer, $invoice->customer_snapshot['name']);
        $this->assertSame('Ring once', $order->fresh()->delivery_instructions);

        $this->actingAs($user)->get(route('storefront.orders.invoice', $order->order_code))->assertOk();
        $other = $this->makeCustomer('S5-FUL-8B')[0];
        $this->actingAs($other)->get(route('storefront.orders.invoice', $order->order_code))->assertForbidden();
        $this->actingAs($admin)->get(route('admin.orders.invoice', $order))->assertOk();
    }

    public function test_checkout_places_a_real_order_without_copying_address_instructions(): void
    {
        [$user, $profile] = $this->makeCustomer('S5-FUL-9');
        [$product, $package] = $this->makeProduct('Drumstick', 's5-drumstick', 100000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($profile, $this->makeServiceArea(0));
        $address->update(['delivery_instructions' => 'Gate code 9']);
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->assertSet('deliverySlot', 'morning')
            ->assertSet('deliveryInstructions', '')
            ->assertSet('scheduledDeliveryDate', '2026-12-16')
            ->assertSee('UPI')
            ->assertSee('Card')
            ->assertSee('Netbanking')
            ->assertDontSee('sessionStorage')
            ->assertDontSee('Cash on Delivery')
            ->assertDontSee('Gate code 9')
            ->call('placeOrder')
            ->assertHasNoErrors()
            ->assertRedirect(route('storefront.order-confirmation'));

        $order = Order::query()->where('customer_profile_id', $profile->id)->firstOrFail();
        $this->assertSame('storefront', $order->source_channel);
        $this->assertSame('morning', $order->delivery_slot);
        $this->assertNull($order->delivery_instructions);
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Placed, $order->order_status);

        $this->actingAs($user)
            ->get(route('storefront.order-confirmation', ['order' => $order->order_code]))
            ->assertOk()
            ->assertSee($order->order_code)
            ->assertSee('Morning')
            ->assertSee('16 Dec 2026')
            ->assertDontSee('stock has been reserved')
            ->assertDontSee('Gate code 9');
    }

    public function test_checkout_rejects_mov_past_dates_and_unknown_slots(): void
    {
        [$user, $profile] = $this->makeCustomer('S5-FUL-10');
        [$product, $package] = $this->makeProduct('Chilli', 's5-chilli', 99900, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($profile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->call('placeOrder')
            ->assertHasErrors(['cart']);
        $this->assertSame(0, Order::query()->count());

        $product->packages()->update(['selling_price_paise' => 100000]);
        $product->update(['selling_price_paise' => 100000]);
        CartItem::query()->where('product_package_id', $package->id)->delete();
        app(CartService::class)->add($user, $product->id, $package->fresh()->id, 1);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->set('scheduledDeliveryDate', '2026-12-15')
            ->call('placeOrder')
            ->assertHasErrors(['scheduled_delivery_date']);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->set('deliverySlot', 'midnight')
            ->call('placeOrder')
            ->assertHasErrors(['deliverySlot']);

        Livewire::actingAs($user)
            ->test(Checkout::class)
            ->set('deliveryInstructions', str_repeat('a', 501))
            ->call('placeOrder')
            ->assertHasErrors(['deliveryInstructions']);

        $this->assertSame(0, Order::query()->count());
    }

    public function test_admin_confirm_uses_storefront_milli_demand_for_paid_unassigned_orders(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-ADMIN-1');
        $admin = $this->makeSuperAdmin();
        [$product, $package] = $this->makeProduct('Admin Confirm Beans', 's5-admin-confirm-beans', 50000, '0.500');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 2);
        $order = $this->place($user, $address, 'place-admin-confirm-1', 'Gate code 12');

        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::WeeklyBasket,
            'product_id' => null,
            'weekly_basket_id' => null,
            'product_name_snapshot' => 'Family Basket',
            'package_label_snapshot' => 'Family',
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 0,
            'quantity' => '1.000',
            'line_subtotal_paise' => 0,
            'components_snapshot' => [[
                'product_id' => $product->id,
                'product_package_id' => $package->id,
                'quantity' => 1,
                'package_quantity_milli' => 500,
            ]],
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::FreeGift,
            'product_id' => $product->id,
            'product_package_id' => $package->id,
            'product_name_snapshot' => 'Gift Beans',
            'package_label_snapshot' => '0.5 kg',
            'package_quantity_milli_snapshot' => 500,
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 0,
            'quantity' => '1.000',
            'line_subtotal_paise' => 0,
        ]);

        app(OrderPaymentService::class)->processOwnedCheckoutPayment(
            $user,
            $order->fresh(),
            OrderPaymentMethod::Upi,
            'pay-admin-confirm-1',
        );

        $order->refresh();
        $this->assertSame(OrderPaymentStatus::Paid, $order->payment_status);
        $this->assertSame(OrderStatus::Placed, $order->order_status);
        $this->assertNull($order->assigned_store_id);
        $this->assertSame(0, CartItem::query()->where('committed_order_id', $order->id)->count(), 'The paid lines leave the cart at payment, before any store is assigned.');

        $store = $this->assignHub($order);
        $confirmed = app(OrderFulfillmentService::class)->confirmOrder($admin, $order->fresh());

        $this->assertSame(OrderStatus::Confirmed, $confirmed->order_status);
        $this->assertSame(2000, $this->reservedMilli($store, $product));
        $this->assertSame(0, CartItem::query()->where('committed_order_id', $order->id)->count());

        try {
            app(OrderFulfillmentService::class)->confirmOrder($admin, $confirmed->fresh());
            $this->fail('Expected ValidationException on repeated confirmation.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('order', $exception->errors());
        }

        $this->assertSame(2000, $this->reservedMilli($store, $product));
        $this->assertCount(1, $this->activeReservations($order));
    }

    public function test_admin_confirm_rejects_partial_stock_without_confirming(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-ADMIN-2');
        $admin = $this->makeSuperAdmin();
        [$product, $package] = $this->makeProduct('Short Stock', 's5-admin-short', 100000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($user->customerProfile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $order = $this->place($user, $address, 'place-admin-short-1');

        app(OrderPaymentService::class)->processOwnedCheckoutPayment(
            $user,
            $order->fresh(),
            OrderPaymentMethod::Upi,
            'pay-admin-short-1',
        );
        $store = $this->assignHub($order);
        StoreInventory::query()
            ->where('local_store_id', $store->id)
            ->where('product_id', $product->id)
            ->update(['quantity_on_hand' => '0.500']);

        try {
            app(OrderFulfillmentService::class)->confirmOrder($admin, $order->fresh());
            $this->fail('Expected ValidationException for insufficient stock.');
        } catch (ValidationException $exception) {
            $this->assertArrayHasKey('order', $exception->errors());
        }

        $this->assertSame(OrderStatus::Placed, $order->fresh()->order_status);
        $this->assertSame(0, $this->activeReservations($order)->count());
        $this->assertSame(0, $this->reservedMilli($store, $product));
        $this->assertSame(0, CartItem::query()->where('committed_order_id', $order->id)->count(), 'The paid lines were already cleared at payment.');
    }

    public function test_store_reassignment_uses_storefront_reservation_without_duplicating_stock(): void
    {
        [$user] = $this->makeCustomer('S5-FUL-ADMIN-3');
        $admin = $this->makeSuperAdmin();
        [$product, $package] = $this->makeProduct('Reassign Capsicum', 's5-admin-reassign', 100000, '0.500');
        $this->stockProduct($product, '10.000');
        $serviceArea = $this->makeServiceArea(0);
        $address = $this->makeAddress($user->customerProfile, $serviceArea);
        app(CartService::class)->add($user, $product->id, $package->id, 2);
        $order = $this->place($user, $address, 'place-admin-reassign-1');

        app(OrderPaymentService::class)->processOwnedCheckoutPayment(
            $user,
            $order->fresh(),
            OrderPaymentMethod::Upi,
            'pay-admin-reassign-1',
        );

        $storeA = $this->assignHub($order);
        $storeA->serviceAreas()->syncWithoutDetaching([$serviceArea->id]);
        app(OrderFulfillmentService::class)->confirmOrder($admin, $order->fresh());
        $this->assertSame(1000, $this->reservedMilli($storeA, $product));

        $storeB = $this->makeSecondHub($product, '10.000');
        $storeB->serviceAreas()->syncWithoutDetaching([$serviceArea->id]);

        app(OrderFulfillmentService::class)->assignStore($admin, $order->fresh(), $storeB, 'Load balance');

        $this->assertSame(0, $this->reservedMilli($storeA, $product));
        $this->assertSame(1000, $this->reservedMilli($storeB, $product));
        $this->assertSame(1, $this->activeReservations($order)->count());
        $this->assertSame($storeB->id, $order->fresh()->assigned_store_id);
    }

    public function test_admin_legacy_confirm_still_reserves_product_uom_quantity(): void
    {
        [$customer, $profile] = $this->makeCustomer('S5-FUL-ADMIN-4');
        $admin = $this->makeSuperAdmin();
        [$product] = $this->makeProduct('Legacy Confirm', 's5-admin-legacy', 50000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($profile, $this->makeServiceArea(0));
        $order = Order::query()->create([
            'order_code' => 'NB-LEG-'.substr(uniqid(), -6),
            'customer_profile_id' => $profile->id,
            'customer_address_id' => $address->id,
            'service_area_id' => $address->service_area_id,
            'delivery_address_snapshot' => ['recipient_name' => 'Legacy Customer'],
            'order_status' => OrderStatus::Placed,
            'payment_status' => OrderPaymentStatus::Paid,
            'reservation_status' => OrderReservationStatus::Unreserved,
            'delivery_status' => OrderDeliveryStatus::Unassigned,
            'subtotal_paise' => 100000,
            'discount_paise' => 0,
            'deal_discount_paise' => 0,
            'main_coupon_discount_paise' => 0,
            'alternative_coupon_discount_paise' => 0,
            'coupon_discount_paise' => 0,
            'admin_adjustment_paise' => 0,
            'delivery_charge_paise' => 0,
            'payable_amount_paise' => 100000,
            'currency' => 'INR',
            'scheduled_delivery_date' => '2026-12-16',
            'source_channel' => 'admin',
            'placed_at' => now(),
            'created_by' => $admin->id,
            'updated_by' => $admin->id,
        ]);
        OrderItem::query()->create([
            'order_id' => $order->id,
            'line_type' => OrderItemLineType::LegacyProduct,
            'product_id' => $product->id,
            'product_name_snapshot' => $product->name,
            'sku_code_snapshot' => $product->sku,
            'unit_quantity_snapshot' => 1,
            'unit_of_measure_snapshot' => UnitOfMeasure::Kilogram->value,
            'unit_price_paise' => 50000,
            'quantity' => '2.000',
            'line_subtotal_paise' => 100000,
        ]);
        $store = $this->assignHub($order);

        app(OrderFulfillmentService::class)->confirmOrder($admin, $order->fresh());

        $this->assertSame(OrderStatus::Confirmed, $order->fresh()->order_status);
        $this->assertSame(2000, $this->reservedMilli($store, $product));
        $this->assertSame($customer->id, $profile->user_id);
    }

    public function test_confirmation_is_limited_to_the_owning_customer_and_admin_shows_the_slot(): void
    {
        $guest = $this->get(route('storefront.checkout'));
        $guest->assertRedirect();
        $this->assertStringContainsString('/login', (string) $guest->headers->get('Location'));

        [$user, $profile] = $this->makeCustomer('S5-FUL-11');
        $admin = $this->makeSuperAdmin();
        [$product, $package] = $this->makeProduct('Brinjal', 's5-brinjal', 100000, '1.000');
        $this->stockProduct($product, '10.000');
        $address = $this->makeAddress($profile, $this->makeServiceArea(0));
        app(CartService::class)->add($user, $product->id, $package->id, 1);
        $order = $this->place($user, $address, 'place-own-1', 'Call on arrival');

        $other = $this->makeCustomer('S5-FUL-11B')[0];
        $this->actingAs($other)
            ->get(route('storefront.order-confirmation', ['order' => $order->order_code]))
            ->assertNotFound();

        $this->actingAs($user)
            ->get(route('storefront.order-confirmation', ['order' => $order->order_code]))
            ->assertOk()
            ->assertSee('Call on arrival')
            ->assertSee('Morning');

        Livewire::actingAs($admin)
            ->test(AdminOrderShow::class, ['order' => $order])
            ->assertSee('Morning')
            ->assertSee('16 Dec 2026')
            ->assertSee('Call on arrival');

        $order->update(['delivery_slot' => 'Before 10']);

        Livewire::actingAs($admin)
            ->test(AdminOrderShow::class, ['order' => $order->fresh()])
            ->assertSee('Before 10');
    }

    private function place(User $user, CustomerAddress $address, string $key, ?string $instructions = null): Order
    {
        return app(StorefrontCheckoutService::class)->placeStorefrontOrder($user, [
            'customer_address_id' => $address->id,
            'scheduled_delivery_date' => '2026-12-16',
            'delivery_slot' => 'morning',
            'delivery_instructions' => $instructions,
            'idempotency_key' => $key,
        ]);
    }

    private function assignHub(Order $order): LocalStore
    {
        $store = LocalStore::query()->where('name', 'S5 Place Hub')->firstOrFail();
        $order->update([
            'assigned_store_id' => $store->id,
            'delivery_status' => OrderDeliveryStatus::StoreAssigned,
            'store_assignment_mode' => 'manual',
        ]);

        return $store;
    }

    private function activeReservations(Order $order): Collection
    {
        return InventoryReservation::query()
            ->where('reference_type', Order::class)
            ->where('reference_id', $order->id)
            ->where('status', InventoryReservationStatus::Active)
            ->get();
    }

    private function reservedMilli(LocalStore $store, Product $product): int
    {
        $inventory = StoreInventory::query()
            ->where('local_store_id', $store->id)
            ->where('product_id', $product->id)
            ->first();

        return $inventory === null ? 0 : QuantityScale::fromDb((string) $inventory->reserved_quantity);
    }

    private function makeSuperAdmin(): User
    {
        $admin = User::factory()->create(['account_status' => AccountStatus::Active]);
        $admin->assignRole(AdminRole::SuperAdmin->value);

        return $admin;
    }

    /**
     * @return array{0: User, 1: CustomerProfile}
     */
    private function makeCustomer(string $code): array
    {
        $user = User::factory()->create(['account_status' => AccountStatus::Active]);
        $user->assignRole(CustomerRole::Customer->value);
        $profile = CustomerProfile::query()->create([
            'user_id' => $user->id,
            'customer_code' => $code,
        ]);
        $user->setRelation('customerProfile', $profile);

        return [$user, $profile];
    }

    /**
     * @return array{0: Product, 1: ProductPackage}
     */
    private function makeProduct(string $name, string $slug, int $sellPaise, string $packageQuantity): array
    {
        $category = Category::query()->firstOrCreate(
            ['slug' => 's5-place-greens'],
            ['name' => 'Greens', 'is_active' => true],
        );
        $category->forceFill(['is_active' => true])->save();

        $product = Product::query()->create([
            'category_id' => $category->id,
            'name' => $name,
            'slug' => $slug,
            'sku' => 'S5P-'.strtoupper(substr(md5($slug), 0, 8)),
            'unit_quantity' => 1,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'actual_price_paise' => $sellPaise + 1000,
            'selling_price_paise' => $sellPaise,
            'is_active' => true,
            'short_description' => $name,
        ]);

        $package = ProductPackage::query()->create([
            'product_id' => $product->id,
            'quantity' => $packageQuantity,
            'unit_of_measure' => UnitOfMeasure::Kilogram,
            'selling_price_paise' => $sellPaise,
            'actual_price_paise' => $sellPaise + 1000,
            'is_default' => true,
            'display_order' => 1,
        ]);

        return [$product, $package];
    }

    private function stockProduct(Product $product, string $onHand): void
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'S5 Place Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'S5 Place Hub'],
            [
                'store_code' => 'S5P01',
                'contact_person' => 'Lead',
                'mobile_number' => '9876500444',
                'email' => 's5place@naatibasket.test',
                'address' => 'Test Rd',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => $onHand, 'reserved_quantity' => '0.000', 'is_active' => true],
        );
    }

    private function makeSecondHub(Product $product, string $onHand): LocalStore
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'S5 Place Area'],
            ['is_active' => true],
        );
        $store = LocalStore::query()->firstOrCreate(
            ['name' => 'S5 Place Hub B'],
            [
                'store_code' => 'S5P02',
                'contact_person' => 'Lead B',
                'mobile_number' => '9876500445',
                'email' => 's5placeb@naatibasket.test',
                'address' => 'Test Rd B',
                'city_id' => $city->id,
                'area_id' => $area->id,
                'is_active' => true,
            ],
        );

        StoreInventory::query()->updateOrCreate(
            ['local_store_id' => $store->id, 'product_id' => $product->id],
            ['quantity_on_hand' => $onHand, 'reserved_quantity' => '0.000', 'is_active' => true],
        );

        return $store;
    }

    private function makeServiceArea(int $deliveryChargePaise): ServiceArea
    {
        $city = City::query()->firstOrCreate(
            ['name' => 'Bengaluru'],
            ['state' => 'Karnataka', 'country_code' => 'IN', 'is_active' => true],
        );
        $city->forceFill(['is_active' => true])->save();
        $area = Area::query()->firstOrCreate(
            ['city_id' => $city->id, 'name' => 'S5 Checkout Area'],
            ['is_active' => true],
        );
        $area->forceFill(['is_active' => true])->save();

        return ServiceArea::query()->create([
            'area_id' => $area->id,
            'pincode' => '5602'.str_pad((string) random_int(10, 99), 2, '0', STR_PAD_LEFT),
            'delivery_charge_paise' => $deliveryChargePaise,
            'is_active' => true,
        ])->fresh(['area.city']);
    }

    private function makeAddress(CustomerProfile $profile, ServiceArea $serviceArea): CustomerAddress
    {
        return CustomerAddress::query()->create([
            'customer_profile_id' => $profile->id,
            'address_type' => AddressType::Home,
            'recipient_name' => 'Checkout Customer',
            'recipient_mobile' => '+919876540010',
            'address_line_1' => '10 Checkout Lane',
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
