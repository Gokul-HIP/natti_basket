<?php

namespace App\Livewire\Admin\Reports;

use App\Livewire\Admin\Reports\Concerns\WithReportPeriodFilter;
use App\Services\ReportingMetrics;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Index extends Component
{
    use WithReportPeriodFilter;

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->can('reports.view'), 403);
    }

    public function render(ReportingMetrics $reporting): View
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->can('reports.view'), 403);

        $period = $this->resolveReportPeriod();
        $canViewFinancial = $user->can('reports.financial.view');
        $queryParams = $this->reportQueryParams();

        $financialSummary = $canViewFinancial ? $reporting->revenueSummary($period) : null;
        $productTopLinesCount = $reporting->paginatedProductSales($period, includeFinancial: false, perPage: 1)->total();
        $packageTopLinesCount = $reporting->paginatedPackageSales($period, includeFinancial: false, perPage: 1)->total();
        $basketTopLinesCount = $reporting->paginatedWeeklyBasketSales($period, includeFinancial: false, perPage: 1)->total();

        return view('livewire.admin.reports.index', [
            'period' => $period,
            'canViewFinancial' => $canViewFinancial,
            'financialSummary' => $financialSummary,
            'productLinesCount' => $productTopLinesCount,
            'packageLinesCount' => $packageTopLinesCount,
            'basketLinesCount' => $basketTopLinesCount,
            'queryParams' => $queryParams,
            'money' => $reporting,
        ])->layout('layouts.admin', [
            'title' => 'Reports & Analytics',
            'breadcrumbs' => [
                ['label' => 'Reports & Analytics'],
            ],
        ]);
    }
}
