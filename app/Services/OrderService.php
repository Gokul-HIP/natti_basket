<?php

namespace App\Services;

use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderItemLineType;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderReservationStatus;
use App\Enums\OrderStatus;
use App\Enums\StorePartnerAssignmentMode;
use App\Models\CustomerAddress;
use App\Models\CustomerProfile;
use App\Models\DeliveryPartner;
use App\Models\LocalStore;
use App\Models\Order;
use App\Models\OrderAssignmentHistory;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ServiceArea;
use App\Models\User;
use App\Support\QuantityScale;
use App\Support\ServiceabilityQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class OrderService
{
    public function __construct(
        private readonly CodeSequenceService $sequences,
        private readonly AssignmentEligibilityService $eligibility,
        private readonly OrderLifecycleService $lifecycle,
        private readonly SystemSettingService $settings,
        private readonly AuditLogger $auditLogger,
        private readonly CartPricingService $cartPricing,
        private readonly CouponRedemptionService $couponRedemptions,
        private readonly OrderAdminDiscountAdjustmentService $adminAdjustments,
    ) {}

    /**
     * @param  array{
     *     customer_profile_id: int,
     *     customer_address_id: int,
     *     items: array<int, array{product_id: int, quantity: string|int|float}>,
     *     discount_paise?: int,
     *     coupon_code?: string|null,
     *     delivery_charge_paise?: int,
     *     assigned_store_id?: int|null,
     *     scheduled_delivery_date?: string|null,
     *     delivery_slot?: string|null,
     *     delivery_instructions?: string|null,
     *     delivery_instruction_option_ids?: list<int>,
     *     delivery_instruction_custom_text?: string|null,
     *     admin_notes?: string|null,
     *     source_channel?: string
     * }  $data
     */
    public function createManualOrder(User $actor, array $data): Order
    {
        Gate::forUser($actor)->authorize('create', Order::class);

        $customer = CustomerProfile::query()->with('user')->findOrFail($data['customer_profile_id']);
        $address = CustomerAddress::query()
            ->where('customer_profile_id', $customer->id)
            ->findOrFail($data['customer_address_id']);

        if ($address->service_area_id === null) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'Selected customer address is not linked to a service area.',
            ]);
        }

        $serviceArea = ServiceArea::query()->with(['area.city'])->findOrFail($address->service_area_id);
        if (! ServiceabilityQuery::isServiceAreaServiceable($serviceArea)) {
            throw ValidationException::withMessages([
                'customer_address_id' => 'Selected delivery address service area is currently inactive or unserviceable.',
            ]);
        }

        $rawItems = $data['items'] ?? [];
        if ($rawItems === []) {
            throw ValidationException::withMessages([
                'items' => 'At least one product item is required.',
            ]);
        }

        $cartInput = [];
        $seenProductIds = [];
        $productsById = [];

        foreach ($rawItems as $index => $row) {
            $productId = (int) ($row['product_id'] ?? 0);
            if ($productId <= 0 || isset($seenProductIds[$productId])) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => 'Each order line must reference a unique product.',
                ]);
            }
            $seenProductIds[$productId] = true;

            $product = Product::query()->findOrFail($productId);
            if (! $product->is_active) {
                throw ValidationException::withMessages([
                    "items.{$index}.product_id" => "{$product->name} is inactive and cannot be ordered.",
                ]);
            }

            $qtyMilli = QuantityScale::parseToMilli(
                $row['quantity'] ?? '',
                $product->unit_of_measure,
                "items.{$index}.quantity",
            );

            $productsById[$productId] = $product;
            $cartInput[] = [
                'product_id' => $productId,
                'qty_milli' => $qtyMilli,
            ];
        }

        $priced = $this->cartPricing->priceCart(
            $cartInput,
            isset($data['coupon_code']) ? (string) $data['coupon_code'] : null,
        );

        $preparedItems = [];
        foreach ($priced['lines'] as $line) {
            $product = $productsById[$line['product_id']];
            $preparedItems[] = [
                'product' => $product,
                'quantity' => QuantityScale::toDbString((int) $line['qty_milli']),
                'unit_price_paise' => (int) $line['regular_unit_price_paise'],
                'regular_unit_price_paise' => (int) $line['regular_unit_price_paise'],
                'deal_unit_price_paise' => $line['deal_unit_price_paise'],
                'deal_campaign_product_id' => $line['deal_campaign_product_id'],
                'deal_discount_paise' => (int) $line['deal_discount_paise'],
                'main_coupon_discount_paise' => (int) $line['main_coupon_discount_paise'],
                'alternative_coupon_discount_paise' => (int) $line['alternative_coupon_discount_paise'],
                'net_line_paise' => (int) $line['net_line_paise'],
                'line_subtotal_paise' => (int) $line['regular_line_subtotal_paise'],
            ];
        }

        $subtotalPaise = (int) $priced['subtotal_paise'];
        $dealDiscountPaise = (int) $priced['deal_discount_paise'];
        $mainCouponDiscountPaise = (int) $priced['main_coupon_discount_paise'];
        $alternativeCouponDiscountPaise = (int) $priced['alternative_coupon_discount_paise'];
        $couponDiscountPaise = (int) $priced['coupon_discount_paise'];
        $promoDiscountPaise = (int) $priced['discount_paise'];
        $adminAdjustmentInputPaise = max(0, (int) ($data['discount_paise'] ?? 0));
        $deliveryChargePaise = max(0, (int) ($data['delivery_charge_paise'] ?? 0));

        if ($adminAdjustmentInputPaise > ($subtotalPaise - $promoDiscountPaise)) {
            throw ValidationException::withMessages([
                'discount_paise' => 'Admin adjustment cannot exceed merchandise after promotions.',
            ]);
        }

        $this->settings->validateMinimumOrderSubtotal(
            $subtotalPaise,
            $promoDiscountPaise,
            'items',
            $adminAdjustmentInputPaise,
        );

        $payableAmountPaise = $subtotalPaise - $promoDiscountPaise - $adminAdjustmentInputPaise + $deliveryChargePaise;

        $deliveryInstructionsText = $this->normalizeDeliveryInstructions($data['delivery_instructions'] ?? null);
        $deliveryInstructionsSnapshot = null;
        $winningCoupon = $priced['coupon'];
        $couponCalculation = $priced['coupon_calculation'];
        $promotionSnapshot = $priced['promotion_snapshot'];

        $assignmentMode = (string) ($data['assignment_mode'] ?? (! empty($data['assigned_store_id']) ? 'store' : 'none'));
        if (! in_array($assignmentMode, ['none', 'store', 'independent_partner'], true)) {
            throw ValidationException::withMessages([
                'assignment_mode' => 'Invalid assignment mode selected.',
            ]);
        }

        if ($assignmentMode === 'store' && ! empty($data['assigned_delivery_partner_id'])) {
            throw ValidationException::withMessages([
                'assignment_mode' => 'Store assignment and independent partner assignment cannot both be selected.',
            ]);
        }

        if ($assignmentMode === 'independent_partner' && ! empty($data['assigned_store_id'])) {
            throw ValidationException::withMessages([
                'assignment_mode' => 'Fulfillment store is derived automatically in independent partner mode and cannot be supplied directly.',
            ]);
        }

        $assignedStore = null;
        $storeAssignmentMode = null;
        $assignedPartner = null;
        $partnerAssignmentMode = null;

        if ($assignmentMode === 'store') {
            if (empty($data['assigned_store_id'])) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'Please select an eligible store.',
                ]);
            }

            $assignedStore = LocalStore::query()->findOrFail((int) $data['assigned_store_id']);
            if (! $assignedStore->is_active) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'Selected local store is inactive.',
                ]);
            }
            $coversArea = $assignedStore->serviceAreas()->where('service_areas.id', $serviceArea->id)->exists();
            if (! $coversArea) {
                throw ValidationException::withMessages([
                    'assigned_store_id' => 'Selected local store does not cover the order service area.',
                ]);
            }
            $storeAssignmentMode = 'manual';

            if ($assignedStore->partner_assignment_mode === StorePartnerAssignmentMode::Automatic) {
                $assignedPartner = $this->eligibility->selectAutomaticPartnerForStore($assignedStore, $serviceArea);
                if ($assignedPartner !== null) {
                    $partnerAssignmentMode = 'automatic';
                }
            }
        } elseif ($assignmentMode === 'independent_partner') {
            if (empty($data['assigned_delivery_partner_id'])) {
                throw ValidationException::withMessages([
                    'assigned_delivery_partner_id' => 'Please select an eligible independent delivery partner.',
                ]);
            }

            $partner = DeliveryPartner::query()->findOrFail((int) $data['assigned_delivery_partner_id']);
            if (! $this->eligibility->isPartnerEligibleForManualAssignment($partner, $serviceArea, null)) {
                throw ValidationException::withMessages([
                    'assigned_delivery_partner_id' => 'Selected delivery partner is not an active, available independent partner covering this service area.',
                ]);
            }

            $assignedStore = $this->eligibility->eligibleStoresForServiceArea($serviceArea)->first();
            if ($assignedStore === null) {
                throw ValidationException::withMessages([
                    'assigned_delivery_partner_id' => 'No eligible active fulfillment store covers this delivery area for the selected independent partner.',
                ]);
            }

            $storeAssignmentMode = 'automatic';
            $assignedPartner = $partner;
            $partnerAssignmentMode = 'manual';
        }

        $snapshot = array_merge([
            'label' => $address->label,
            'recipient_name' => $address->recipient_name,
            'phone' => $address->recipient_mobile,
            'address_line_1' => $address->address_line_1,
            'address_line_2' => $address->address_line_2,
            'landmark' => $address->landmark,
            'pincode' => $address->pincode,
            'area_name' => $serviceArea->area?->name,
            'city_name' => $serviceArea->area?->city?->name,
        ], \App\Support\AddressPin::snapshotFields($address));

        $order = $this->sequences->withRetry(function () use (
            $actor,
            $customer,
            $address,
            $serviceArea,
            $snapshot,
            $preparedItems,
            $subtotalPaise,
            $promoDiscountPaise,
            $dealDiscountPaise,
            $mainCouponDiscountPaise,
            $alternativeCouponDiscountPaise,
            $couponDiscountPaise,
            $adminAdjustmentInputPaise,
            $deliveryChargePaise,
            $assignedStore,
            $storeAssignmentMode,
            $assignedPartner,
            $partnerAssignmentMode,
            $data,
            $deliveryInstructionsText,
            $deliveryInstructionsSnapshot,
            $winningCoupon,
            $couponCalculation,
            $promotionSnapshot,
        ): Order {
            return DB::transaction(function () use (
                $actor,
                $customer,
                $address,
                $serviceArea,
                $snapshot,
                $preparedItems,
                $subtotalPaise,
                $promoDiscountPaise,
                $dealDiscountPaise,
                $mainCouponDiscountPaise,
                $alternativeCouponDiscountPaise,
                $couponDiscountPaise,
                $adminAdjustmentInputPaise,
                $deliveryChargePaise,
                $assignedStore,
                $storeAssignmentMode,
                $assignedPartner,
                $partnerAssignmentMode,
                $data,
                $deliveryInstructionsText,
                $deliveryInstructionsSnapshot,
                $winningCoupon,
                $couponCalculation,
                $promotionSnapshot,
            ): Order {
                $orderCode = $this->sequences->nextCode('order_code', 'NB-ORD-', 5);
                $initialDeliveryStatus = $assignedPartner !== null
                    ? OrderDeliveryStatus::PartnerAssigned
                    : ($assignedStore !== null ? OrderDeliveryStatus::StoreAssigned : OrderDeliveryStatus::Unassigned);

                $enteredCode = isset($data['coupon_code']) ? strtoupper(trim((string) $data['coupon_code'])) : null;
                if ($enteredCode === '') {
                    $enteredCode = null;
                }

                $order = Order::query()->create([
                    'order_code' => $orderCode,
                    'customer_profile_id' => $customer->id,
                    'customer_address_id' => $address->id,
                    'service_area_id' => $serviceArea->id,
                    'delivery_address_snapshot' => $snapshot,
                    'order_status' => OrderStatus::PendingPayment,
                    'payment_status' => OrderPaymentStatus::Unpaid,
                    'reservation_status' => OrderReservationStatus::Unreserved,
                    'delivery_status' => $initialDeliveryStatus,
                    'assigned_store_id' => $assignedStore?->id,
                    'store_assignment_mode' => $storeAssignmentMode,
                    'assigned_delivery_partner_id' => $assignedPartner?->id,
                    'partner_assignment_mode' => $partnerAssignmentMode,
                    'subtotal_paise' => $subtotalPaise,
                    'discount_paise' => $promoDiscountPaise,
                    'deal_discount_paise' => $dealDiscountPaise,
                    'main_coupon_discount_paise' => $mainCouponDiscountPaise,
                    'alternative_coupon_discount_paise' => $alternativeCouponDiscountPaise,
                    'coupon_discount_paise' => $couponDiscountPaise,
                    'admin_adjustment_paise' => 0,
                    'applied_coupon_id' => $winningCoupon?->id,
                    'applied_coupon_code_snapshot' => $winningCoupon?->code,
                    'entered_coupon_code_snapshot' => $enteredCode,
                    'promotion_snapshot' => $promotionSnapshot,
                    'delivery_charge_paise' => $deliveryChargePaise,
                    'payable_amount_paise' => $subtotalPaise - $promoDiscountPaise + $deliveryChargePaise,
                    'currency' => 'INR',
                    'scheduled_delivery_date' => $data['scheduled_delivery_date'] ?? null,
                    'delivery_slot' => $data['delivery_slot'] ?? null,
                    'delivery_instructions' => $deliveryInstructionsText,
                    'delivery_instructions_snapshot' => $deliveryInstructionsSnapshot,
                    'admin_notes' => $data['admin_notes'] ?? null,
                    'source_channel' => $data['source_channel'] ?? 'admin',
                    'created_by' => $actor->id,
                    'updated_by' => $actor->id,
                ]);

                foreach ($preparedItems as $item) {
                    /** @var Product $product */
                    $product = $item['product'];
                    OrderItem::query()->create([
                        'order_id' => $order->id,
                        'line_type' => OrderItemLineType::LegacyProduct,
                        'product_id' => $product->id,
                        'product_name_snapshot' => $product->name,
                        'sku_code_snapshot' => $product->sku,
                        'unit_quantity_snapshot' => (int) $product->unit_quantity,
                        'unit_of_measure_snapshot' => $product->unit_of_measure->value,
                        'unit_price_paise' => $item['unit_price_paise'],
                        'regular_unit_price_paise' => $item['regular_unit_price_paise'],
                        'deal_unit_price_paise' => $item['deal_unit_price_paise'],
                        'deal_campaign_product_id' => $item['deal_campaign_product_id'],
                        'deal_discount_paise' => $item['deal_discount_paise'],
                        'main_coupon_discount_paise' => $item['main_coupon_discount_paise'],
                        'alternative_coupon_discount_paise' => $item['alternative_coupon_discount_paise'],
                        'admin_adjustment_paise' => 0,
                        'net_line_paise' => $item['net_line_paise'],
                        'quantity' => $item['quantity'],
                        'line_subtotal_paise' => $item['line_subtotal_paise'],
                    ]);
                }

                if ($winningCoupon !== null && $couponCalculation !== null) {
                    $this->couponRedemptions->reserve(
                        $winningCoupon,
                        $customer,
                        'order-create-'.$order->id,
                        [
                            'eligible_subtotal_paise' => (int) $couponCalculation['eligible_subtotal_paise'],
                            'non_eligible_subtotal_paise' => (int) $couponCalculation['non_eligible_subtotal_paise'],
                            'main_discount_paise' => (int) $couponCalculation['main_discount_paise'],
                            'alternative_discount_paise' => (int) $couponCalculation['alternative_discount_paise'],
                            'total_discount_paise' => (int) $couponCalculation['total_discount_paise'],
                        ],
                        $order->id,
                    );
                }

                if ($adminAdjustmentInputPaise > 0) {
                    $this->adminAdjustments->apply(
                        $actor,
                        $order->fresh() ?? $order,
                        $adminAdjustmentInputPaise,
                        (string) ($data['admin_adjustment_reason'] ?? 'Manual order admin adjustment'),
                    );
                    $order = $order->fresh() ?? $order;
                }

                $this->lifecycle->recordTransition($order, 'order', null, OrderStatus::PendingPayment->value, $actor, 'Order created');
                $this->lifecycle->recordTransition($order, 'payment', null, OrderPaymentStatus::Unpaid->value, $actor, 'Order created');
                $this->lifecycle->recordTransition($order, 'reservation', null, OrderReservationStatus::Unreserved->value, $actor, 'Order created');
                $this->lifecycle->recordTransition($order, 'delivery', null, $initialDeliveryStatus->value, $actor, 'Order created');

                if ($assignedStore !== null) {
                    OrderAssignmentHistory::query()->create([
                        'order_id' => $order->id,
                        'assignment_type' => 'store',
                        'previous_store_id' => null,
                        'new_store_id' => $assignedStore->id,
                        'selection_mode' => $storeAssignmentMode ?? 'manual',
                        'reason' => $storeAssignmentMode === 'automatic'
                            ? 'Fulfillment store derived for independent partner assignment on manual order creation'
                            : 'Initial store assignment at order creation',
                        'actor_user_id' => $actor->id,
                    ]);
                }

                if ($assignedPartner !== null) {
                    OrderAssignmentHistory::query()->create([
                        'order_id' => $order->id,
                        'assignment_type' => 'partner',
                        'previous_partner_id' => null,
                        'new_partner_id' => $assignedPartner->id,
                        'selection_mode' => $partnerAssignmentMode ?? 'manual',
                        'reason' => $partnerAssignmentMode === 'automatic'
                            ? 'Auto-assigned store-linked partner on order creation'
                            : 'Manual independent partner assignment on order creation',
                        'actor_user_id' => $actor->id,
                    ]);
                }

                return $order->fresh(['items', 'assignedStore', 'assignedDeliveryPartner.user', 'customerProfile.user', 'serviceArea']);
            }, 5);
        });

        $this->auditLogger->log(
            action: 'orders.created',
            subject: $order,
            targetLabel: $order->order_code,
            newState: [
                'order_status' => $order->order_status->value,
                'payable_amount_paise' => $order->payable_amount_paise,
                'assigned_store_id' => $order->assigned_store_id,
            ],
        );

        return $order;
    }

    private function normalizeDeliveryInstructions(mixed $raw): ?string
    {
        if ($raw === null) {
            return null;
        }

        $text = trim((string) $raw);
        if ($text === '') {
            return null;
        }

        if (mb_strlen($text) > 500) {
            throw ValidationException::withMessages([
                'delivery_instructions' => 'Delivery instructions may not exceed 500 characters.',
            ]);
        }

        return $text;
    }
}
