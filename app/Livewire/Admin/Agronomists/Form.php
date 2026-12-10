<?php

namespace App\Livewire\Admin\Agronomists;

use App\Models\Agronomist;
use App\Services\AgronomistService;
use App\Services\CatalogueMediaService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Form extends Component
{
    use WithFileUploads;

    public ?int $agronomistId = null;

    public string $name = '';

    public string $qualification = '';

    public string $credentials = '';

    public string $short_bio = '';

    public bool $is_active = true;

    public ?string $existingPhotoPath = null;

    public bool $removeExistingPhoto = false;

    public ?TemporaryUploadedFile $photoUpload = null;

    public function mount(?Agronomist $agronomist = null): void
    {
        if ($agronomist !== null && $agronomist->exists) {
            Gate::authorize('update', $agronomist);
            $this->agronomistId = $agronomist->id;
            $this->name = $agronomist->name;
            $this->qualification = $agronomist->qualification;
            $this->credentials = (string) ($agronomist->credentials ?? '');
            $this->short_bio = (string) ($agronomist->short_bio ?? '');
            $this->is_active = $agronomist->is_active;
            $this->existingPhotoPath = $agronomist->photo_path;
        } else {
            Gate::authorize('create', Agronomist::class);
        }
    }

    public function updatedPhotoUpload(): void
    {
        $this->resetErrorBag('photoUpload');

        if (! $this->photoUpload instanceof UploadedFile) {
            return;
        }

        try {
            $this->validateOnly('photoUpload', [
                'photoUpload' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
            ]);
            $this->removeExistingPhoto = false;
        } catch (ValidationException $e) {
            $this->photoUpload = null;
            $this->dispatch(
                'naati-toast',
                type: 'error',
                title: 'Invalid Photo',
                message: collect($e->errors())->flatten()->first() ?? 'Please select a valid JPEG, PNG, or WebP image (max 2 MB).',
            );

            throw $e;
        }
    }

    public function removePhoto(): void
    {
        $this->resetErrorBag('photoUpload');

        if ($this->photoUpload !== null) {
            $this->photoUpload = null;
            $this->dispatch('naati-toast', type: 'info', title: 'Selection Cleared', message: 'Selected photo preview cleared.');

            return;
        }

        if ($this->existingPhotoPath !== null && ! $this->removeExistingPhoto) {
            $this->removeExistingPhoto = true;
            $this->dispatch('naati-toast', type: 'info', title: 'Photo Marked for Removal', message: 'Existing photo will be removed when you save.');
        }
    }

    public function restoreExistingPhoto(): void
    {
        $this->removeExistingPhoto = false;
    }

    public function save(AgronomistService $service, CatalogueMediaService $media): void
    {
        $this->validate([
            'name' => ['required', 'string', 'max:150'],
            'qualification' => ['required', 'string', 'max:180'],
            'credentials' => ['nullable', 'string', 'max:255'],
            'short_bio' => ['nullable', 'string', 'max:2000'],
            'photoUpload' => ['nullable', 'image', 'mimes:jpeg,jpg,png,webp', 'max:2048'],
        ]);

        $newPath = null;
        $photoSpec = null;

        try {
            if ($this->photoUpload instanceof UploadedFile) {
                $stored = $media->storeImage($this->photoUpload, CatalogueMediaService::DIRECTORY_AGRONOMISTS, 'photoUpload');
                $newPath = $stored['path'];
                $photoSpec = [
                    'path' => $stored['path'],
                    'original_name' => $stored['original_name'],
                ];
            }

            $payload = [
                'name' => $this->name,
                'qualification' => $this->qualification,
                'credentials' => $this->credentials,
                'short_bio' => $this->short_bio,
                'is_active' => $this->is_active,
            ];

            $oldPath = $this->existingPhotoPath;

            if ($this->agronomistId !== null) {
                $agronomist = Agronomist::query()->findOrFail($this->agronomistId);
                $saved = $service->update(auth()->user(), $agronomist, $payload, $photoSpec, $this->removeExistingPhoto);
            } else {
                $saved = $service->create(auth()->user(), $payload, $photoSpec);
            }

            if ($oldPath !== null && ($photoSpec !== null || $this->removeExistingPhoto)) {
                $media->deleteIfUnreferenced($oldPath, $service->allReferencedPhotoPaths());
            }
        } catch (ValidationException $e) {
            if ($newPath !== null) {
                $media->deleteIfUnreferenced($newPath, $service->allReferencedPhotoPaths());
            }
            $this->dispatch('naati-toast', type: 'error', title: 'Save Failed', message: collect($e->errors())->flatten()->first() ?? 'Please fix validation errors.');

            throw $e;
        } catch (\Throwable $e) {
            if ($newPath !== null) {
                $media->deleteIfUnreferenced($newPath, $service->allReferencedPhotoPaths());
            }
            $this->dispatch('naati-toast', type: 'error', title: 'Save Failed', message: 'Could not save agronomist. Original photo was preserved.');

            throw $e;
        }

        session()->flash('naati_toast', [
            'type' => 'success',
            'title' => $this->agronomistId ? 'Agronomist Updated' : 'Agronomist Created',
            'message' => "{$saved->name} ({$saved->agronomist_code}) saved.",
        ]);

        $this->redirectRoute('admin.agronomists.show', ['agronomist' => $saved->id], navigate: true);
    }

    public function render(): View
    {
        return view('livewire.admin.agronomists.form')->layout('layouts.admin', [
            'title' => $this->agronomistId ? 'Edit Agronomist' : 'Add Agronomist',
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Agronomists', 'url' => route('admin.agronomists.index')],
                ['label' => $this->agronomistId ? 'Edit' : 'Add Agronomist'],
            ],
        ]);
    }
}
