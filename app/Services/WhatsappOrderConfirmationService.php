<?php

namespace App\Services;

use App\Enums\DeliverySlot;
use App\Enums\OrderPaymentStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\WhatsappOrderConfirmation;
use App\Models\WhatsappOrderLink;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends the short "order confirmed" WhatsApp text (a 24h session message) once per paid webview order.
 *
 * The whatsapp_order_confirmations row (unique per order) is claimed under a row lock before WhatsJet is
 * called, so replays and parallel workers can never send twice. Nothing here can touch the order itself.
 */
class WhatsappOrderConfirmationService
{
    /** A "sending" claim older than this is considered abandoned by a crashed worker. */
    private const STALE_CLAIM_MINUTES = 5;

    public function __construct(
        private readonly WhatsJetClient $whatsJet,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return string One of the WhatsappOrderConfirmation::STATUS_* values, or "busy" when another worker holds the claim.
     */
    public function send(int $orderId): string
    {
        $order = Order::query()->find($orderId);

        if ($order === null) {
            return WhatsappOrderConfirmation::STATUS_SKIPPED;
        }

        $claim = $this->claim($order);

        if ($claim === null) {
            return 'busy';
        }

        if ($claim->status !== WhatsappOrderConfirmation::STATUS_SENDING) {
            return $claim->status;
        }

        $outcome = WhatsJetClient::OUTCOME_UNREACHABLE;

        try {
            $outcome = $this->whatsJet->sendTextWithOutcome((string) $claim->phone, $this->messageFor($order));
        } catch (Throwable $exception) {
            Log::warning('WhatsApp order confirmation could not be sent.', [
                'order_id' => $order->id,
                'error' => class_basename($exception),
            ]);
        }

        return $this->settle($claim, $order, $outcome);
    }

    /**
     * Marks the confirmation permanently failed once the queue has given up retrying it.
     */
    public function markGaveUp(int $orderId, string $reason): void
    {
        $row = WhatsappOrderConfirmation::query()->where('order_id', $orderId)->first();

        if ($row === null || in_array($row->status, [WhatsappOrderConfirmation::STATUS_SENT, WhatsappOrderConfirmation::STATUS_FAILED], true)) {
            return;
        }

        $row->update([
            'status' => WhatsappOrderConfirmation::STATUS_FAILED,
            'failure_reason' => mb_substr($reason, 0, 191),
            'failed_at' => now(),
        ]);
    }

    public function messageFor(Order $order): string
    {
        $slot = DeliverySlot::tryFrom((string) $order->delivery_slot)?->label();
        $date = $order->scheduled_delivery_date?->format('D, j M Y') ?? '';

        return sprintf(
            "Thank you! Your %s order %s is confirmed.\nTotal paid: %s\nDelivery: %s%s",
            brand()->name(),
            $order->order_code,
            $this->formatRupees((int) $order->payable_amount_paise),
            $date,
            $slot !== null ? ' ('.$slot.')' : '',
        );
    }

    private function claim(Order $order): ?WhatsappOrderConfirmation
    {
        try {
            WhatsappOrderConfirmation::query()->firstOrCreate(
                ['order_id' => $order->id],
                [
                    'customer_profile_id' => $order->customer_profile_id,
                    'phone' => $this->whatsappPhoneFor($order),
                    'status' => WhatsappOrderConfirmation::STATUS_PENDING,
                ],
            );
        } catch (UniqueConstraintViolationException) {
            // A parallel worker created the row first; the lock below serialises the rest.
        }

        return DB::transaction(function () use ($order): ?WhatsappOrderConfirmation {
            $row = WhatsappOrderConfirmation::query()->where('order_id', $order->id)->lockForUpdate()->firstOrFail();

            if (in_array($row->status, [
                WhatsappOrderConfirmation::STATUS_SENT,
                WhatsappOrderConfirmation::STATUS_FAILED,
                WhatsappOrderConfirmation::STATUS_SKIPPED,
            ], true)) {
                return $row;
            }

            if ($row->status === WhatsappOrderConfirmation::STATUS_SENDING
                && $row->claimed_at !== null
                && $row->claimed_at->gt(now()->subMinutes(self::STALE_CLAIM_MINUTES))) {
                return null;
            }

            if ($order->payment_status !== OrderPaymentStatus::Paid || $order->order_status === OrderStatus::Cancelled) {
                $row->update(['status' => WhatsappOrderConfirmation::STATUS_SKIPPED, 'failure_reason' => 'order_not_confirmed']);

                return $row;
            }

            if (blank($row->phone)) {
                $row->update(['phone' => $this->whatsappPhoneFor($order)]);
            }

            if (blank($row->phone)) {
                $row->update(['status' => WhatsappOrderConfirmation::STATUS_SKIPPED, 'failure_reason' => 'no_whatsapp_number']);

                return $row;
            }

            $row->update([
                'status' => WhatsappOrderConfirmation::STATUS_SENDING,
                'attempts' => $row->attempts + 1,
                'claimed_at' => now(),
            ]);

            return $row;
        }, 5);
    }

    private function settle(WhatsappOrderConfirmation $claim, Order $order, string $outcome): string
    {
        $update = match ($outcome) {
            WhatsJetClient::OUTCOME_SENT => [
                'status' => WhatsappOrderConfirmation::STATUS_SENT,
                'sent_at' => now(),
                'failure_reason' => null,
            ],
            WhatsJetClient::OUTCOME_REJECTED => [
                'status' => WhatsappOrderConfirmation::STATUS_FAILED,
                'failed_at' => now(),
                'failure_reason' => 'whatsjet_rejected',
            ],
            default => [
                'status' => WhatsappOrderConfirmation::STATUS_PENDING,
                'failure_reason' => 'whatsjet_unreachable',
            ],
        };

        $claim->update($update);

        $this->auditLogger->log(
            action: 'whatsapp.order_confirmation_'.$outcome,
            subject: $order,
            targetLabel: $order->order_code,
            newState: ['status' => $update['status'], 'attempts' => $claim->attempts],
        );

        return $update['status'];
    }

    private function whatsappPhoneFor(Order $order): ?string
    {
        $phone = WhatsappOrderLink::query()
            ->where('customer_profile_id', $order->customer_profile_id)
            ->orderByDesc('last_used_at')
            ->orderByDesc('id')
            ->value('phone');

        return is_string($phone) && $phone !== '' ? $phone : null;
    }

    private function formatRupees(int $paise): string
    {
        $abs = abs($paise);

        return ($paise < 0 ? '-' : '').'₹'.($abs % 100 === 0 ? number_format(intdiv($abs, 100)) : number_format($abs / 100, 2));
    }
}
