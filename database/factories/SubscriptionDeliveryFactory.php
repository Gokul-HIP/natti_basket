<?php

namespace Database\Factories;

use App\Enums\SubscriptionDeliveryGenerationStatus;
use App\Enums\SubscriptionDeliveryStatus;
use App\Models\Subscription;
use App\Models\SubscriptionDelivery;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SubscriptionDelivery>
 */
class SubscriptionDeliveryFactory extends Factory
{
    protected $model = SubscriptionDelivery::class;

    public function definition(): array
    {
        return [
            'subscription_id' => Subscription::factory(),
            'seq' => 1,
            'delivery_date' => CarbonImmutable::now('Asia/Kolkata')->addDay()->toDateString(),
            'updated_date' => null,
            'extension_for_delivery_id' => null,
            'status' => SubscriptionDeliveryStatus::Scheduled,
            'delivery_slot_id' => null,
            'local_store_id' => null,
            'delivery_partner_id' => null,
            'order_id' => null,
            'generation_status' => SubscriptionDeliveryGenerationStatus::Pending,
            'generation_error' => null,
            'delivered_at' => null,
            'delivered_by_user_id' => null,
            'note' => null,
        ];
    }

    public function delivered(): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionDeliveryStatus::Delivered,
            'delivered_at' => CarbonImmutable::now('Asia/Kolkata'),
        ]);
    }

    public function skippedVacation(): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionDeliveryStatus::SkippedVacation,
            'seq' => null,
        ]);
    }

    public function skippedHoliday(): static
    {
        return $this->state(fn () => [
            'status' => SubscriptionDeliveryStatus::SkippedHoliday,
            'seq' => null,
        ]);
    }
}
