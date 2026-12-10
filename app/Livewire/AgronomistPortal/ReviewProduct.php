<?php

namespace App\Livewire\AgronomistPortal;

use App\Enums\ProductVerificationStatus;
use App\Models\Agronomist;
use App\Models\ProductVerification;
use App\Services\CatalogueMediaService;
use App\Services\ProductVerificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class ReviewProduct extends Component
{
    use WithFileUploads;

    public ProductVerification $verification;

    public string $decision = 'verified';

    public string $remarks = '';

    public ?TemporaryUploadedFile $documentUpload = null;

    public function mount(ProductVerification $verification): void
    {
        Gate::authorize('agronomist.submit-review');

        /** @var Agronomist $agronomist */
        $agronomist = auth()->user()->agronomistProfile()->firstOrFail();

        if ((int) $verification->agronomist_id !== (int) $agronomist->id) {
            abort(403, 'You are not assigned to this product verification.');
        }

        $this->verification = $verification->load([
            'product.category',
            'product.highlights',
            'product.nutritionFacts',
            'assignedBy',
            'reviewedBy',
        ]);
        $this->remarks = (string) ($verification->agronomist_remarks ?? '');
    }

    public function startReview(ProductVerificationService $service): void
    {
        Gate::authorize('agronomist.submit-review');

        try {
            $this->verification = $service->startReview(auth()->user(), $this->verification)
                ->load(['product.category', 'product.highlights', 'product.nutritionFacts', 'assignedBy', 'reviewedBy']);

            $this->dispatch('naati-toast', type: 'info', title: 'Review Started', message: 'Product review is now marked In Review.');
        } catch (ValidationException $e) {
            $this->dispatch('naati-toast', type: 'error', title: 'Action Failed', message: collect($e->errors())->flatten()->first() ?? 'Cannot start review.');
            throw $e;
        }
    }

    public function submitReview(ProductVerificationService $service, CatalogueMediaService $media): void
    {
        Gate::authorize('agronomist.submit-review');

        $rules = [
            'decision' => ['required', 'in:verified,needs_review'],
            'remarks' => $this->decision === 'needs_review'
                ? ['required', 'string', 'min:3', 'max:2000']
                : ['nullable', 'string', 'max:2000'],
            'documentUpload' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:2048'],
        ];

        $this->validate($rules);

        $docSpec = null;
        $storedPath = null;

        try {
            if ($this->documentUpload instanceof UploadedFile) {
                if (str_starts_with((string) $this->documentUpload->getMimeType(), 'image/')) {
                    $stored = $media->storeImage($this->documentUpload, CatalogueMediaService::DIRECTORY_VERIFICATIONS, 'documentUpload');
                    $storedPath = $stored['path'];
                    $docSpec = ['path' => $stored['path'], 'original_name' => $stored['original_name']];
                } else {
                    $path = $this->documentUpload->store(CatalogueMediaService::DIRECTORY_VERIFICATIONS, CatalogueMediaService::DISK);
                    $storedPath = $path ?: null;
                    $docSpec = ['path' => $path, 'original_name' => $this->documentUpload->getClientOriginalName()];
                }
            }

            $this->verification = $service->submitAgronomistDecision(
                auth()->user(),
                $this->verification,
                $this->decision,
                $this->remarks !== '' ? $this->remarks : null,
                $docSpec,
            )->load(['product.category', 'product.highlights', 'product.nutritionFacts', 'assignedBy', 'reviewedBy']);

            $this->documentUpload = null;

            $this->dispatch(
                'naati-toast',
                type: $this->verification->status === ProductVerificationStatus::SubmittedVerified ? 'success' : 'warning',
                title: 'Verification Submitted',
                message: 'Your review decision has been submitted for Admin approval.',
            );
        } catch (ValidationException $e) {
            if ($storedPath !== null) {
                $media->deleteIfUnreferenced($storedPath, $service->allReferencedDocumentPaths());
            }
            $this->dispatch('naati-toast', type: 'error', title: 'Submission Failed', message: collect($e->errors())->flatten()->first() ?? 'Please fix validation errors.');
            throw $e;
        }
    }

    public function render(): View
    {
        return view('livewire.agronomist-portal.review-product')->layout('layouts.admin', [
            'title' => 'Review: '.($this->verification->product?->name ?? 'Product'),
            'breadcrumbs' => [
                ['label' => 'Agronomist Portal', 'url' => route('agronomist.dashboard')],
                ['label' => 'Assigned Products', 'url' => route('agronomist.products.index')],
                ['label' => $this->verification->product?->sku ?? 'Review'],
            ],
        ]);
    }
}
