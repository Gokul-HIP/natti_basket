<?php

namespace App\Livewire\Admin;

use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Component;

class Dashboard extends Component
{
    public string $dateRange = 'today';

    public string $financialYear = '2026-27';

    public string $chartView = 'hourly';

    public string $orderSearch = '';

    public bool $showDemoPreview = false;

    public string $lastRefreshedAt = '';

    public function mount(): void
    {
        $this->lastRefreshedAt = Carbon::now()->format('H:i:s');
    }

    public function refreshSnapshot(): void
    {
        $this->lastRefreshedAt = Carbon::now()->format('H:i:s');

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Operations View Refreshed',
            message: 'Phase 1 baseline refreshed at '.$this->lastRefreshedAt.'. Live queries will populate in Phase 2+.',
        );
    }

    public function toggleDemoPreview(): void
    {
        $this->showDemoPreview = ! $this->showDemoPreview;

        $this->dispatch('naati-toast',
            type: $this->showDemoPreview ? 'warning' : 'info',
            title: $this->showDemoPreview ? 'Demonstration Preview Enabled' : 'Returned to Live Empty State',
            message: $this->showDemoPreview
                ? 'Showing sample UI preview data only. These are not real production metrics.'
                : 'Showing honest Phase 1 empty-state placeholders.',
        );
    }

    public function setChartView(string $view): void
    {
        if (in_array($view, ['hourly', 'daily', 'weekly'], true)) {
            $this->chartView = $view;
        }
    }

    /**
     * Resolve time-aware greeting for the authenticated staff member.
     */
    public function greeting(): string
    {
        $hour = (int) Carbon::now()->format('H');
        $firstName = explode(' ', trim((string) auth()->user()?->name))[0] ?: 'Team';

        $salutation = match (true) {
            $hour < 12 => 'Good morning',
            $hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };

        return "{$salutation}, {$firstName}!";
    }

    public function render(): View
    {
        return view('livewire.admin.dashboard', [
            'greeting' => $this->greeting(),
            'todayFormatted' => Carbon::now()->format('l, d F Y'),
            'dateRangeOptions' => [
                'today' => 'Today ('.Carbon::now()->format('d M').')',
                '7d' => 'Last 7 Days',
                'month' => 'This Month',
                'custom' => 'Custom Range (Phase 2)',
            ],
            'financialYearOptions' => [
                '2026-27' => 'FY 2026-27',
                '2025-26' => 'FY 2025-26',
            ],
            'demoOrders' => $this->filteredDemoOrders(),
        ])->layout('layouts.admin', [
            'title' => 'Operations Dashboard',
            'breadcrumbs' => [
                ['label' => 'Operations'],
            ],
        ]);
    }

    /**
     * Explicit demonstration-only sample rows used exclusively when demo layout preview is toggled on.
     *
     * @return list<array<string, string>>
     */
    private function filteredDemoOrders(): array
    {
        if (! $this->showDemoPreview) {
            return [];
        }

        $rows = [
            [
                'id' => 'DEMO-1001',
                'customer' => 'Ravi Kumar',
                'phone' => '+91 98452 11092',
                'source' => 'WhatsApp',
                'source_icon' => 'chat',
                'amount' => '₹1,450',
                'payment' => 'Paid (UPI)',
                'payment_ok' => '1',
                'status' => 'Ready for Dispatch',
                'status_variant' => 'ready',
                'action' => 'Dispatch',
            ],
            [
                'id' => 'DEMO-1002',
                'customer' => 'Ananya S',
                'phone' => '+91 97410 88201',
                'source' => 'Web Store',
                'source_icon' => 'language',
                'amount' => '₹2,100',
                'payment' => 'COD Pending',
                'payment_ok' => '0',
                'status' => 'Awaiting Assignment',
                'status_variant' => 'assigned',
                'action' => 'Assign Rider',
            ],
            [
                'id' => 'DEMO-1003',
                'customer' => 'Priya Hegde',
                'phone' => '+91 94481 00344',
                'source' => 'Phone Desk',
                'source_icon' => 'call',
                'amount' => '₹1,120',
                'payment' => 'Paid (Card)',
                'payment_ok' => '1',
                'status' => 'Out for Delivery',
                'status_variant' => 'out_for_delivery',
                'action' => 'Inspect',
            ],
            [
                'id' => 'DEMO-1004',
                'customer' => 'Suresh Patel',
                'phone' => '+91 80882 45512',
                'source' => 'Web Store',
                'source_icon' => 'language',
                'amount' => '₹3,400',
                'payment' => 'Paid (NetBank)',
                'payment_ok' => '1',
                'status' => 'Confirmed',
                'status_variant' => 'new',
                'action' => 'Pack',
            ],
        ];

        $query = mb_strtolower(trim($this->orderSearch));

        if ($query === '') {
            return $rows;
        }

        return array_values(array_filter(
            $rows,
            static fn (array $row): bool => str_contains(mb_strtolower($row['id']), $query)
                || str_contains(mb_strtolower($row['customer']), $query)
                || str_contains(mb_strtolower($row['source']), $query),
        ));
    }
}
