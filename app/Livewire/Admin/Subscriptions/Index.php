<?php

namespace App\Livewire\Admin\Subscriptions;

use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionStatus;
use App\Models\LocalStore;
use App\Models\Subscription;
use App\Models\SubscriptionSlot;
use App\Services\SubscriptionScheduleService;
use App\Services\SubscriptionSettings;
use App\Services\SubscriptionStatusService;
use App\Services\SubscriptionStoreAssignmentService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\On;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;
use Symfony\Component\HttpFoundation\StreamedResponse;

class Index extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $store = '';

    #[Url(except: '')]
    public string $slot = '';

    #[Url(except: '')]
    public string $area = '';

    #[Url(except: '')]
    public string $autoRenew = '';

    #[Url(except: '')]
    public string $dateFrom = '';

    #[Url(except: '')]
    public string $dateTo = '';

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);
    }

    #[On('subscriptions-settings-updated')]
    public function refreshAvailability(): void
    {
        // Re-render picks up updated availabilityIssues automatically.
    }

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function updatedStore(): void
    {
        $this->resetPage();
    }

    public function updatedSlot(): void
    {
        $this->resetPage();
    }

    public function updatedArea(): void
    {
        $this->resetPage();
    }

    public function updatedAutoRenew(): void
    {
        $this->resetPage();
    }

    public function updatedDateFrom(): void
    {
        $this->resetPage();
    }

    public function updatedDateTo(): void
    {
        $this->resetPage();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function filterCard(string $key): void
    {
        $this->resetFilters();
        match ($key) {
            'live' => $this->status = 'live',
            'upcoming' => $this->status = SubscriptionStatus::Upcoming->value,
            'active' => $this->status = SubscriptionStatus::Active->value,
            'paused' => $this->status = SubscriptionStatus::Paused->value,
            'unassigned' => $this->store = 'unassigned',
            'completed_month' => $this->status = SubscriptionStatus::Completed->value,
            default => null,
        };
        $this->resetPage();
    }

    public function resetFilters(): void
    {
        $this->status = '';
        $this->store = '';
        $this->slot = '';
        $this->area = '';
        $this->autoRenew = '';
        $this->dateFrom = '';
        $this->dateTo = '';
        $this->search = '';
        $this->resetPage();
    }

    public function assignUnassigned(SubscriptionStoreAssignmentService $assigner): void
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $count = $assigner->assignUnassigned();
        session()->flash('subscriptions_list_status', "Auto-assigned {$count} unassigned subscription(s).");
    }

    public function exportCsv(): StreamedResponse
    {
        abort_unless(auth()->user()->can('subscriptions.manage'), 403);

        $rows = $this->filteredQuery()->get();
        $filename = 'subscriptions-'.CarbonImmutable::now('Asia/Kolkata')->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows): void {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Customer', 'Phone', 'Members', 'Slot', 'Area', 'Store', 'Status', 'Start', 'End', 'Delivered', 'Total']);

            foreach ($rows as $sub) {
                $area = $sub->address?->areaRecord?->name
                    ?? ($sub->address_snapshot['area'] ?? '')
                    ?? '';
                $pincode = $sub->address?->pincode ?? ($sub->address_snapshot['pincode'] ?? '');
                $areaLabel = trim($area.($area !== '' && $pincode !== '' ? ' / ' : '').$pincode);

                fputcsv($out, [
                    $sub->customer_name,
                    $sub->customer_phone,
                    $sub->members,
                    $sub->slot?->name ?? '',
                    $areaLabel,
                    $sub->localStore?->name ?? 'Unassigned',
                    $sub->status->label(),
                    $sub->start_date?->toDateString() ?? '',
                    $sub->end_date?->toDateString() ?? '',
                    "{$sub->delivered_count}/{$sub->plan_days}",
                    number_format($sub->total_amount_paise / 100, 2, '.', ''),
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    public function render(SubscriptionScheduleService $scheduleService): View
    {
        $now = CarbonImmutable::now('Asia/Kolkata');
        $today = $now->startOfDay();
        $tomorrow = $today->addDay();
        $todayStats = app(\App\Services\SubscriptionOpsService::class)->dayStats($today);
        $monthStart = $now->startOfMonth()->toDateString();

        $todayStr = $now->toDateString();
        $liveStatuses = [SubscriptionStatus::Upcoming->value, SubscriptionStatus::Active->value, SubscriptionStatus::Paused->value];

        $summaryCounts = [
            'live' => Subscription::query()->whereIn('status', $liveStatuses)->count(),
            'upcoming' => Subscription::query()->whereIn('status', $liveStatuses)->whereDate('start_date', '>', $todayStr)->count(),
            'active' => Subscription::query()->whereIn('status', $liveStatuses)->whereDate('start_date', '<=', $todayStr)
                ->where(fn (Builder $q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $todayStr))
                ->whereDoesntHave('pauses', fn (Builder $p) => $p->whereIn('status', ['active', 'scheduled'])->whereDate('from_date', '<=', $todayStr)->whereDate('to_date', '>=', $todayStr))
                ->count(),
            'paused' => Subscription::query()->whereIn('status', $liveStatuses)
                ->whereHas('pauses', fn (Builder $p) => $p->whereIn('status', ['active', 'scheduled'])->whereDate('from_date', '<=', $todayStr)->whereDate('to_date', '>=', $todayStr))
                ->count(),
            'unassigned' => Subscription::query()->whereNull('local_store_id')->whereIn('status', $liveStatuses)->count(),
            'completed_month' => Subscription::query()->where('status', SubscriptionStatus::Completed->value)->where('updated_at', '>=', $monthStart)->count(),
        ];

        $dueTomorrow = $scheduleService->dueCountsFor($tomorrow);
        $issues = SubscriptionSettings::availabilityIssues();

        $storeOptions = ['unassigned' => 'Unassigned'] + LocalStore::query()->orderBy('name')->pluck('name', 'id')->all();
        $slotOptions = SubscriptionSlot::query()->orderBy('sort_order')->pluck('name', 'id')->all();

        $statusOptions = [
            'live' => 'Live (All)',
            SubscriptionStatus::PendingPayment->value => 'Pending Payment',
            SubscriptionStatus::Upcoming->value => 'Upcoming',
            SubscriptionStatus::Active->value => 'Active',
            SubscriptionStatus::Paused->value => 'Paused',
            SubscriptionStatus::Completed->value => 'Completed',
            SubscriptionStatus::Cancelled->value => 'Cancelled',
        ];

        return view('livewire.admin.subscriptions.index', [
            'subscriptions' => $this->filteredQuery()->paginate(20),
            'summaryCounts' => $summaryCounts,
            'dueTomorrow' => $dueTomorrow,
            'todayStats' => $todayStats,
            'todayDate' => $today,
            'availabilityIssues' => $issues,
            'isVisibleToCustomers' => $issues === [],
            'storeOptions' => $storeOptions,
            'slotOptions' => $slotOptions,
            'statusOptions' => $statusOptions,
            'openSettingsOnLoad' => request()->query('settings') === '1',
        ])->layout('layouts.admin', [
            'title' => 'Subscriptions',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Subscriptions'],
            ],
        ]);
    }

    private function filteredQuery(): Builder
    {
        return Subscription::query()
            ->with(['slot', 'localStore', 'address.areaRecord', 'pauses'])
            ->withCount([
                'deliveries as delivered_count' => fn (Builder $q) => $q->where('status', SubscriptionDeliveryStatus::Delivered->value),
            ])
            ->when($this->status === 'live', fn (Builder $q) => $q->whereIn('status', [
                SubscriptionStatus::Upcoming->value,
                SubscriptionStatus::Active->value,
                SubscriptionStatus::Paused->value,
            ]))
            ->when($this->status !== '' && $this->status !== 'live', fn (Builder $q) => $q->where('status', $this->status))
            ->when($this->store === 'unassigned', fn (Builder $q) => $q->whereNull('local_store_id'))
            ->when($this->store !== '' && $this->store !== 'unassigned', fn (Builder $q) => $q->where('local_store_id', (int) $this->store))
            ->when($this->slot !== '', fn (Builder $q) => $q->where('delivery_slot_id', (int) $this->slot))
            ->when($this->autoRenew === '1', fn (Builder $q) => $q->where('auto_renew', true))
            ->when($this->autoRenew === '0', fn (Builder $q) => $q->where('auto_renew', false))
            ->when($this->dateFrom !== '', fn (Builder $q) => $q->whereDate('start_date', '>=', $this->dateFrom))
            ->when($this->dateTo !== '', fn (Builder $q) => $q->whereDate('start_date', '<=', $this->dateTo))
            ->when(trim($this->area) !== '', function (Builder $q): void {
                $term = '%'.trim($this->area).'%';
                $q->where(function (Builder $sub) use ($term): void {
                    $sub->whereHas('address', fn (Builder $a) => $a->where('pincode', 'like', $term)
                        ->orWhereHas('areaRecord', fn (Builder $ar) => $ar->where('name', 'like', $term)))
                        ->orWhere('address_snapshot', 'like', $term);
                });
            })
            ->when(trim($this->search) !== '', function (Builder $q): void {
                $raw = trim($this->search);
                $term = '%'.$raw.'%';
                $q->where(function (Builder $sub) use ($raw, $term): void {
                    $sub->where('customer_name', 'like', $term)
                        ->orWhere('customer_phone', 'like', $term);
                    if (ctype_digit($raw)) {
                        $sub->orWhere('id', (int) $raw);
                    }
                });
            })
            ->latest('id');
    }
}
