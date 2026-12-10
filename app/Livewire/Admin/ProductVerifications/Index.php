<?php

namespace App\Livewire\Admin\ProductVerifications;

use App\Enums\ProductVerificationStatus;
use App\Models\Agronomist;
use App\Models\Product;
use App\Models\ProductVerification;
use App\Services\ProductVerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $assignProductId = '';

    public string $assignAgronomistId = '';

    public string $assignmentInstructions = '';

    public ?int $reviewVerificationId = null;

    public string $adminRemarks = '';

    public ?int $historyProductId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', ProductVerification::class);
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openAssignModal(?int $productId = null): void
    {
        Gate::authorize('assign', ProductVerification::class);
        $this->resetValidation();
        $this->assignProductId = $productId ? (string) $productId : '';
        $this->assignAgronomistId = '';
        $this->assignmentInstructions = '';

        $this->dispatch('open-modal', name: 'assign-product-modal');
    }

    public function assignProduct(ProductVerificationService $service): void
    {
        Gate::authorize('assign', ProductVerification::class);

        $this->validate([
            'assignProductId' => ['required', 'integer', 'exists:products,id'],
            'assignAgronomistId' => ['required', 'integer', 'exists:agronomists,id'],
            'assignmentInstructions' => ['nullable', 'string', 'max:2000'],
        ]);

        try {
            $product = Product::findOrFail((int) $this->assignProductId);
            $agronomist = Agronomist::findOrFail((int) $this->assignAgronomistId);

            $verification = $service->assignProduct(
                auth()->user(),
                $product,
                $agronomist,
                $this->assignmentInstructions !== '' ? $this->assignmentInstructions : null,
            );

            $this->dispatch('close-modal', name: 'assign-product-modal');
            $this->dispatch(
                'naati-toast',
                type: 'success',
                title: 'Product Assigned',
                message: "{$verification->product->name} assigned to {$verification->agronomist->name}.",
            );
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Assignment Failed', message: collect($e->errors())->flatten()->first() ?? 'Please fix validation errors.');
            throw $e;
        }
    }

    public function openReviewModal(int $verificationId): void
    {
        Gate::authorize('reviewSubmissions', ProductVerification::class);
        $this->resetValidation();
        $this->reviewVerificationId = $verificationId;
        $this->adminRemarks = '';

        $this->dispatch('open-modal', name: 'review-submission-modal');
    }

    public function approveSubmission(ProductVerificationService $service): void
    {
        $verification = ProductVerification::with(['product', 'agronomist'])->findOrFail($this->reviewVerificationId);
        Gate::authorize('approve', $verification);

        try {
            $updated = $service->adminApprove(
                auth()->user(),
                $verification,
                $this->adminRemarks !== '' ? $this->adminRemarks : null,
            );

            $this->dispatch('close-modal', name: 'review-submission-modal');
            $this->dispatch(
                'naati-toast',
                type: 'success',
                title: 'Verification Approved',
                message: "{$updated->product->name} is now approved for customer display.",
            );
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Approval Failed', message: collect($e->errors())->flatten()->first() ?? 'Cannot approve this submission.');
            throw $e;
        }
    }

    public function returnSubmission(ProductVerificationService $service): void
    {
        $verification = ProductVerification::with(['product', 'agronomist'])->findOrFail($this->reviewVerificationId);
        Gate::authorize('reviewSubmissions', $verification);

        $this->validate([
            'adminRemarks' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        try {
            $updated = $service->adminReturn(auth()->user(), $verification, $this->adminRemarks);

            $this->dispatch('close-modal', name: 'review-submission-modal');
            $this->dispatch(
                'naati-toast',
                type: 'warning',
                title: 'Returned to Agronomist',
                message: "{$updated->product->name} was returned for further review.",
            );
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Return Failed', message: collect($e->errors())->flatten()->first() ?? 'Cannot return this submission.');
            throw $e;
        }
    }

    public function rejectSubmission(ProductVerificationService $service): void
    {
        $verification = ProductVerification::with(['product', 'agronomist'])->findOrFail($this->reviewVerificationId);
        Gate::authorize('reject', $verification);

        $this->validate([
            'adminRemarks' => ['required', 'string', 'min:3', 'max:2000'],
        ]);

        try {
            $updated = $service->adminReject(auth()->user(), $verification, $this->adminRemarks);

            $this->dispatch('close-modal', name: 'review-submission-modal');
            $this->dispatch(
                'naati-toast',
                type: 'error',
                title: 'Verification Rejected',
                message: "{$updated->product->name} verification was rejected.",
            );
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Rejection Failed', message: collect($e->errors())->flatten()->first() ?? 'Cannot reject this submission.');
            throw $e;
        }
    }

    public function openHistoryModal(int $productId): void
    {
        $this->historyProductId = $productId;
        $this->dispatch('open-modal', name: 'verification-history-modal');
    }

    public function render(): View
    {
        $query = ProductVerification::query()
            ->with(['product', 'agronomist', 'assignedBy', 'reviewedBy'])
            ->where('is_current', true)
            ->orderByDesc('id');

        if ($this->search !== '') {
            $term = '%'.trim($this->search).'%';
            $query->where(static function ($q) use ($term): void {
                $q->whereHas('product', static fn ($pq) => $pq->where('name', 'like', $term)->orWhere('sku', 'like', $term))
                    ->orWhereHas('agronomist', static fn ($aq) => $aq->where('name', 'like', $term)->orWhere('agronomist_code', 'like', $term));
            });
        }

        if ($this->statusFilter !== '') {
            $query->where('status', $this->statusFilter);
        }

        $reviewVerification = $this->reviewVerificationId !== null
            ? ProductVerification::query()->with(['product', 'agronomist', 'assignedBy'])->find($this->reviewVerificationId)
            : null;

        $historyRecords = $this->historyProductId !== null
            ? ProductVerification::query()->with(['agronomist', 'createdBy', 'assignedBy', 'reviewedBy'])->where('product_id', $this->historyProductId)->orderByDesc('id')->get()
            : collect();

        return view('livewire.admin.product-verifications.index', [
            'verifications' => $query->paginate(15),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'sku']),
            'eligibleAgronomists' => Agronomist::query()->portalEligible()->orderBy('name')->get(['id', 'name', 'agronomist_code', 'qualification']),
            'statusOptions' => ProductVerificationStatus::options(),
            'reviewVerification' => $reviewVerification,
            'historyRecords' => $historyRecords,
        ])->layout('layouts.admin', [
            'title' => 'Product Verification',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Product Verification'],
            ],
        ]);
    }
}
