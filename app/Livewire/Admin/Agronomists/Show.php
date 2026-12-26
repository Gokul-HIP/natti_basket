<?php

namespace App\Livewire\Admin\Agronomists;

use App\Enums\ProductVerificationStatus;
use App\Models\Agronomist;
use App\Services\AgronomistService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Component;
use Livewire\WithPagination;

class Show extends Component
{
    use WithPagination;

    public Agronomist $agronomist;

    public string $portalEmail = '';

    public string $portalMobileNumber = '';

    public string $portalPassword = '';

    public ?string $oneTimeSetupUrl = null;

    public string $historyStatus = 'all';

    public string $historySearch = '';

    public function mount(Agronomist $agronomist): void
    {
        Gate::authorize('view', $agronomist);
        $this->agronomist = $agronomist->load(['user', 'createdBy', 'updatedBy']);
    }

    public function updatedHistorySearch(): void
    {
        $this->resetPage();
    }

    public function setHistoryStatus(string $status): void
    {
        if (! in_array($status, ['all', 'verified', 'pending', 'rejected'], true)) {
            $status = 'all';
        }
        $this->historyStatus = $status;
        $this->resetPage();
    }

    public function toggleStatus(AgronomistService $service): void
    {
        $this->agronomist = $service->toggleStatus(auth()->user(), $this->agronomist)
            ->load(['user', 'createdBy', 'updatedBy']);

        $this->dispatch(
            'naati-toast',
            type: $this->agronomist->is_active ? 'success' : 'warning',
            title: 'Agronomist Status Updated',
            message: "{$this->agronomist->name} is now ".($this->agronomist->is_active ? 'Active' : 'Inactive').'.',
        );
    }

    public function openCreatePortalModal(): void
    {
        Gate::authorize('manageAccount', $this->agronomist);
        $this->resetValidation();
        $this->portalEmail = '';
        $this->portalMobileNumber = '';
        $this->portalPassword = '';
        $this->dispatch('open-modal', name: 'create-portal-account-modal');
    }

    public function createPortalAccount(AgronomistService $service): void
    {
        Gate::authorize('manageAccount', $this->agronomist);

        $validated = $this->validate([
            'portalEmail' => ['required', 'email', 'max:255'],
            'portalMobileNumber' => ['nullable', 'string', 'max:30'],
            'portalPassword' => ['nullable', 'string', 'min:8', 'max:100'],
        ]);

        $result = $service->createPortalAccount(
            auth()->user(),
            $this->agronomist,
            $validated['portalEmail'],
            $validated['portalPassword'] !== '' ? $validated['portalPassword'] : null,
            $validated['portalMobileNumber'] !== '' ? $validated['portalMobileNumber'] : null,
        );

        $this->agronomist = $result['agronomist']->load(['user', 'createdBy', 'updatedBy']);
        $this->oneTimeSetupUrl = $result['setup_url'];
        $this->portalPassword = '';
        $this->dispatch('close-modal', name: 'create-portal-account-modal');

        $this->dispatch(
            'naati-toast',
            type: 'success',
            title: 'Portal Account Created',
            message: "Portal login account created for {$this->agronomist->name}.",
        );
    }

    public function togglePortalAccess(AgronomistService $service): void
    {
        Gate::authorize('manageAccount', $this->agronomist);

        $targetEnabled = ! $this->agronomist->portal_access_enabled;
        $this->agronomist = $service->setPortalAccess(auth()->user(), $this->agronomist, $targetEnabled)
            ->load(['user', 'createdBy', 'updatedBy']);

        $this->dispatch(
            'naati-toast',
            type: $targetEnabled ? 'success' : 'warning',
            title: 'Portal Access Updated',
            message: 'Agronomist portal access is now '.($targetEnabled ? 'Enabled' : 'Suspended').'.',
        );
    }

