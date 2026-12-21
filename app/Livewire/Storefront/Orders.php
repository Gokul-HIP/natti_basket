<?php

namespace App\Livewire\Storefront;

use App\Enums\OrderRefundStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderRefund;
use App\Services\CartService;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\CustomerPortalService;
use App\Services\StorefrontCatalogueService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Orders extends Component
{
    use WithPagination;

    public string $filter = 'all';

    public string $search = '';

    public ?string $viewingOrderCode = null;

    public function mount(?string $orderCode = null): void
    {
        if (! Auth::check()) {
            $this->redirect(route('login', ['redirect' => route('storefront.orders')]), navigate: false);

            return;
        }

        if (Auth::user()?->customerProfile === null) {
            $this->redirect(route('login', ['redirect' => route('storefront.orders')]), navigate: false);

            return;
        }

        if (is_string($orderCode) && $orderCode !== '') {
            $this->openOrder($orderCode);

            return;
        }

        $sessionCode = trim((string) session()->pull('storefront.open_order_code', ''));
        if ($sessionCode !== '') {
            $this->openOrder($sessionCode);
        }
    }

    public function updatingFilter(): void
    {
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function setFilter(string $filter): void
    {
        if (! in_array($filter, ['all', 'active', 'delivered', 'cancelled'], true)) {
            return;
        }

        $this->filter = $filter;
        $this->resetPage();
    }

    public function clearFilters(): void
    {
        $this->filter = 'all';
        $this->search = '';
        $this->resetPage();
    }

    public function openOrder(string $orderCode): void
    {
        $user = Auth::user();
        if ($user === null) {
            return;
        }

        try {
            app(CustomerPortalService::class)->findOwnOrder($user, $orderCode);
            $this->viewingOrderCode = $orderCode;
        } catch (AuthorizationException) {
            $this->viewingOrderCode = null;
            abort(403);
        }
    }

    public function closeOrder(): void
    {
        $this->viewingOrderCode = null;

        if (request()->routeIs('storefront.orders.show')) {
            $this->redirect(route('storefront.orders'), navigate: true);
        }
    }

    public function render(
        CustomerPortalService $portal,
        StorefrontCatalogueService $catalogue,
        CheckoutPaymentAttemptService $checkoutAttempts,
        CartService $carts,
    ): View {
        $user = Auth::user();
        $orders = null;
        $counts = ['all' => 0, 'active' => 0, 'delivered' => 0, 'cancelled' => 0];
        $detail = null;
        $paymentRecoveryAttempts = collect();
        $paymentRecoverySummary = null;
        $paymentRecoveryPayablePaise = 0;

        if ($user?->customerProfile !== null) {
            $counts = $portal->countOwnOrdersByFilter($user);
            $orders = $portal->listOwnOrders($user, $this->filter, $this->search, 10);
            $paymentRecoveryAttempts = $checkoutAttempts->recoverableAttemptsFor($user);
            if ($paymentRecoveryAttempts->isNotEmpty()) {
                $paymentRecoverySummary = $carts->summarizeForUser($user);
                $latest = $paymentRecoveryAttempts->first();
                $paymentRecoveryPayablePaise = (int) ($latest->amount_paise ?? 0);
            }

            if ($this->viewingOrderCode !== null) {
                try {
                    $detail = $portal->findOwnOrder($user, $this->viewingOrderCode);
                } catch (AuthorizationException) {
                    $this->viewingOrderCode = null;
                    abort(403);
                }
            }
        }

        return view('storefrontend.pages.orders', [
            'orders' => $orders,
            'counts' => $counts,
            'detail' => $detail,
            'catalogue' => $catalogue,
            'paymentRecoveryAttempts' => $paymentRecoveryAttempts,
            'paymentRecoverySummary' => $paymentRecoverySummary,
            'paymentRecoveryPayablePaise' => $paymentRecoveryPayablePaise,
            'filters' => [
                ['id' => 'all', 'label' => 'All Orders'],
                ['id' => 'active', 'label' => 'Active & Out for Delivery'],
                ['id' => 'delivered', 'label' => 'Delivered'],
                ['id' => 'cancelled', 'label' => 'Cancelled'],
            ],
        ])->layout('storefrontend.layouts.app', [
            'title' => 'My Orders — '.brand()->name(),
            'description' => 'Track and manage your recent farm-to-kitchen harvest orders.',
            'bodyClass' => 'page-body page-orders',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'account-hub',
            ],
            'pageScript' => 'orders',
            'robots' => 'noindex',
        ]);
    }

    public static function formatPaise(int $paise): string
    {
        $rupees = $paise / 100;

        return '₹'.number_format($rupees, fmod($rupees, 1.0) === 0.0 ? 0 : 2);
    }

    /**
     * @return list<array{label: string, state: string, at: ?string}>
     */
    public static function popupProgressSteps(Order $order): array
    {
        if (self::isCancelledOrder($order)) {
            return [[
                'label' => 'Cancelled',
                'state' => 'cancelled',
                'at' => $order->cancelled_at?->timezone(config('app.timezone'))->format('d M • h:i A'),
            ]];
        }

        $status = $order->order_status?->value ?? 'placed';
        $delivery = $order->delivery_status?->value ?? 'pending';

        $stageIndex = match (true) {
            $status === 'completed' || $delivery === 'delivered' => 4,
            $delivery === 'out_for_delivery' => 3,
            $status === 'packing' || $status === 'ready_for_dispatch' => 2,
            $status === 'confirmed' => 1,
            default => 0,
        };

        $tz = config('app.timezone');
        $placedAt = ($order->placed_at ?? $order->created_at)?->timezone($tz)->format('d M • h:i A');
        $confirmedAt = $order->confirmed_at?->timezone($tz)->format('d M • h:i A');
        $packedAt = $order->packed_at?->timezone($tz)->format('d M • h:i A');
        $dispatchedAt = $order->dispatched_at?->timezone($tz)->format('d M • h:i A');
        $deliveredAt = $order->delivered_at?->timezone($tz)->format('d M • h:i A');

        $defs = [
            ['label' => 'Placed', 'at' => $placedAt],
            ['label' => 'Confirmed', 'at' => $confirmedAt],
            ['label' => 'Packed', 'at' => $packedAt],
            ['label' => 'Out for delivery', 'at' => $dispatchedAt],
            ['label' => 'Delivered', 'at' => $deliveredAt],
        ];

        $steps = [];
        foreach ($defs as $i => $def) {
            $state = $i < $stageIndex ? 'done' : ($i === $stageIndex ? ($stageIndex === 4 ? 'done' : 'current') : 'upcoming');
            $steps[] = [
                'label' => $def['label'],
                'state' => $state,
                'at' => $i <= $stageIndex ? $def['at'] : null,
            ];
        }

        return $steps;
    }

    public static function packageLabel(OrderItem $item): string
    {
        $orderedQty = rtrim(rtrim(number_format((float) $item->quantity, 3, '.', ''), '0'), '.');
        $unitQty = $item->unit_quantity_snapshot;
        $uom = (string) ($item->unit_of_measure_snapshot ?? '');
        $pack = trim(($unitQty !== null ? (string) $unitQty.' ' : '').$uom);

        if ($pack !== '') {
            return $orderedQty.' × '.$pack;
        }

        return $orderedQty;
    }

    public static function itemImageUrl(OrderItem $item, StorefrontCatalogueService $catalogue): ?string
    {
        $path = $item->product?->primaryImage?->path;

        return $catalogue->publicImageUrl($path);
    }

    /**
     * @param  array<string, mixed>|null  $snapshot
     */
    public static function formatAddressSnapshot(?array $snapshot): string
    {
        if ($snapshot === null || $snapshot === []) {
            return 'Delivery address unavailable';
        }

        $parts = array_filter([
            $snapshot['address_line_1'] ?? null,
            $snapshot['address_line_2'] ?? null,
            $snapshot['area_name'] ?? null,
            $snapshot['city_name'] ?? null,
            isset($snapshot['pincode']) ? (string) $snapshot['pincode'] : null,
        ], static fn ($value): bool => is_string($value) && trim($value) !== '');

        return implode(', ', $parts);
    }

    public static function statusPillClass(Order $order): string
    {
        return match ($order->order_status?->badgeColor()) {
            'success' => 'status-pill--delivered',
            'danger' => 'status-pill--cancelled',
            default => 'status-pill--active',
        };
    }

    public static function isActiveOrder(Order $order): bool
    {
        return in_array($order->order_status, [
            OrderStatus::PendingPayment,
            OrderStatus::Placed,
            OrderStatus::Confirmed,
            OrderStatus::Packing,
            OrderStatus::ReadyForDispatch,
        ], true);
    }

    public static function isCancelledOrder(Order $order): bool
    {
        return in_array($order->order_status, [
            OrderStatus::Cancelled,
            OrderStatus::ReturnPending,
            OrderStatus::ReturnedToStore,
        ], true);
    }

    public static function paymentMethodLabel(Order $order): ?string
    {
        $payment = $order->payments->first();
        if ($payment === null) {
            return null;
        }

        $method = $payment->payment_method;

        return is_object($method) && method_exists($method, 'label')
            ? $method->label()
            : (string) $method;
    }

    /**
     * Shopper-safe refund timeline built from refund timestamps only (no gateway data or internal ids).
     *
     * @return list<array{label: string, at: string|null}>
     */
    public static function refundTimeline(OrderRefund $refund): array
    {
        $tz = config('app.timezone');

        $steps = [['label' => 'Refund requested', 'at' => $refund->created_at?->timezone($tz)->format('d M, h:i A')]];

        if ($refund->processing_started_at !== null || $refund->status !== OrderRefundStatus::Pending) {
            $steps[] = ['label' => 'Refund processing', 'at' => ($refund->processing_started_at ?? $refund->approved_at)?->timezone($tz)->format('d M, h:i A')];
        }

        if ($refund->status === OrderRefundStatus::Processed) {
            $steps[] = ['label' => 'Refunded to '.strtolower($refund->destination->label()), 'at' => $refund->processed_at?->timezone($tz)->format('d M, h:i A')];
        }

        return $steps;
    }

    /**
     * Real order-status history steps only (no fabricated tracker events).
     *
     * @return Collection<int, array{label: string, at: string|null}>
     */
    public static function orderProgressSteps(Order $order): Collection
    {
        return $order->statusHistories
            ->filter(static fn ($history): bool => (string) $history->dimension === 'order')
            ->map(static function ($history): array {
                $status = OrderStatus::tryFrom((string) $history->to_status);

                return [
                    'label' => $status?->label() ?? (string) $history->to_status,
                    'at' => $history->created_at?->timezone(config('app.timezone'))->format('d M, h:i A'),
                ];
            })
            ->values();
    }
}
