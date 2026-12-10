<?php

namespace App\Livewire\AgronomistPortal;

use App\Enums\ProductVerificationStatus;
use App\Models\Agronomist;
use App\Models\ProductVerification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;

class Dashboard extends Component
{
    public function mount(): void
    {
        Gate::authorize('agronomist.portal');
    }

    public function render(): View
    {
        /** @var Agronomist $agronomist */
        $agronomist = auth()->user()->agronomistProfile()->firstOrFail();

        $baseQuery = ProductVerification::query()
            ->where('agronomist_id', $agronomist->id)
            ->where('is_current', true);

        $actionableCount = (clone $baseQuery)
            ->whereIn('status', [
                ProductVerificationStatus::Assigned->value,
                ProductVerificationStatus::InReview->value,
                ProductVerificationStatus::ReturnedByAdmin->value,
            ])->count();

        $awaitingAdminCount = (clone $baseQuery)
            ->whereIn('status', [
                ProductVerificationStatus::SubmittedVerified->value,
                ProductVerificationStatus::SubmittedNeedsReview->value,
            ])->count();

        $approvedCount = (clone $baseQuery)
            ->where('status', ProductVerificationStatus::ApprovedByAdmin->value)
            ->count();

        $returnedCount = (clone $baseQuery)
            ->where('status', ProductVerificationStatus::ReturnedByAdmin->value)
            ->count();

        $recentAssigned = (clone $baseQuery)
            ->with('product')
            ->whereIn('status', [
                ProductVerificationStatus::Assigned->value,
                ProductVerificationStatus::InReview->value,
                ProductVerificationStatus::ReturnedByAdmin->value,
            ])
            ->orderByDesc('id')
            ->limit(5)
            ->get();

        return view('livewire.agronomist-portal.dashboard', [
            'agronomist' => $agronomist,
            'actionableCount' => $actionableCount,
            'awaitingAdminCount' => $awaitingAdminCount,
            'approvedCount' => $approvedCount,
            'returnedCount' => $returnedCount,
            'recentAssigned' => $recentAssigned,
        ])->layout('layouts.admin', [
            'title' => 'Agronomist Portal Dashboard',
            'breadcrumbs' => [
                ['label' => 'Agronomist Portal'],
                ['label' => 'Dashboard'],
            ],
        ]);
    }
}
