<?php

namespace App\Livewire\Admin\Reports;

use App\Livewire\Admin\Reports\Concerns\WithReportPeriodFilter;
use App\Services\ReportingMetrics;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class WeeklyBasketSales extends Component
{
    use WithPagination;
    use WithReportPeriodFilter;

    #[Url(as: 'q')]
    public string $search = '';

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->can('reports.view'), 403);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function render(ReportingMetrics $reporting): View
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->can('reports.view'), 403);

        $period = $this->resolveReportPeriod();
        $canViewFinancial = $user->can('reports.financial.view');
        $rows = $reporting->paginatedWeeklyBasketSales($period, $canViewFinancial, $this->search);

        return view('livewire.admin.reports.weekly-basket-sales', [
            'period' => $period,
            'canViewFinancial' => $canViewFinancial,
            'rows' => $rows,
            'queryParams' => $this->reportQueryParams(),
            'money' => $reporting,
        ])->layout('layouts.admin', [
            'title' => 'Weekly Vegetable Basket Sales',
            'breadcrumbs' => [
                ['label' => 'Reports & Analytics', 'route' => 'admin.reports.index'],
                ['label' => 'Weekly Basket Sales'],
            ],
        ]);
    }
}
