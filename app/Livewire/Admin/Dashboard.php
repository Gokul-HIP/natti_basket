<?php

namespace App\Livewire\Admin;

use App\Enums\AdminRole;
use App\Services\AdminDashboardMetricsService;
use App\Services\PartnerDashboardMetricsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Component;

class Dashboard extends Component
{
    public string $dateRange = 'today';

    public string $financialYear = '';

    public string $chartView = 'hourly';

    public string $orderSearch = '';

    public bool $showDemoPreview = false;

    public string $lastRefreshedAt = '';

    public function mount(AdminDashboardMetricsService $metrics): void
    {
        $now = Carbon::now(AdminDashboardMetricsService::TIMEZONE);
        $options = $metrics->financialYearOptions($now);
        $this->financialYear = array_key_first($options) ?: '2026-27';
        $this->lastRefreshedAt = $now->format('H:i:s');
    }

    public function refreshSnapshot(): void
    {
        $this->lastRefreshedAt = Carbon::now(AdminDashboardMetricsService::TIMEZONE)->format('H:i:s');

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Operations View Refreshed',
            message: 'Live dashboard metrics refreshed at '.$this->lastRefreshedAt.'.',
        );
    }

    public function toggleDemoPreview(): void
    {
        if (! auth()->user()?->can('reports.financial.view')) {
            $this->showDemoPreview = false;

            return;
        }

        $this->showDemoPreview = ! $this->showDemoPreview;

        $this->dispatch('naati-toast',
            type: $this->showDemoPreview ? 'warning' : 'info',
            title: $this->showDemoPreview ? 'Demonstration Preview Enabled' : 'Returned to Live Metrics',
            message: $this->showDemoPreview
                ? 'Showing sample UI preview data only. These are not real production metrics.'
                : 'Showing live database metrics for the selected filters.',
        );
    }

    public function setChartView(string $view): void
    {
        if (in_array($view, ['hourly', 'daily', 'weekly'], true)) {
            $this->chartView = $view;
        }
    }

    public function updatedDateRange(): void
    {
        $this->lastRefreshedAt = Carbon::now(AdminDashboardMetricsService::TIMEZONE)->format('H:i:s');

        // Hourly Waves always plot a single business day; prefer Daily Totals for multi-day scopes.
        if ($this->dateRange !== 'today' && $this->chartView === 'hourly') {
            $this->chartView = 'daily';
        }
    }

    public function updatedFinancialYear(): void
    {
        $this->lastRefreshedAt = Carbon::now(AdminDashboardMetricsService::TIMEZONE)->format('H:i:s');
    }

    /**
     * Resolve time-aware greeting for the authenticated staff member.
     */
    public function greeting(): string
    {
        $hour = (int) Carbon::now(AdminDashboardMetricsService::TIMEZONE)->format('H');
        $firstName = explode(' ', trim((string) auth()->user()?->name))[0] ?: 'Team';

        $salutation = match (true) {
            $hour < 12 => 'Good morning',
            $hour < 17 => 'Good afternoon',
            default => 'Good evening',
        };

        return "{$salutation}, {$firstName}!";
    }

    public function render(AdminDashboardMetricsService $metrics): View
    {
        $now = Carbon::now(AdminDashboardMetricsService::TIMEZONE);
        $financialYearOptions = $metrics->financialYearOptions($now);
        if ($this->financialYear === '' || ! array_key_exists($this->financialYear, $financialYearOptions)) {
            $this->financialYear = array_key_first($financialYearOptions) ?: $this->financialYear;
        }

        $user = auth()->user();
        abort_unless($user !== null, 403);

        $canViewFinancial = $user->can('reports.financial.view');
        if (! $canViewFinancial) {
            $this->showDemoPreview = false;
        }

        $dateRangeOptions = [
            'today' => 'Today ('.$now->format('d M').')',
            '7d' => 'Last 7 Days',
            'month' => 'This Month',
        ];

        $partnerProfile = $user->deliveryPartnerProfile;
        if (! $canViewFinancial && $partnerProfile !== null && $user->hasRole(AdminRole::DeliveryPartner->value)) {
            $partnerMetrics = app(PartnerDashboardMetricsService::class)->snapshot(
                $user,
                $partnerProfile,
                $this->dateRange,
                $this->chartView,
                $this->orderSearch,
            );

            return view('livewire.admin.partner-workspace.partner-home-dashboard', [
                'greeting' => $this->greeting(),
                'todayFormatted' => $now->format('l, d F Y'),
                'dateRangeOptions' => $dateRangeOptions,
                'partnerMetrics' => $partnerMetrics,
                'liveChart' => $this->liveChartGeometry($partnerMetrics['chart'], false),
            ])->layout('layouts.admin', [
                'title' => 'Delivery Dashboard',
                'breadcrumbs' => [
                    ['label' => 'Dashboard'],
                ],
            ]);
        }

        $snapshot = $metrics->snapshot(
            $user,
            $this->dateRange,
            $this->financialYear,
            $this->chartView,
            $this->orderSearch,
        );

        return view('livewire.admin.dashboard', [
            'greeting' => $this->greeting(),
            'todayFormatted' => $now->format('l, d F Y'),
            'dateRangeOptions' => $dateRangeOptions,
            'financialYearOptions' => $canViewFinancial ? $financialYearOptions : [],
            'canViewFinancial' => $canViewFinancial,
            'metrics' => $snapshot,
            'money' => $metrics,
            'demoOrders' => $canViewFinancial ? $this->filteredDemoOrders() : [],
            'liveChart' => $this->liveChartGeometry($snapshot['chart'], $canViewFinancial),
            'revenueCardLabel' => $this->dateRange === 'today' ? "Today's Revenue" : 'Period Revenue',
            'ordersCardLabel' => $this->dateRange === 'today' ? "Today's Orders" : 'Period Orders',
        ])->layout('layouts.admin', [
            'title' => 'Operations Dashboard',
            'breadcrumbs' => [
                ['label' => 'Operations'],
            ],
        ]);
    }

    /**
     * Build Demo-matching SVG geometry for live chart series.
     *
     * Revenue and order volume use independent scales so one series cannot flatten the other.
     * Every bucket from the metrics service is plotted — zeros keep their slot.
     *
     * @param  array{labels: list<string>, revenue: list<int>, orders: list<int>}  $chart
     * @return array{
     *     width: int,
     *     baseline: int,
     *     plot_top: int,
     *     plot_height: int,
     *     has_activity: bool,
     *     column_width: float,
     *     area_path: string,
     *     line_path: string,
     *     columns: list<array{x: float, order_y: float, order_h: float, rev_y: float, rev_h: float, label: string}>,
     *     axis_labels: list<array{x: float, text: string}>
     * }
     */
    private function liveChartGeometry(array $chart, bool $canViewFinancial = true): array
    {
        $revenue = $canViewFinancial ? array_map('intval', $chart['revenue'] ?? []) : [];
        $orders = array_map('intval', $chart['orders'] ?? []);
        $labels = array_values(array_map('strval', $chart['labels'] ?? []));
        $count = count($labels);
        $width = 720;
        $baseline = 190;
        $plotTop = 30;
        $plotHeight = 140;

        if ($count === 0) {
            return [
                'width' => $width,
                'baseline' => $baseline,
                'plot_top' => $plotTop,
                'plot_height' => $plotHeight,
                'has_activity' => false,
                'column_width' => 22.0,
                'area_path' => '',
                'line_path' => '',
                'columns' => [],
                'axis_labels' => [],
            ];
        }

        $maxRevenue = max(1, ...($revenue ?: [0]));
        $maxOrders = max(1, ...($orders ?: [0]));
        $left = 30.0;
        $right = 710.0;
        $span = $right - $left;
        $step = $count > 1 ? $span / ($count - 1) : 0.0;
        $columnWidth = min(28.0, max(10.0, $step * 0.42));
        if ($count === 1) {
            $columnWidth = 28.0;
        }

        $points = [];
        $columns = [];
        $hasActivity = false;

        for ($i = 0; $i < $count; $i++) {
            $x = $count === 1 ? ($left + $right) / 2 : $left + ($i * $step);
            $rev = $revenue[$i] ?? 0;
            $ord = $orders[$i] ?? 0;
            if ($rev > 0 || $ord > 0) {
                $hasActivity = true;
            }

            $revNorm = $rev / $maxRevenue;
            $ordNorm = $ord / $maxOrders;
            $revH = $rev > 0 ? max(8.0, $revNorm * $plotHeight) : 0.0;
            $ordH = $ord > 0 ? max(10.0, $ordNorm * $plotHeight) : 0.0;
            $revY = $baseline - $revH;
            $ordY = $baseline - $ordH;
            $points[] = [$x, $rev > 0 ? $revY : $baseline];

            $columns[] = [
                'x' => $x - ($columnWidth / 2),
                'order_y' => $ordY,
                'order_h' => $ordH,
                'orders' => $ord,
                'rev_y' => $revY,
                'rev_h' => $revH,
                'label' => $labels[$i],
            ];
        }

        [$areaPath, $linePath] = $canViewFinancial ? $this->smoothRevenuePaths($points, $baseline) : ['', ''];

        $axisLabels = [];
        $labelEvery = match (true) {
            $count > 16 => 3,
            $count > 10 => 2,
            default => 1,
        };
        for ($i = 0; $i < $count; $i++) {
            if ($i % $labelEvery !== 0 && $i !== $count - 1) {
                continue;
            }
            $x = $count === 1 ? ($left + $right) / 2 : $left + ($i * $step);
            $axisLabels[] = [
                'x' => $x,
                'text' => $labels[$i],
            ];
        }

        return [
            'width' => $width,
            'baseline' => $baseline,
            'plot_top' => $plotTop,
            'plot_height' => $plotHeight,
            'has_activity' => $hasActivity,
            'column_width' => $columnWidth,
            'area_path' => $areaPath,
            'line_path' => $linePath,
            'columns' => $columns,
            'axis_labels' => $axisLabels,
        ];
    }

    /**
     * Convert revenue plot points into a smooth cubic area + stroke path pair.
     *
     * @param  list<array{0: float, 1: float}>  $points
     * @return array{0: string, 1: string}
     */
    private function smoothRevenuePaths(array $points, float $baseline): array
    {
        $count = count($points);
        if ($count === 0) {
            return ['', ''];
        }

        if ($count === 1) {
            [$x, $y] = $points[0];
            $line = sprintf('M %.2f,%.2f L %.2f,%.2f', $x - 24, $baseline, $x + 24, $y);
            $area = sprintf(
                'M %.2f,%.2f L %.2f,%.2f L %.2f,%.2f L %.2f,%.2f Z',
                $x - 24,
                $baseline,
                $x - 24,
                $y,
                $x + 24,
                $y,
                $x + 24,
                $baseline,
            );

            return [$area, $line];
        }

        $line = sprintf('M %.2f,%.2f', $points[0][0], $points[0][1]);
        for ($i = 0; $i < $count - 1; $i++) {
            [$x0, $y0] = $points[max(0, $i - 1)];
            [$x1, $y1] = $points[$i];
            [$x2, $y2] = $points[$i + 1];
            [$x3, $y3] = $points[min($count - 1, $i + 2)];

            $cp1x = $x1 + (($x2 - $x0) / 6);
            $cp1y = $y1 + (($y2 - $y0) / 6);
            $cp2x = $x2 - (($x3 - $x1) / 6);
            $cp2y = $y2 - (($y3 - $y1) / 6);

            $line .= sprintf(' C %.2f,%.2f %.2f,%.2f %.2f,%.2f', $cp1x, $cp1y, $cp2x, $cp2y, $x2, $y2);
        }

        $firstX = $points[0][0];
        $lastX = $points[$count - 1][0];
        $area = $line.sprintf(' L %.2f,%.2f L %.2f,%.2f Z', $lastX, $baseline, $firstX, $baseline);

        return [$area, $line];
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
                'url' => '',
            ],
            [
                'id' => 'DEMO-1002',
                'customer' => 'Ananya S',
                'phone' => '+91 97410 88201',
                'source' => 'Web Store',
                'source_icon' => 'language',
                'amount' => '₹2,100',
                'payment' => 'Unpaid',
                'payment_ok' => '0',
                'status' => 'Awaiting Assignment',
                'status_variant' => 'assigned',
                'action' => 'Assign Rider',
                'url' => '',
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
                'url' => '',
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
                'url' => '',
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
