<?php

namespace Database\Factories;

use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentMethod;
use App\Models\CheckoutPaymentAttempt;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CheckoutPaymentAttempt>
 */
class CheckoutPaymentAttemptFactory extends Factory
{
    protected $model = CheckoutPaymentAttempt::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'public_reference' => 'NB-PAYATT-'.strtoupper(Str::random(8)),
            'scheduled_delivery_date' => now('Asia/Kolkata')->addDay()->toDateString(),
            'delivery_slot' => DeliverySlot::Morning,
            'delivery_instructions' => null,
            'payment_method' => OrderPaymentMethod::Upi,
            'entered_coupon_code' => null,
            'cart_fingerprint' => hash('sha256', 'factory'),
            'pricing_snapshot' => [
                'merchandise_subtotal_paise' => 100000,
                'discount_paise' => 0,
                'delivery_charge_paise' => 1000,
                'payable_amount_paise' => 101000,
            ],
            'checkout_snapshot' => [],
            'razorpay_order_id' => 'order_'.Str::lower(Str::random(14)),
            'razorpay_payment_id' => null,
            'amount_paise' => 101000,
            'currency' => 'INR',
            'status' => CheckoutPaymentAttemptStatus::Initiated,
            'idempotency_key' => (string) Str::uuid(),
            'gateway_response_snapshot' => null,
            'order_id' => null,
        ];
    }

    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => CheckoutPaymentAttemptStatus::Failed,
            'failed_at' => now(),
            'failure_message' => 'Payment failed at the provider.',
        ]);
    }

    public function abandoned(): static
    {
        return $this->state(fn (): array => [
            'status' => CheckoutPaymentAttemptStatus::Abandoned,
        ]);
    }

    public function superseded(): static
    {
        return $this->state(fn (): array => [
            'status' => CheckoutPaymentAttemptStatus::Superseded,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (): array => [
            'status' => CheckoutPaymentAttemptStatus::Completed,
        ]);
    }
}
