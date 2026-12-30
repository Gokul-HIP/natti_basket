<?php

namespace App\Services;

use App\Enums\AccountStatus;
use App\Enums\ContactChannel;
use App\Enums\CustomerRole;
use App\Enums\CustomerType;
use App\Enums\OrderDeliveryStatus;
use App\Enums\OrderPaymentRecordStatus;
use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Enums\RegistrationSource;
use App\Models\CustomerAddress;
use App\Models\CustomerPreference;
use App\Models\CustomerProfile;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\OrderRefund;
use App\Models\User;
use App\Services\Auth\UserMobileDirectory;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

/**
 * Customer self-service and website/API boundary service.
 * Strictly excludes internal staff notes, audit logs, and administrative fields.
 */
class CustomerPortalService
{
    public function __construct(
        private readonly CustomerManagementService $customerManagementService,
        private readonly CustomerAddressService $addressService,
        private readonly CustomerPreferenceService $preferenceService,
        private readonly UserMobileDirectory $mobileDirectory,
    ) {}

    /**
     * Self-service registration boundary for the future customer storefront/API.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerFromStorefront(array $data): CustomerProfile
    {
        $mobileNumber = $this->mobileDirectory->assertAvailable((string) $data['mobile_number']);

        return DB::transaction(function () use ($data, $mobileNumber): CustomerProfile {
            $user = User::create([
                'name' => trim((string) $data['name']),
                'email' => mb_strtolower(trim((string) $data['email'])),
                'mobile_number' => $mobileNumber,
                'password' => Hash::make((string) $data['password']),
                'account_status' => AccountStatus::Active,
                'password_changed_at' => now(),
                'terms_accepted_at' => $data['terms_accepted_at'] ?? now(),
                'terms_version' => $data['terms_version'] ?? config('naatibasket.terms_version', '1.0'),
            ]);

            $user->assignRole(CustomerRole::Customer->value);

            $profile = CustomerProfile::create([
                'user_id' => $user->id,
                'customer_code' => $this->customerManagementService->nextCustomerCode(),
                'customer_type' => CustomerType::Retail->value,
                'registration_source' => $data['registration_source'] ?? RegistrationSource::Website->value,
                'preferred_contact_method' => $data['preferred_contact_method'] ?? ContactChannel::Whatsapp->value,
            ]);

            CustomerPreference::create([
                'customer_profile_id' => $profile->id,
                'preferred_channel' => $profile->preferred_contact_method?->value ?? ContactChannel::Whatsapp->value,
            ]);

            return $profile->fresh(['user', 'preference']);
        });
    }

    /**
     * Passwordless registration for a customer who first reached us on WhatsApp.
     * The mobile number is verified because the message came from it.
     */
    public function registerFromWhatsapp(string $name, string $mobileNumber): CustomerProfile
    {
        return DB::transaction(function () use ($name, $mobileNumber): CustomerProfile {
            $user = User::create([
                'name' => $name,
                'email' => null,
                'mobile_number' => $mobileNumber,
                'password' => null,
                'account_status' => AccountStatus::Active,
                'mobile_verified_at' => now(),
            ]);

            $user->assignRole(CustomerRole::Customer->value);

            $profile = CustomerProfile::create([
                'user_id' => $user->id,
                'customer_code' => $this->customerManagementService->nextCustomerCode(),
                'customer_type' => CustomerType::Retail->value,
                'registration_source' => RegistrationSource::Whatsapp->value,
                'preferred_contact_method' => ContactChannel::Whatsapp->value,
            ]);

            CustomerPreference::create([
                'customer_profile_id' => $profile->id,
                'preferred_channel' => ContactChannel::Whatsapp->value,
            ]);

            return $profile->fresh(['user']);
        });
    }

