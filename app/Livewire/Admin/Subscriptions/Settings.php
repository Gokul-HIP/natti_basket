<?php

namespace App\Livewire\Admin\Subscriptions;

use App\Enums\DeliverySlot;
use App\Models\SubscriptionHoliday;
use App\Models\SubscriptionPriceTier;
use App\Models\SubscriptionSlot;
use App\Services\AuditLogger;
use App\Services\SubscriptionScheduleService;
use App\Services\SubscriptionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Component;

class Settings extends Component
{
    // General settings
    public bool $enabled = false;

    public string $planDays = '30';

    public bool $deliveryChargeEnabled = false;

    public string $deliveryChargeRupees = '0';

    public string $weekStartDay = '1';

    public string $sameDayCutoffTime = '';

    public string $noticeCutoffTime = '20:00';

    public string $maxPauseDays = '';

    public bool $autoAssignStore = true;

    // Price tier form
    public string $tierMembers = '';

    public string $tierPriceRupees = '';

    public bool $tierIsActive = true;

    // Delivery slot form
    public ?int $editingSlotId = null;

    public string $slotName = '';

    public string $slotOrderSlot = '';

    public string $slotStartsAt = '07:00';

    public string $slotEndsAt = '09:00';

    public string $slotCapacity = '';

    public string $slotSortOrder = '0';

    public bool $slotIsActive = true;

    public bool $embedded = false;

    // Holiday form
    public string $holidayDate = '';

