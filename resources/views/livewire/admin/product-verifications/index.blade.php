<div class="space-y-6">
    <x-admin.page-header
        title="Product Verification"
        subtitle="Assign products to eligible agronomists and review their verification submissions."
    >
        @can('product-verifications.assign')
            <x-admin.button type="button" variant="primary" icon="assignment_ind" wire:click="openAssignModal">
                Assign Product
            </x-admin.button>
        @endcan
    </x-admin.page-header>

    <x-admin.card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Search</label>
                <input
                    type="text"
                    wire:model.live.debounce.300ms="search"
                    placeholder="Product name, SKU, agronomist..."
                    class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                />
            </div>
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Verification Status</label>
                <select wire:model.live="statusFilter" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">All Statuses</option>
                    @foreach ($statusOptions as $val => $label)
                        <option value="{{ $val }}">{{ $label }}</option>
                    @endforeach
                </select>
            </div>
        </div>
    </x-admin.card>

    <x-admin.card :padding="false">
        @if ($verifications->isEmpty())
            <x-admin.empty-state
                icon="verified"
                title="No product verifications"
                description="Assign a product to an active agronomist with portal access to start the two-stage verification workflow."
            />
        @else
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-[var(--nb-border)] text-sm">
                    <thead class="bg-[var(--nb-surface-muted)] text-left text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">
                        <tr>
                            <th class="px-4 py-3">Product</th>
                            <th class="px-4 py-3">Agronomist</th>
                            <th class="px-4 py-3">Status</th>
                            <th class="px-4 py-3">Submitted / Verified</th>
                            <th class="px-4 py-3">Customer Display</th>
                            <th class="px-4 py-3 text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[var(--nb-border)]">
                        @foreach ($verifications as $ver)
                            @php
                                $qualified = $ver->isQualifiedForCustomerDisplay();
                            @endphp
                            <tr class="hover:bg-[var(--nb-surface-muted)]">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-[var(--nb-text-primary)]">{{ $ver->product?->name }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">{{ $ver->product?->sku }}</div>
                                </td>
                                <td class="px-4 py-3">
                                    <div class="font-medium text-[var(--nb-text-primary)]">{{ $ver->agronomist?->name }}</div>
                                    <div class="text-xs text-[var(--nb-text-secondary)]">
                                        {{ $ver->agronomist?->qualification }}
                                        @if ($ver->agronomist && ! $ver->agronomist->is_active)
                                            <span class="font-semibold text-danger">(Inactive)</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="px-4 py-3">
                                    <x-admin.badge :variant="$ver->status->badgeColor()">{{ $ver->status->label() }}</x-admin.badge>
                                </td>
                                <td class="px-4 py-3 text-xs text-[var(--nb-text-secondary)]">
                                    @if ($ver->verified_at)
                                        <div>Approved: {{ $ver->verified_at->format('d M Y') }}</div>
                                    @elseif ($ver->submitted_by_agronomist_at)
                                        <div>Submitted: {{ $ver->submitted_by_agronomist_at->format('d M Y H:i') }}</div>
                                    @elseif ($ver->assigned_at)
                                        <div>Assigned: {{ $ver->assigned_at->format('d M Y') }}</div>
                                    @else
                                        —
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($qualified)
                                        <x-admin.badge variant="success">Checked by a Qualified Agronomist</x-admin.badge>
                                    @else
                                        <x-admin.badge variant="neutral">Not Displayed</x-admin.badge>
                                    @endif
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <div class="inline-flex flex-wrap items-center justify-end gap-2">
                                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="openHistoryModal({{ $ver->product_id }})">
                                            History
                                        </x-admin.button>
                                        @if ($ver->status->isAwaitingAdminDecision())
                                            @can('product-verifications.review-submissions')
                                                <x-admin.button type="button" variant="primary" size="sm" wire:click="openReviewModal({{ $ver->id }})">
                                                    Review Submission
                                                </x-admin.button>
                                            @endcan
                                        @endif
                                        @can('product-verifications.assign')
                                            <x-admin.button type="button" variant="secondary" size="sm" wire:click="openAssignModal({{ $ver->product_id }})">
                                                Reassign
                                            </x-admin.button>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="border-t border-[var(--nb-border)] px-4 py-3">
                {{ $verifications->links() }}
            </div>
        @endif
    </x-admin.card>

    <x-admin.modal name="assign-product-modal" title="Assign Product to Agronomist" maxWidth="lg">
        <form wire:submit="assignProduct" class="space-y-4 text-sm">
            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Product</label>
                <select wire:model="assignProductId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">Select product...</option>
                    @foreach ($products as $p)
                        <option value="{{ $p->id }}">{{ $p->name }} ({{ $p->sku }})</option>
                    @endforeach
                </select>
                @error('assignProductId') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                @error('product_id') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Eligible Agronomist</label>
                <select wire:model="assignAgronomistId" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                    <option value="">Select eligible agronomist...</option>
                    @foreach ($eligibleAgronomists as $agr)
                        <option value="{{ $agr->id }}">
                            {{ $agr->name }} ({{ $agr->agronomist_code }}) — {{ $agr->qualification }}
                        </option>
                    @endforeach
                </select>
                <p class="mt-1 text-xs text-[var(--nb-text-secondary)]">Only active agronomists with an active portal account are eligible for assignment.</p>
                @error('assignAgronomistId') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                @error('agronomist_id') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div>
                <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Assignment Instructions (Optional)</label>
                <textarea wire:model="assignmentInstructions" rows="3" placeholder="Check organic sourcing, pesticide residue, packaging claim..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                @error('assignmentInstructions') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <x-admin.button type="button" variant="secondary" size="sm" x-on:click="$dispatch('close-modal', { name: 'assign-product-modal' })">Cancel</x-admin.button>
                <x-admin.button type="submit" variant="primary" size="sm">Assign Product</x-admin.button>
            </div>
        </form>
    </x-admin.modal>

    <x-admin.modal name="review-submission-modal" title="Review Agronomist Submission" maxWidth="xl">
        @if ($reviewVerification)
            <div class="space-y-4 text-sm">
                <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-4 space-y-2">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $reviewVerification->product?->name }}</div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">
                                Assigned Agronomist: {{ $reviewVerification->agronomist?->name }} ({{ $reviewVerification->agronomist?->qualification }})
                            </div>
                        </div>
                        <x-admin.badge :variant="$reviewVerification->status->badgeColor()">
                            {{ $reviewVerification->status->label() }}
                        </x-admin.badge>
                    </div>
                    @if ($reviewVerification->agronomist_remarks)
                        <div class="pt-1">
                            <div class="text-xs font-medium text-[var(--nb-text-secondary)]">Agronomist Remarks</div>
                            <div class="text-[var(--nb-text-primary)]">{{ $reviewVerification->agronomist_remarks }}</div>
                        </div>
                    @endif
                    @if ($reviewVerification->document_path)
                        <div class="pt-1">
                            <a
                                href="{{ route('admin.catalogue.media', ['path' => $reviewVerification->document_path], false) }}"
                                target="_blank"
                                class="text-xs font-medium text-[var(--nb-primary)] underline"
                            >
                                View Supporting Document ({{ $reviewVerification->document_original_name ?? 'Attachment' }})
                            </a>
                        </div>
                    @endif
                </div>

                @if ($reviewVerification->status === \App\Enums\ProductVerificationStatus::SubmittedNeedsReview)
                    <x-admin.alert variant="warning" title="Cannot Approve Directly">
                        The agronomist submitted this product as <strong>Needs Review</strong>. You can return it for further review or reject it, but it cannot be approved for customer display until the agronomist submits a Verified recommendation.
                    </x-admin.alert>
                @endif

                <div>
                    <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Admin Decision Remarks (Required for Return or Reject)</label>
                    <textarea wire:model="adminRemarks" rows="3" placeholder="Provide feedback for the agronomist or approval notes..." class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"></textarea>
                    @error('adminRemarks') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    @error('admin_remarks') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                    @error('status') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                </div>

                <div class="flex flex-wrap justify-end gap-2 pt-2">
                    <x-admin.button type="button" variant="secondary" size="sm" x-on:click="$dispatch('close-modal', { name: 'review-submission-modal' })">Close</x-admin.button>
                    @can('product-verifications.review-submissions')
                        <x-admin.button type="button" variant="secondary" size="sm" wire:click="returnSubmission">Return for Further Review</x-admin.button>
                    @endcan
                    @can('product-verifications.reject')
                        <x-admin.button type="button" variant="danger" size="sm" wire:click="rejectSubmission">Reject</x-admin.button>
                    @endcan
                    @if ($reviewVerification->status === \App\Enums\ProductVerificationStatus::SubmittedVerified)
                        @can('product-verifications.approve')
                            <x-admin.button type="button" variant="primary" size="sm" wire:click="approveSubmission">Approve for Display</x-admin.button>
                        @endcan
                    @endif
                </div>
            </div>
        @endif
    </x-admin.modal>

    <x-admin.modal name="verification-history-modal" title="Verification History" maxWidth="xl">
        @if ($historyRecords->isEmpty())
            <p class="text-sm text-[var(--nb-text-secondary)]">No verification history available.</p>
        @else
            <div class="divide-y divide-[var(--nb-border)] text-sm">
                @foreach ($historyRecords as $item)
                    <div class="py-3 flex flex-wrap items-start justify-between gap-2">
                        <div class="space-y-1">
                            <div class="font-semibold text-[var(--nb-text-primary)]">{{ $item->agronomist?->name }}</div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">
                                Assigned: {{ $item->assigned_at?->format('d M Y') ?? '—' }}
                                @if ($item->submitted_by_agronomist_at)
                                    • Submitted: {{ $item->submitted_by_agronomist_at->format('d M Y') }}
                                @endif
                                @if ($item->verified_at)
                                    • Approved: {{ $item->verified_at->format('d M Y') }}
                                @endif
                            </div>
                            @if ($item->agronomist_remarks)
                                <div class="text-xs text-[var(--nb-text-primary)]"><strong>Agronomist:</strong> {{ $item->agronomist_remarks }}</div>
                            @endif
                            @if ($item->admin_remarks)
                                <div class="text-xs text-[var(--nb-text-primary)]"><strong>Admin:</strong> {{ $item->admin_remarks }}</div>
                            @endif
                        </div>
                        <div class="flex items-center gap-2">
                            <x-admin.badge :variant="$item->status->badgeColor()">{{ $item->status->label() }}</x-admin.badge>
                            @if ($item->is_current)
                                <x-admin.badge variant="info">Current</x-admin.badge>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </x-admin.modal>
</div>
