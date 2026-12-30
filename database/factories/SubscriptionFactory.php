<?php

namespace Database\Factories;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Subscription>
 */
class SubscriptionFactory extends Factory
{
    protected $model = Subscription::class;

    public function definition(): array
    {
        $start = CarbonImmutable::now('Asia/Kolkata')->addDay()->startOfDay();
        $planDays = 30;
        $pricePaise = 150000;

        return [
            'user_id' => User::factory(),
            'customer_name' => fake()->name(),
            'customer_phone' => '+91'.fake()->numerify('9#########'),
            'customer_address_id' => null,
            'address_snapshot' => null,
            'members' => 2,
            'delivery_slot_id' => null,
            'plan_days' => $planDays,
            'price_amount_paise' => $pricePaise,
            'delivery_charge_amount_paise' => 0,
            'total_amount_paise' => $pricePaise,
            'start_date' => $start->toDateString(),
            'end_date' => $start->addDays($planDays - 1)->toDateString(),
            'status' => SubscriptionStatus::PendingPayment,
            'live_user_id' => fn (array $attributes) => $attributes['user_id'],
            'auto_renew' => false,
            'payment_provider' => null,
            'payment_reference' => null,
            'payment_status' => 'pending',
            'paid_at' => null,
            'first_delivered_at' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
            'refund_required' => false,
            'local_store_id' => null,
            'delivery_partner_id' => null,
            'assignment_mode' => 'auto',
            'renewed_from_id' => null,
        ];
    }

    public function upcoming(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Upcoming,
            'live_user_id' => $attributes['user_id'],
            'payment_status' => 'paid',
            'paid_at' => CarbonImmutable::now('Asia/Kolkata'),
        ]);
    }

    public function active(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Active,
            'live_user_id' => $attributes['user_id'],
            'payment_status' => 'paid',
            'paid_at' => CarbonImmutable::now('Asia/Kolkata'),
        ]);
    }

    public function paused(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => SubscriptionStatus::Paused,
            'live_user_id' => $attributes['user_id'],
            'payment_status' => 'paid',
            'paid_at' => CarbonImmutable::now('Asia/Kolkata'),
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionStatus::Completed,
            'live_user_id' => null,
            'payment_status' => 'paid',
            'paid_at' => CarbonImmutable::now('Asia/Kolkata')->subDays(30),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionStatus::Cancelled,
            'live_user_id' => null,
            'cancelled_at' => CarbonImmutable::now('Asia/Kolkata'),
        ]);
    }
}
