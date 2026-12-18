<?php

namespace App\Livewire\Admin\Reports;

use App\Livewire\Admin\Reports\Concerns\WithReportPeriodFilter;
use App\Services\ReportingMetrics;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class RefundSummary extends Component
{
    use WithPagination;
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
        $refunds = $reporting->paginatedProcessedRefunds($period);
        $orphanRefunds = $reporting->paginatedOrphanGatewayRefunds($period);

        return view('livewire.admin.reports.refund-summary', [
            'period' => $period,
            'summary' => $summary,
            'refunds' => $refunds,
            'orphanRefunds' => $orphanRefunds,
            'queryParams' => $this->reportQueryParams(),
            'money' => $reporting,
        ])->layout('layouts.admin', [
            'title' => 'Refund Summary',
            'breadcrumbs' => [
                ['label' => 'Reports & Analytics', 'route' => 'admin.reports.index'],
                ['label' => 'Refund Summary'],
            ],
        ]);
    }
}