    public function initiatePasswordReset(AgronomistService $service): void
    {
        Gate::authorize('manageAccount', $this->agronomist);

        $result = $service->initiatePasswordReset(auth()->user(), $this->agronomist);
        $this->oneTimeSetupUrl = $result['setup_url'];

        $this->dispatch(
            'naati-toast',
            type: 'info',
            title: 'Password Reset Link Generated',
            message: 'Share the one-time password setup link securely with the agronomist.',
        );
    }

    public function dismissSetupUrl(): void
    {
        $this->oneTimeSetupUrl = null;
    }

    public function render(): View
    {
        $verifiedStatuses = [
            ProductVerificationStatus::ApprovedByAdmin->value,
            ProductVerificationStatus::Verified->value,
        ];
        $pendingStatuses = [
            ProductVerificationStatus::Pending->value,
            ProductVerificationStatus::Assigned->value,
            ProductVerificationStatus::InReview->value,
            ProductVerificationStatus::SubmittedVerified->value,
            ProductVerificationStatus::SubmittedNeedsReview->value,
            ProductVerificationStatus::ReturnedByAdmin->value,
        ];
        $rejectedStatuses = [
            ProductVerificationStatus::RejectedByAdmin->value,
        ];

        $baseQuery = $this->agronomist->verifications();

        $totalCount = (clone $baseQuery)->count();
        $verifiedCount = (clone $baseQuery)->whereIn('status', $verifiedStatuses)->count();
        $pendingCount = (clone $baseQuery)->whereIn('status', $pendingStatuses)->count();
        $rejectedCount = (clone $baseQuery)->whereIn('status', $rejectedStatuses)->count();
        $lastVerifiedAt = (clone $baseQuery)->whereNotNull('verified_at')->max('verified_at');

        $historyQuery = $this->agronomist->verifications()
            ->with(['product.primaryImage'])
            ->orderByDesc('is_current')
            ->orderByDesc('verified_at')
            ->orderByDesc('id');

        if ($this->historyStatus === 'verified') {
            $historyQuery->whereIn('status', $verifiedStatuses);
        } elseif ($this->historyStatus === 'pending') {
            $historyQuery->whereIn('status', $pendingStatuses);
        } elseif ($this->historyStatus === 'rejected') {
            $historyQuery->whereIn('status', $rejectedStatuses);
        }

        $search = trim($this->historySearch);
        if ($search !== '') {
            $like = '%'.addcslashes($search, '%_\\').'%';
            $historyQuery->whereHas('product', static function ($q) use ($like): void {
                $q->where('name', 'like', $like)->orWhere('sku', 'like', $like);
            });
        }

        $credentialChips = collect(preg_split('/\s*[·•|]\s*/u', (string) ($this->agronomist->credentials ?? '')))
            ->map(static fn (string $part): string => trim($part))
            ->filter(static fn (string $part): bool => $part !== '')
            ->values()
            ->all();

        $initials = collect(preg_split('/\s+/', trim((string) $this->agronomist->name)))
            ->filter(static fn (string $part): bool => $part !== '' && ! str_ends_with(strtolower($part), '.'))
            ->take(2)
            ->map(static fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
            ->implode('');

        if ($initials === '') {
            $initials = mb_strtoupper(mb_substr(trim((string) $this->agronomist->name), 0, 2));
        }

        return view('livewire.admin.agronomists.show', [
            'verifications' => $historyQuery->paginate(10),
            'totalCount' => $totalCount,
            'verifiedCount' => $verifiedCount,
            'pendingCount' => $pendingCount,
            'rejectedCount' => $rejectedCount,
            'lastVerifiedAt' => $lastVerifiedAt ? Carbon::parse($lastVerifiedAt)->format('d M Y') : null,
            'credentialChips' => $credentialChips,
            'initials' => $initials,
        ])->layout('layouts.admin', [
            'title' => $this->agronomist->name,
            'breadcrumbs' => [
                ['label' => 'Home', 'url' => route('admin.dashboard')],
                ['label' => 'Catalogue'],
                ['label' => 'Agronomists', 'url' => route('admin.agronomists.index')],
                ['label' => $this->agronomist->agronomist_code],
            ],
        ]);
    }
}
