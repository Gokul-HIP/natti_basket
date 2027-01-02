<?php

namespace App\Livewire\Admin\Subscriptions;

use App\Models\AdminAuditLog;
use App\Models\LocalStore;
use App\Models\Subscription;
use App\Models\SubscriptionPause;
use App\Services\AuditLogger;
use App\Services\SubscriptionScheduleService;
use App\Services\SubscriptionStartDateResolver;
use App\Services\SubscriptionStatusService;
use App\Services\SubscriptionStoreAssignmentService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Show extends Component
{
    public Subscription $subscription;

    public string $selectedStoreId = '';

    public bool $overrideAnyStore = false;

    public string $vacFromDate = '';

    public string $vacToDate = '';

    public string $vacChannel = 'phone';

    public string $vacNote = '';

    public bool $vacOverrideCutoff = false;

    public string $selectedSlotId = '';

    public function mount(Subscription $subscription, SubscriptionStartDateResolver $startDates): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $this->subscription = $subscription->load(['slot', 'localStore', 'deliveryPartner', 'address.areaRecord', 'pauses']);
        $this->selectedStoreId = $this->subscription->local_store_id !== null ? (string) $this->subscription->local_store_id : '';
        $this->selectedSlotId = $this->subscription->delivery_slot_id !== null ? (string) $this->subscription->delivery_slot_id : '';
        $earliest = $startDates->earliestNoticeDate()->toDateString();
        $this->vacFromDate = $earliest;
        $this->vacToDate = $earliest;
    }

    public function changeSlot(SubscriptionScheduleService $scheduleService): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $this->validate([
            'selectedSlotId' => ['required', 'integer', 'exists:subscription_slots,id'],
        ]);

        $newSlot = \App\Models\SubscriptionSlot::query()->findOrFail((int) $this->selectedSlotId);

        try {
            $res = $scheduleService->changeSlot($this->subscription, $newSlot, auth()->user(), 'admin');
        } catch (ValidationException $e) {
            $this->addError('slot', collect($e->errors())->flatten()->first() ?? 'Cannot change slot.');

            return;
        }

        $this->subscription = $this->subscription->fresh(['slot', 'localStore', 'deliveryPartner', 'address.areaRecord', 'pauses']);
        session()->flash('subscription_show_status', "Delivery slot updated to {$newSlot->name} effective {$res['effective_date']} ({$res['updated_rows']} future rows updated).");
    }

    public function addVacation(SubscriptionScheduleService $scheduleService): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $this->validate([
            'vacFromDate' => ['required', 'date_format:Y-m-d'],
            'vacToDate' => ['required', 'date_format:Y-m-d'],
            'vacChannel' => ['required', 'in:phone,whatsapp,other'],
            'vacNote' => ['nullable', 'string', 'max:255'],
            'vacOverrideCutoff' => ['boolean'],
        ]);

        try {
            $pause = $scheduleService->applyPause(
                subscription: $this->subscription,
                fromDate: CarbonImmutable::parse($this->vacFromDate, 'Asia/Kolkata'),
                toDate: CarbonImmutable::parse($this->vacToDate, 'Asia/Kolkata'),
                requestedBy: 'admin',
                actorUserId: auth()->id(),
                channel: $this->vacChannel,
                note: $this->vacNote ?: null,
                overrideCutoff: $this->vacOverrideCutoff,
            );
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError('vacation', $messages[0] ?? 'Cannot add vacation.');
            }

            return;
        }

        app(AuditLogger::class)->log(
            action: 'subscription.vacation_added',
            targetLabel: "subscription:{$this->subscription->id}",
            newState: [
                'pause_id' => $pause->id,
                'from_date' => $pause->from_date->toDateString(),
                'to_date' => $pause->to_date->toDateString(),
                'days' => $pause->days,
                'channel' => $pause->channel,
                'note' => $pause->note,
                'override_cutoff' => $this->vacOverrideCutoff,
            ],
        );

        $this->subscription = $this->subscription->fresh(['slot', 'localStore', 'deliveryPartner', 'address.areaRecord', 'pauses']);
        $this->vacNote = '';
        session()->flash('subscription_show_status', "Vacation added ({$pause->from_date->format('d M')} – {$pause->to_date->format('d M')}).");
    }

    public function cancelVacation(int $pauseId, SubscriptionScheduleService $scheduleService): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $pause = SubscriptionPause::query()
            ->where('id', $pauseId)
            ->where('subscription_id', $this->subscription->id)
            ->firstOrFail();

        try {
            $updated = $scheduleService->cancelPause(
                pause: $pause,
                overrideCutoff: true,
                actorUserId: auth()->id(),
                actorType: 'admin',
            );
        } catch (ValidationException $e) {
            $this->addError('vacation', collect($e->errors())->flatten()->first() ?? 'Cannot cancel vacation.');

            return;
        }

        app(AuditLogger::class)->log(
            action: 'subscription.vacation_cancelled',
            targetLabel: "subscription:{$this->subscription->id}",
            newState: ['pause_id' => $updated->id, 'override_cutoff' => true],
        );

        $this->subscription = $this->subscription->fresh(['slot', 'localStore', 'deliveryPartner', 'address.areaRecord', 'pauses']);
        session()->flash('subscription_show_status', 'Vacation cancelled and delivery schedule restored.');
    }

    public function reassignStore(SubscriptionStoreAssignmentService $assigner): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $this->validate([
            'selectedStoreId' => ['required', 'integer', 'exists:local_stores,id'],
        ]);

        $store = LocalStore::query()->findOrFail((int) $this->selectedStoreId);

        try {
            $this->subscription = $assigner->manualAssign(
                $this->subscription,
                $store,
                auth()->user(),
                $this->overrideAnyStore,
            )->load(['slot', 'localStore', 'deliveryPartner', 'address.areaRecord', 'pauses']);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $key => $messages) {
                $this->addError($key, $messages[0] ?? 'Cannot assign store.');
            }

            return;
        }

        session()->flash('subscription_show_status', "Assigned store to {$store->name} (manual).");
    }

    public function createOrderNow(int $deliveryId, \App\Services\SubscriptionDailyOrderService $dailyOrderService): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $delivery = \App\Models\SubscriptionDelivery::query()
            ->where('id', $deliveryId)
            ->where('subscription_id', $this->subscription->id)
            ->firstOrFail();

        try {
            $order = $dailyOrderService->createOrderForSingleDelivery($delivery, auth()->user());
        } catch (\Throwable $e) {
            $this->addError('delivery_order', mb_substr($e->getMessage() ?: 'Could not create order.', 0, 200));

            return;
        }

        if ($order !== null) {
            app(AuditLogger::class)->log(
                action: 'subscription.order_created_manually',
                targetLabel: "subscription:{$this->subscription->id}",
                newState: [
                    'delivery_id' => $delivery->id,
                    'delivery_date' => $delivery->delivery_date->toDateString(),
                    'order_id' => $order->id,
                    'order_code' => $order->order_code,
                ],
            );
            session()->flash('subscription_show_status', "Order {$order->order_code} is ready for {$delivery->delivery_date->format('d M Y')}.");
        }
    }

    public function render(SubscriptionStoreAssignmentService $assigner): View
    {
        $serviceAreaId = $this->subscription->address?->service_area_id;
        $storeCollection = $this->overrideAnyStore
            ? LocalStore::query()->where('is_active', true)->orderBy('name')->get()
            : $assigner->coveringStoresForServiceArea($serviceAreaId);

        $deliveries = $this->subscription->deliveries()
            ->with(['slot', 'localStore', 'order:id,order_code,created_at'])
            ->orderBy('delivery_date')
            ->get();

        $todayIst = \Carbon\CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $tomorrowIst = $todayIst->addDay();
        $canViewOrders = (bool) auth()->user()?->can('orders.view');

        $auditLogs = AdminAuditLog::query()
            ->where('target_label', "subscription:{$this->subscription->id}")
            ->latest('id')
            ->limit(25)
            ->get();

        $slotOptions = \App\Models\SubscriptionSlot::query()
            ->where('is_active', true)
            ->whereNotNull('order_slot')
            ->orderBy('sort_order')
            ->get()
            ->mapWithKeys(fn ($s) => [$s->id => $s->name.' ('.$s->displayWindow().')'])
            ->all();

        return view('livewire.admin.subscriptions.show', [
            'subscription' => $this->subscription,
            'effectiveStatus' => app(SubscriptionStatusService::class)->effectiveStatus($this->subscription),
            'storeOptions' => $storeCollection->pluck('name', 'id')->all(),
            'slotOptions' => $slotOptions,
            'deliveries' => $deliveries,
            'auditLogs' => $auditLogs,
            'todayIstStr' => $todayIst->toDateString(),
            'tomorrowIstStr' => $tomorrowIst->toDateString(),
            'canViewOrders' => $canViewOrders,
            'dailyOrderService' => app(\App\Services\SubscriptionDailyOrderService::class),
        ])->layout('layouts.admin', [
            'title' => "Subscription #{$this->subscription->id}",
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Subscriptions', 'url' => route('admin.subscriptions.index')],
                ['label' => "#{$this->subscription->id}"],
            ],
        ]);
    }
}