    public string $holidayReason = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $this->loadSettings();
    }

    public function saveSettings(SubscriptionSettings $settings): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $validated = $this->validate([
            'enabled' => ['boolean'],
            'planDays' => ['required', 'integer', 'min:1', 'max:365'],
            'deliveryChargeEnabled' => ['boolean'],
            'deliveryChargeRupees' => ['required', 'numeric', 'min:0'],
            'weekStartDay' => ['required', 'integer', 'min:1', 'max:7'],
            'sameDayCutoffTime' => ['nullable', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'noticeCutoffTime' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'maxPauseDays' => ['nullable', 'integer', 'min:1', 'max:365'],
            'autoAssignStore' => ['boolean'],
        ], [
            'sameDayCutoffTime.regex' => 'Enter time as HH:MM (24-hour format), or leave blank.',
            'noticeCutoffTime.regex' => 'Enter time as HH:MM (24-hour format).',
        ]);

        $deliveryChargePaise = (int) round(((float) $validated['deliveryChargeRupees']) * 100);

        $settings->update(auth()->user(), [
            'enabled' => (bool) $validated['enabled'],
            'plan_days' => (int) $validated['planDays'],
            'delivery_charge_enabled' => (bool) $validated['deliveryChargeEnabled'],
            'delivery_charge_amount_paise' => $deliveryChargePaise,
            'week_start_day' => (int) $validated['weekStartDay'],
            'same_day_cutoff_time' => $validated['sameDayCutoffTime'] ?? '',
            'notice_cutoff_time' => $validated['noticeCutoffTime'],
            'max_pause_days' => $validated['maxPauseDays'] === '' ? null : $validated['maxPauseDays'],
            'auto_assign_store' => (bool) $validated['autoAssignStore'],
        ]);

        $this->loadSettings();
        $this->dispatch('subscriptions-settings-updated');
        session()->flash('subscription_settings_status', 'Subscription settings saved.');
    }

    public function saveTier(): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $validated = $this->validate([
            'tierMembers' => ['required', 'integer', 'min:1', 'max:50'],
            'tierPriceRupees' => ['required', 'numeric', 'min:0'],
            'tierIsActive' => ['boolean'],
        ]);

        $members = (int) $validated['tierMembers'];
        $pricePaise = (int) round(((float) $validated['tierPriceRupees']) * 100);

        $tier = SubscriptionPriceTier::query()->updateOrCreate(
            ['members' => $members],
            [
                'price_paise' => $pricePaise,
                'is_active' => (bool) $validated['tierIsActive'],
            ],
        );

        app(AuditLogger::class)->log(
            action: 'subscription.price_tier_saved',
            targetLabel: "members:{$tier->members}",
            newState: [
                'members' => $tier->members,
                'price_paise' => $tier->price_paise,
                'is_active' => $tier->is_active,
            ],
        );

        $this->tierMembers = '';
        $this->tierPriceRupees = '';
        $this->tierIsActive = true;

        session()->flash('subscription_tiers_status', "Saved pricing for {$members} member(s).");
    }

    public function toggleTier(int $tierId): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $tier = SubscriptionPriceTier::query()->findOrFail($tierId);
        $tier->is_active = ! $tier->is_active;
        $tier->save();
    }

    public function deleteTier(int $tierId): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $tier = SubscriptionPriceTier::query()->findOrFail($tierId);
        $members = $tier->members;
        $tier->delete();

        app(AuditLogger::class)->log(
            action: 'subscription.price_tier_deleted',
            targetLabel: "members:{$members}",
        );

        session()->flash('subscription_tiers_status', "Removed pricing tier for {$members} member(s).");
    }

    public function saveSlot(): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $validated = $this->validate([
            'slotName' => ['required', 'string', 'max:80'],
            'slotOrderSlot' => [
                'nullable',
                Rule::in(array_keys(DeliverySlot::options())),
                Rule::unique('subscription_slots', 'order_slot')->ignore($this->editingSlotId),
            ],
            'slotStartsAt' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'slotEndsAt' => ['required', 'regex:/^(?:[01]\d|2[0-3]):[0-5]\d$/'],
            'slotCapacity' => ['nullable', 'integer', 'min:1'],
            'slotSortOrder' => ['nullable', 'integer', 'min:0'],
            'slotIsActive' => ['boolean'],
        ], [
            'slotOrderSlot.unique' => 'That order delivery slot is already mapped to another subscription slot.',
        ]);

        if ($validated['slotEndsAt'] <= $validated['slotStartsAt']) {
            $this->addError('slotEndsAt', 'End time must be after start time.');

            return;
        }

        $orderSlot = ($validated['slotOrderSlot'] ?? '') !== '' ? $validated['slotOrderSlot'] : null;
        if ((bool) $validated['slotIsActive'] && $orderSlot === null) {
            $this->addError('slotOrderSlot', 'Map this slot to an Order slot before activating it.');

            return;
        }

        $payload = [
            'name' => trim($validated['slotName']),
            'order_slot' => $orderSlot,
            'starts_at' => $validated['slotStartsAt'],
            'ends_at' => $validated['slotEndsAt'],
            'capacity' => $validated['slotCapacity'] === '' || $validated['slotCapacity'] === null ? null : (int) $validated['slotCapacity'],
            'sort_order' => (int) ($validated['slotSortOrder'] ?? 0),
            'is_active' => (bool) $validated['slotIsActive'],
        ];

        if ($this->editingSlotId !== null) {
            $slot = SubscriptionSlot::query()->findOrFail($this->editingSlotId);
            $slot->update($payload);
        } else {
            $slot = SubscriptionSlot::query()->create($payload);
        }

        app(AuditLogger::class)->log(
            action: 'subscription.slot_saved',
            targetLabel: $slot->name,
            newState: $payload,
        );

        $this->resetSlotForm();
        session()->flash('subscription_slots_status', "Saved delivery slot \"{$slot->name}\".");
    }

    public function editSlot(int $slotId): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $slot = SubscriptionSlot::query()->findOrFail($slotId);
        $this->editingSlotId = $slot->id;
        $this->slotName = $slot->name;
        $this->slotOrderSlot = (string) ($slot->order_slot ?? '');
        $this->slotStartsAt = substr((string) $slot->starts_at, 0, 5);
        $this->slotEndsAt = substr((string) $slot->ends_at, 0, 5);
        $this->slotCapacity = $slot->capacity !== null ? (string) $slot->capacity : '';
        $this->slotSortOrder = (string) $slot->sort_order;
        $this->slotIsActive = (bool) $slot->is_active;
    }

    public function resetSlotForm(): void
    {
        $this->editingSlotId = null;
        $this->slotName = '';
        $this->slotOrderSlot = '';
        $this->slotStartsAt = '07:00';
        $this->slotEndsAt = '09:00';
        $this->slotCapacity = '';
        $this->slotSortOrder = '0';
        $this->slotIsActive = true;
    }

    public function toggleSlot(int $slotId): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $slot = SubscriptionSlot::query()->findOrFail($slotId);
        $slot->is_active = ! $slot->is_active;
        $slot->save();
    }

    public function deleteSlot(int $slotId): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        DB::transaction(function () use ($slotId): void {
            $slot = SubscriptionSlot::query()->findOrFail($slotId);
            $name = $slot->name;
            $slot->delete();

            app(AuditLogger::class)->log(
                action: 'subscription.slot_deleted',
                targetLabel: $name,
            );
        }, 5);

        if ($this->editingSlotId === $slotId) {
            $this->resetSlotForm();
        }

        session()->flash('subscription_slots_status', 'Delivery slot removed.');
    }

    public function addHoliday(SubscriptionScheduleService $scheduleService): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $validated = $this->validate([
            'holidayDate' => ['required', 'date_format:Y-m-d'],
            'holidayReason' => ['nullable', 'string', 'max:120'],
        ]);

        $date = CarbonImmutable::parse($validated['holidayDate'], 'Asia/Kolkata')->startOfDay();
        $affected = $scheduleService->applyHoliday($date, $validated['holidayReason'] ?: null);

        app(AuditLogger::class)->log(
            action: 'subscription.holiday_added',
            targetLabel: $date->toDateString(),
            newState: [
                'date' => $date->toDateString(),
                'reason' => $validated['holidayReason'] ?: null,
                'affected_subscriptions' => $affected,
            ],
        );

        $this->holidayDate = '';
        $this->holidayReason = '';
        session()->flash('subscription_holidays_status', "Holiday added for {$date->toDateString()}. Affected subscriptions: {$affected}.");
    }

    public function deleteHoliday(int $holidayId): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $holiday = SubscriptionHoliday::query()->findOrFail($holidayId);
        $dateStr = $holiday->date->toDateString();
        $holiday->delete();

        app(AuditLogger::class)->log(
            action: 'subscription.holiday_deleted',
            targetLabel: $dateStr,
        );

        session()->flash('subscription_holidays_status', "Removed holiday {$dateStr}.");
    }

    public function render(): View
    {
        $issues = SubscriptionSettings::availabilityIssues();
        $orderSlotWindows = [];
        foreach (DeliverySlot::cases() as $case) {
            $orderSlotWindows[$case->value] = $case->window();
        }

        $view = view('livewire.admin.subscriptions.settings', [
            'tiers' => SubscriptionPriceTier::query()->orderBy('members')->get(),
            'deliverySlots' => SubscriptionSlot::query()->orderBy('sort_order')->orderBy('starts_at')->get(),
            'orderSlotOptions' => DeliverySlot::options(),
            'orderSlotWindows' => $orderSlotWindows,
            'availabilityIssues' => $issues,
            'isVisibleToCustomers' => $issues === [],
            'holidays' => SubscriptionHoliday::query()->orderBy('date')->get(),
            'weekdays' => [
                1 => 'Monday',
                2 => 'Tuesday',
                3 => 'Wednesday',
                4 => 'Thursday',
                5 => 'Friday',
                6 => 'Saturday',
                7 => 'Sunday',
            ],
        ]);

        if ($this->embedded) {
            return $view;
        }

        return $view->layout('layouts.admin', [
            'title' => 'Subscription Settings',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Subscriptions', 'url' => route('admin.subscriptions.index')],
                ['label' => 'Settings'],
            ],
        ]);
    }

    private function loadSettings(): void
    {
        $current = app(SubscriptionSettings::class)->current();
        $this->enabled = $current['enabled'];
        $this->planDays = (string) $current['plan_days'];
        $this->deliveryChargeEnabled = $current['delivery_charge_enabled'];
        $this->deliveryChargeRupees = rtrim(rtrim(number_format($current['delivery_charge_amount_paise'] / 100, 2, '.', ''), '0'), '.') ?: '0';
        $this->weekStartDay = (string) $current['week_start_day'];
        $this->sameDayCutoffTime = (string) ($current['same_day_cutoff_time'] ?? '');
        $this->noticeCutoffTime = $current['notice_cutoff_time'];
        $this->maxPauseDays = $current['max_pause_days'] !== null ? (string) $current['max_pause_days'] : '';
        $this->autoAssignStore = $current['auto_assign_store'];
    }
}
