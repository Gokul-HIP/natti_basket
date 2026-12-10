<?php

namespace App\Livewire\Admin\ProductVerifications;

use App\Enums\ProductVerificationStatus;
use App\Models\Agronomist;
use App\Models\Product;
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
use Livewire\WithPagination;

class Index extends Component
{
    use WithFileUploads;
    use WithPagination;

    public string $search = '';

    public string $statusFilter = '';

    public string $productId = '';

    public string $agronomistId = '';

    public string $status = 'verified';

    public string $verifiedAt = '';

    public string $verificationNote = '';

    public ?TemporaryUploadedFile $documentUpload = null;

    public ?int $historyProductId = null;

    public function mount(): void
    {
        Gate::authorize('viewAny', ProductVerification::class);
        $this->verifiedAt = now()->toDateString();
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function updatedStatusFilter(): void
    {
        $this->resetPage();
    }

    public function openVerifyModal(?int $productId = null): void
    {
        $this->resetValidation();
        $this->productId = $productId ? (string) $productId : '';
        $this->agronomistId = '';
        $this->status = ProductVerificationStatus::Verified->value;
        $this->verifiedAt = now()->toDateString();
        $this->verificationNote = '';
        $this->documentUpload = null;

        if ($productId !== null) {
            $current = ProductVerification::query()
                ->where('product_id', $productId)
                ->where('is_current', true)
                ->first();
            if ($current !== null) {
                $this->agronomistId = (string) $current->agronomist_id;
                $this->status = $current->status->value;
                $this->verifiedAt = $current->verified_at?->toDateString() ?? now()->toDateString();
                $this->verificationNote = (string) ($current->verification_note ?? '');
            }
        }

        $this->dispatch('open-modal', name: 'record-product-verification-modal');
    }

    public function openHistoryModal(int $productId): void
    {
        $this->historyProductId = $productId;
        $this->dispatch('open-modal', name: 'verification-history-modal');
    }

    public function saveVerification(ProductVerificationService $service, CatalogueMediaService $media): void
    {
        $this->validate([
            'productId' => ['required', 'integer', 'exists:products,id'],
            'agronomistId' => ['required', 'integer', 'exists:agronomists,id'],
            'status' => ['required', 'in:pending,verified,needs_review'],
            'verifiedAt' => ['nullable', 'date'],
            'verificationNote' => ['nullable', 'string', 'max:2000'],
            'documentUpload' => ['nullable', 'file', 'mimes:jpeg,jpg,png,webp,pdf', 'max:2048'],
        ]);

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

            $verification = $service->recordVerification(auth()->user(), [
                'product_id' => (int) $this->productId,
                'agronomist_id' => (int) $this->agronomistId,
                'status' => $this->status,
                'verified_at' => $this->verifiedAt ?: null,
                'verification_note' => $this->verificationNote,
            ], $docSpec);

            $this->dispatch('close-modal', name: 'record-product-verification-modal');
            $this->dispatch(
                'naati-toast',
                type: $verification->status === ProductVerificationStatus::Verified ? 'success' : 'info',
                title: 'Verification Recorded',
                message: "{$verification->product->name} marked {$verification->status->label()}.",
            );
        } catch (ValidationException $e) {
            if ($storedPath !== null) {
                $media->deleteIfUnreferenced($storedPath, $service->allReferencedDocumentPaths());
            }
            $this->dispatch('naati-toast', type: 'error', title: 'Verification Failed', message: collect($e->errors())->flatten()->first() ?? 'Please fix validation errors.');

            throw $e;
        }
    }

    public function render(): View
    {
        $query = ProductVerification::query()
            ->with(['product', 'agronomist'])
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

        $historyRecords = $this->historyProductId !== null
            ? ProductVerification::query()->with(['agronomist', 'createdBy'])->where('product_id', $this->historyProductId)->orderByDesc('id')->get()
            : collect();

        return view('livewire.admin.product-verifications.index', [
            'verifications' => $query->paginate(15),
            'products' => Product::query()->orderBy('name')->get(['id', 'name', 'sku']),
            'agronomists' => Agronomist::query()->orderBy('name')->get(['id', 'name', 'agronomist_code', 'is_active']),
            'statusOptions' => ProductVerificationStatus::options(),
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
