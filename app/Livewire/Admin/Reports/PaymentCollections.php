<?php

namespace App\Livewire\Admin\Reports;

use App\Enums\OrderPaymentMethod;
use App\Livewire\Admin\Reports\Concerns\WithReportPeriodFilter;
use App\Services\ReportingMetrics;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class PaymentCollections extends Component
{
    use WithPagination;
    use WithReportPeriodFilter;

    public string $methodFilter = '';

    public function mount(): void
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->can('reports.view') && $user->can('reports.financial.view'), 403);
    }

    public function updatedMethodFilter(): void
    {
        $this->resetPage();
    }

    public function render(ReportingMetrics $reporting): View
    {
        $user = auth()->user();
        abort_unless($user !== null && $user->can('reports.view') && $user->can('reports.financial.view'), 403);

        $period = $this->resolveReportPeriod();
        $summary = $reporting->revenueSummary($period);
        $breakdown = $reporting->paymentCollectionsBreakdown($period);
        $collections = $reporting->paginatedPaymentCollections($period, $this->methodFilter ?: null);

        $methodOptions = ['' => 'All Payment Methods'];
        foreach (OrderPaymentMethod::cases() as $method) {
            $methodOptions[$method->value] = $method->label();
        }

        return view('livewire.admin.reports.payment-collections', [
            'period' => $period,
            'summary' => $summary,
            'breakdown' => $breakdown,
            'collections' => $collections,
            'methodOptions' => $methodOptions,
            'queryParams' => $this->reportQueryParams(),
            'money' => $reporting,
        ])->layout('layouts.admin', [
            'title' => 'Payment Collections',
            'breadcrumbs' => [
                ['label' => 'Reports & Analytics', 'route' => 'admin.reports.index'],
                ['label' => 'Payment Collections'],
            ],
        ]);
    }
}