    /**
     * Retrieve customer-safe profile payload (no internal notes, no audit logs).
     *
     * @return array<string, mixed>
     *
     * @throws AuthorizationException
     */
    public function getCustomerProfilePayload(User $customer): array
    {
        $profile = $customer->customerProfile()->with(['preference', 'defaultAddress'])->firstOrFail();

        if ($profile->user_id !== $customer->id) {
            throw new AuthorizationException('Access denied.');
        }

        return [
            'customer_code' => $profile->customer_code,
            'name' => $customer->name,
            'email' => $customer->email,
            'mobile_number' => $customer->mobile_number,
            'alternate_mobile_number' => $profile->alternate_mobile_number,
            'preferred_contact_method' => $profile->preferred_contact_method?->value,
            'date_of_birth' => $profile->date_of_birth?->format('Y-m-d'),
            'preferences' => $profile->preference?->only([
                'preferred_channel',
                'order_updates_email',
                'order_updates_sms',
                'order_updates_whatsapp',
                'marketing_email_consent',
                'marketing_sms_consent',
                'marketing_whatsapp_consent',
                'default_delivery_instructions',
            ]),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updateOwnProfile(User $customer, array $data): CustomerProfile
    {
        $profile = $customer->customerProfile()->firstOrFail();

        return $this->customerManagementService->updateCustomer($customer, $profile, [
            'name' => $data['name'] ?? $customer->name,
            'email' => $data['email'] ?? $customer->email,
            'mobile_number' => $data['mobile_number'] ?? $customer->mobile_number,
            'alternate_mobile_number' => $data['alternate_mobile_number'] ?? $profile->alternate_mobile_number,
            'preferred_contact_method' => $data['preferred_contact_method'] ?? $profile->preferred_contact_method?->value,
            'date_of_birth' => array_key_exists('date_of_birth', $data)
                ? $data['date_of_birth']
                : $profile->date_of_birth?->format('Y-m-d'),
            // Never allow customers to escalate customer_type or registration_source
            'customer_type' => $profile->customer_type?->value,
            'registration_source' => $profile->registration_source?->value,
        ]);
    }

    /**
     * @return Collection<int, CustomerAddress>
     */
    public function listOwnAddresses(User $customer): Collection
    {
        $profile = $customer->customerProfile()->firstOrFail();

        return $profile->addresses()->orderByDesc('is_default')->latest('id')->get();
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function addOwnAddress(User $customer, array $data): CustomerAddress
    {
        $profile = $customer->customerProfile()->firstOrFail();

        return $this->addressService->addAddress($customer, $profile, $data);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updateOwnAddress(User $customer, CustomerAddress $address, array $data): CustomerAddress
    {
        return $this->addressService->updateAddress($customer, $address, $data);
    }

    /**
     * @throws AuthorizationException
     */
    public function setDefaultOwnAddress(User $customer, CustomerAddress $address): CustomerAddress
    {
        return $this->addressService->setDefault($customer, $address);
    }

    /**
     * @throws AuthorizationException
     */
    public function deleteOwnAddress(User $customer, CustomerAddress $address): void
    {
        $this->addressService->deleteAddress($customer, $address);
    }

    /**
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function updateOwnPreferences(User $customer, array $data): CustomerPreference
    {
        $profile = $customer->customerProfile()->firstOrFail();

        return $this->preferenceService->updatePreferences($customer, $profile, $data);
    }

    /**
     * Paginated order history for the authenticated customer only.
     *
     * @param  'all'|'active'|'delivered'|'cancelled'  $filter
     */
    public function listOwnOrders(User $customer, string $filter = 'all', string $search = '', int $perPage = 10): LengthAwarePaginator
    {
        $profile = $customer->customerProfile()->firstOrFail();

        $query = $this->ownedOrdersQuery($profile)
            ->with([
                'items.product.primaryImage',
                'payments' => static fn ($payments) => $payments->latest('id'),
                'statusHistories' => static fn ($histories) => $histories
                    ->where('dimension', 'order')
                    ->orderBy('id'),
            ])
            ->latest('id');

        $this->applyOrderFilter($query, $filter);
        $this->applyOrderSearch($query, $search);

        return $query->paginate($perPage);
    }

    /**
     * @return array{all: int, active: int, delivered: int, cancelled: int}
     */
    public function countOwnOrdersByFilter(User $customer): array
    {
        $profile = $customer->customerProfile()->firstOrFail();
        $base = $this->ownedOrdersQuery($profile);

        return [
            'all' => (clone $base)->count(),
            'active' => (clone $base)->whereIn('order_status', $this->activeOrderStatuses())->count(),
            'delivered' => (clone $base)->where('order_status', OrderStatus::Completed)->count(),
            'cancelled' => (clone $base)->whereIn('order_status', $this->cancelledOrderStatuses())->count(),
        ];
    }

    /**
     * Customer-scoped summary metrics for the storefront profile overview.
     *
     * @return array{
     *     fresh_dispatches_delivered: int,
     *     local_farm_spent_paise: int,
     *     native_produce_kg: null
     * }
     */
    public function profileSummaryStats(CustomerProfile $profile): array
    {
        $deliveredCount = Order::query()
            ->where('customer_profile_id', $profile->id)
            ->where('is_subscription', false)
            ->where('order_status', OrderStatus::Completed->value)
            ->where('delivery_status', OrderDeliveryStatus::Delivered->value)
            ->whereNull('cancelled_at')
            ->count();

        $capturedPaise = (int) OrderPayment::query()
            ->where('status', OrderPaymentRecordStatus::Paid->value)
            ->where('is_sandbox', false)
            ->whereNotNull('paid_at')
            ->whereHas('order', static function (Builder $query) use ($profile): void {
                $query->where('customer_profile_id', $profile->id)
                    ->where('is_subscription', false);
            })
            ->sum('captured_amount_paise');

        $refundedPaise = (int) OrderRefund::query()
            ->where('status', OrderRefundStatus::Processed->value)
            ->where('is_sandbox', false)
            ->whereNotNull('processed_at')
            ->whereHas('order', static function (Builder $query) use ($profile): void {
                $query->where('customer_profile_id', $profile->id);
            })
            ->sum('amount_paise');

        return [
            'fresh_dispatches_delivered' => $deliveredCount,
            'local_farm_spent_paise' => max(0, $capturedPaise - $refundedPaise),
            'native_produce_kg' => null,
        ];
    }

    /**
     * @throws AuthorizationException
     */
    public function findOwnOrder(User $customer, string $orderCode): Order
    {
        $profile = $customer->customerProfile()->firstOrFail();

        $order = $this->ownedOrdersQuery($profile)
            ->where('order_code', $orderCode)
            ->with([
                'items.product.primaryImage',
                'payments' => static fn ($payments) => $payments->latest('id'),
                'refunds' => static fn ($refunds) => $refunds
                    ->where('status', '!=', OrderRefundStatus::Rejected->value)
                    ->reorder('id'),
                'statusHistories' => static fn ($histories) => $histories
                    ->where('dimension', 'order')
                    ->orderBy('id'),
            ])
            ->first();

        if ($order === null) {
            throw new AuthorizationException('You are not allowed to view this order.');
        }

        return $order;
    }

    /**
     * @return Builder<Order>
     */
    private function ownedOrdersQuery(CustomerProfile $profile): Builder
    {
        return Order::query()->where('customer_profile_id', $profile->id);
    }

    /**
     * @param  Builder<Order>  $query
     * @param  'all'|'active'|'delivered'|'cancelled'  $filter
     */
    private function applyOrderFilter(Builder $query, string $filter): void
    {
        match ($filter) {
            'active' => $query->whereIn('order_status', $this->activeOrderStatuses()),
            'delivered' => $query->where('order_status', OrderStatus::Completed),
            'cancelled' => $query->whereIn('order_status', $this->cancelledOrderStatuses()),
            default => null,
        };
    }

    /**
     * @param  Builder<Order>  $query
     */
    private function applyOrderSearch(Builder $query, string $search): void
    {
        $term = trim($search);
        if ($term === '') {
            return;
        }

        $query->where(function (Builder $builder) use ($term): void {
            $builder->where('order_code', 'like', '%'.$term.'%')
                ->orWhereHas('items', function (Builder $items) use ($term): void {
                    $items->where('product_name_snapshot', 'like', '%'.$term.'%');
                });
        });
    }

    /**
     * @return list<OrderStatus>
     */
    private function activeOrderStatuses(): array
    {
        return [
            OrderStatus::PendingPayment,
            OrderStatus::Placed,
            OrderStatus::Confirmed,
            OrderStatus::Packing,
            OrderStatus::ReadyForDispatch,
        ];
    }

    /**
     * @return list<OrderStatus>
     */
    private function cancelledOrderStatuses(): array
    {
        return [
            OrderStatus::Cancelled,
            OrderStatus::ReturnPending,
            OrderStatus::ReturnedToStore,
        ];
    }
}
