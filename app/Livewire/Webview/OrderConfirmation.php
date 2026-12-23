<?php

namespace App\Livewire\Webview;

use App\Enums\CheckoutPaymentAttemptStatus;
use App\Enums\DeliverySlot;
use App\Enums\OrderStatus;
use App\Livewire\Webview\Concerns\InteractsWithWebview;
use App\Models\CheckoutPaymentAttempt;
use App\Models\Order;
use App\Services\CartService;
use App\Services\CashbackSettings;
use App\Services\CheckoutPaymentAttemptService;
use App\Services\ReferralService;
use App\Services\WebviewCheckoutPaymentService;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Owner-only order confirmation for the webview. The reference in the URL is the opaque payment attempt
 * reference (or the customer's own order code); numeric ids never appear. While the Razorpay webhook has
 * not finalized the payment yet, the page reports "confirming your payment" and refreshes itself.
 */
class OrderConfirmation extends Component
{
    use InteractsWithWebview;

    public const STATE_CONFIRMED = 'confirmed';

    public const STATE_PENDING = 'pending';

    public const STATE_REFUNDING = 'refunding';

    public const STATE_FAILED = 'failed';

    public const STATE_NOT_COMPLETED = 'not_completed';

    /** Minutes after which an attempt that never received a payment stops showing "confirming". */
    private const PENDING_WINDOW_MINUTES = 20;

    public string $publicReference = '';

    public function mount(string $publicReference): void
    {
        $this->publicReference = $publicReference;

        $resolved = $this->resolve();

        if ($resolved['attempt'] === null && $resolved['order'] === null) {
            abort(404);
        }
    }

    public function render(CartService $carts): View
    {
        $user = $this->webviewUser();
        $resolved = $this->resolve();
        $attempt = $resolved['attempt'];
        $order = $resolved['order'];

        if ($attempt === null && $order === null) {
            abort(404);
        }

        $state = $this->stateFor($attempt, $order);
        $slotLabel = $order !== null
            ? (DeliverySlot::tryFrom((string) $order->delivery_slot)?->label() ?? (string) $order->delivery_slot)
            : null;

        $cashbackPopupPaise = $state === self::STATE_CONFIRMED && $order !== null && CashbackSettings::enabled()
            ? (int) $order->items->sum('cashback_paise')
            : 0;

        $referralNotice = $state === self::STATE_CONFIRMED && $order !== null
            ? app(ReferralService::class)->confirmationNoticeFor($user)
            : null;
        $styles = $cashbackPopupPaise > 0 ? ['pages', 'account-hub', 'cashback'] : ['pages', 'account-hub'];
        if ($referralNotice !== null) {
            $styles[] = 'referral';
        }

        return view('webview.pages.order-confirmation', [
            'referralNotice' => $referralNotice,
            'state' => $state,
            'attempt' => $attempt,
            'order' => $order,
            'slotLabel' => $slotLabel,
            'address' => $order?->delivery_address_snapshot ?? [],
            'cashbackPopupPaise' => $cashbackPopupPaise,
        ])->layout('webview.layouts.app', [
            'title' => 'Order Confirmation — '.brand()->name(),
            'bodyClass' => 'page-confirm',
            'styles' => $styles,
            'scripts' => $cashbackPopupPaise > 0 ? ['cashback-popup'] : [],
            'showSearch' => false,
            'showFooter' => true,
            'cartCount' => $carts->totalQuantityForUser($user),
        ]);
    }

    /**
     * @return array{attempt: ?CheckoutPaymentAttempt, order: ?Order}
     */
    private function resolve(): array
    {
        $user = $this->webviewUser();
        $profileId = (int) $user->customerProfile?->id;

        $attempt = app(WebviewCheckoutPaymentService::class)->attemptFor($user, $this->publicReference);
        $order = $attempt?->order_id !== null
            ? Order::query()->with(['items', 'refunds'])->whereKey($attempt->order_id)->where('customer_profile_id', $profileId)->first()
            : null;

        if ($attempt === null) {
            $order = Order::query()
                ->with(['items', 'refunds'])
                ->where('order_code', $this->publicReference)
                ->where('customer_profile_id', $profileId)
                ->first();
        }

        return ['attempt' => $attempt, 'order' => $order];
    }

    private function stateFor(?CheckoutPaymentAttempt $attempt, ?Order $order): string
    {
        if ($order !== null) {
            $refundQueued = $order->refunds->contains(
                fn ($refund): bool => in_array($refund->trigger_type, ['reservation_failure', 'payment_mismatch'], true),
            );

            return $refundQueued || $order->order_status === OrderStatus::Cancelled
                ? self::STATE_REFUNDING
                : self::STATE_CONFIRMED;
        }

        if ($attempt === null) {
            return self::STATE_FAILED;
        }

        if (in_array($attempt->failure_code, CheckoutPaymentAttemptService::UNFULFILLED_FAILURE_CODES, true)) {
            return self::STATE_REFUNDING;
        }

        if ($attempt->status === CheckoutPaymentAttemptStatus::Failed) {
            return self::STATE_FAILED;
        }

        $stale = $attempt->razorpay_payment_id === null
            && $attempt->created_at !== null
            && $attempt->created_at->lt(now()->subMinutes(self::PENDING_WINDOW_MINUTES));

        if ($attempt->status === CheckoutPaymentAttemptStatus::Superseded || $stale) {
            return self::STATE_NOT_COMPLETED;
        }

        return self::STATE_PENDING;
    }
}
