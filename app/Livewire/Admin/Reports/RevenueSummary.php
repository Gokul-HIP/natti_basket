<?php

namespace App\Livewire\Admin\Reports;

use App\Livewire\Admin\Reports\Concerns\WithReportPeriodFilter;
use App\Services\ReportingMetrics;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class RevenueSummary extends Component
{
    use WithReportPeriodFilter;

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->can('reports.view') && $user->can('reports.financial.view'), 403);
    }

    public function render(ReportingMetrics $reporting): View
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->can('reports.view') && $user->can('reports.financial.view'), 403);

        $period = $this->resolveReportPeriod();
        $summary = $reporting->revenueSummary($period);
        $daily = $reporting->dailyRevenueBreakdown($period);

        return view('livewire.admin.reports.revenue-summary', [
            'period' => $period,
            'summary' => $summary,
            'daily' => $daily,
            'queryParams' => $this->reportQueryParams(),
            'money' => $reporting,
        ])->layout('layouts.admin', [
            'title' => 'Revenue Summary',
            'breadcrumbs' => [
                ['label' => 'Reports & Analytics', 'route' => 'admin.reports.index'],
                ['label' => 'Revenue Summary'],
            ],
        ]);
    }
}
