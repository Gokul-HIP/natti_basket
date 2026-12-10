<?php

namespace App\Livewire\Admin\Settings;

use App\Models\DeliveryFailureRefundPolicy;
use App\Models\Order;
use App\Services\DeliveryFailureRefundPolicyService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class DeliveryRefundPolicies extends Component
{
    /** @var array<int, int|string> */
    public array $percentages = [];

    /** @var array<int, bool> */
    public array $activeFlags = [];

    /** @var array<int, string> */
    public array $notes = [];

    public function mount(DeliveryFailureRefundPolicyService $service): void
    {
        Gate::authorize('manageRefundPolicy', Order::class);
        foreach ($service->allPolicies() as $policy) {
            $this->percentages[$policy->id] = $policy->refund_percentage;
            $this->activeFlags[$policy->id] = (bool) $policy->is_active;
            $this->notes[$policy->id] = (string) ($policy->notes ?? '');
        }
    }

    public function savePolicy(int $policyId, DeliveryFailureRefundPolicyService $service): void
    {
        $policy = DeliveryFailureRefundPolicy::query()->findOrFail($policyId);
        $service->updatePolicy(
            auth()->user(),
            $policy,
            (int) ($this->percentages[$policyId] ?? 0),
            (bool) ($this->activeFlags[$policyId] ?? true),
            $this->notes[$policyId] ?? null,
        );
        $this->dispatch('naati-toast', type: 'success', title: 'Refund Policy Updated', message: "Updated policy for {$policy->label}.");
    }

    public function render(DeliveryFailureRefundPolicyService $service): View
    {
        return view('livewire.admin.settings.delivery-refund-policies', [
            'policies' => $service->allPolicies(),
        ])->layout('layouts.admin', [
            'title' => 'Delivery Failure Refund Policies',
            'breadcrumbs' => [
                ['label' => 'Orders', 'url' => route('admin.orders.index')],
                ['label' => 'Refund Policies'],
            ],
        ]);
    }
}
