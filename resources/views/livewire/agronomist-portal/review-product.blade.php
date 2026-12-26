<div class="space-y-6">
    @php
        $product = $verification->product;
        $actionable = $verification->status->isActionableByAgronomist();
    @endphp

    <x-admin.page-header
        title="{{ $product?->name ?? 'Product Review' }}"
        subtitle="SKU: {{ $product?->sku }} • Category: {{ $product?->category?->name ?? 'Uncategorized' }}"
    >
        <div class="flex flex-wrap items-center gap-2">
            <x-admin.badge :variant="$verification->status->badgeColor()">
                {{ $verification->status->label() }}
            </x-admin.badge>
            <x-admin.button href="{{ route('agronomist.products.index') }}" variant="secondary" size="sm">
                Back to Assigned Products
            </x-admin.button>
        </div>
    </x-admin.page-header>

    @if ($verification->status === \App\Enums\ProductVerificationStatus::ReturnedByAdmin && $verification->admin_remarks)
        <x-admin.alert variant="warning" title="Returned by Admin for Further Review">
            {{ $verification->admin_remarks }}
        </x-admin.alert>
    @elseif ($verification->status === \App\Enums\ProductVerificationStatus::RejectedByAdmin && $verification->admin_remarks)
        <x-admin.alert variant="danger" title="Rejected by Admin">
            {{ $verification->admin_remarks }}
        </x-admin.alert>
    @elseif ($verification->status === \App\Enums\ProductVerificationStatus::ApprovedByAdmin)
        <x-admin.alert variant="success" title="Approved by Admin">
            This verification has been approved by Admin and is eligible for customer-facing display.
        </x-admin.alert>
    @endif

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-admin.card title="Product Overview">
                <div class="flex flex-col gap-4 sm:flex-row">
                    @if ($product?->primary_image_path)
                        <img
                            src="{{ route('agronomist.catalogue.media', ['path' => $product->primary_image_path], false) }}"
                            alt="{{ $product->name }}"
                            class="h-28 w-28 rounded-xl border border-[var(--nb-border)] object-cover"
                        />
                    @endif
                    <div class="space-y-2 text-sm">
                        <div class="font-semibold text-[var(--nb-text-primary)]">{{ $product?->name }}</div>
                        @if ($product?->short_description)
                            <p class="text-[var(--nb-text-secondary)]">{{ $product->short_description }}</p>
                        @endif
                        @if ($product?->description)
                            <p class="text-xs text-[var(--nb-text-secondary)]">{{ $product->description }}</p>
                        @endif
                        @if ($verification->assignment_instructions)
                            <div class="mt-2 rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 text-xs">
                                <span class="font-semibold text-[var(--nb-text-primary)]">Admin Assignment Instructions:</span>
                                <span class="text-[var(--nb-text-secondary)]">{{ $verification->assignment_instructions }}</span>
                            </div>
                        @endif
                    </div>
                </div>
            </x-admin.card>

            <x-admin.card title="Product Highlights & Nutrition Information">
                <div class="space-y-4 text-sm">
                    <div>
                        <div class="mb-2 text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Highlights</div>
                        @if ($product && $product->highlights->isNotEmpty())
                            <ul class="space-y-2">
                                @foreach ($product->highlights as $highlight)
                                    <li class="rounded-lg border border-[var(--nb-border)] px-3 py-2">
                                        <span class="font-medium text-[var(--nb-text-primary)]">{{ $highlight->title }}</span>
                                        @if ($highlight->description)
                                            <span class="text-xs text-[var(--nb-text-secondary)]"> — {{ $highlight->description }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="text-xs text-[var(--nb-text-secondary)]">No product highlights recorded.</p>
                        @endif
                    </div>

                    <div class="border-t border-[var(--nb-border)] pt-4">
                        <div class="mb-2 flex items-center justify-between">
                            <span class="text-xs font-semibold uppercase tracking-wide text-[var(--nb-text-secondary)]">Nutrition Facts</span>
                            <x-admin.badge :variant="$product?->nutrition_approved ? 'success' : 'neutral'">
                                {{ $product?->nutrition_approved ? 'Nutrition Approved' : 'Nutrition Not Approved' }}
                            </x-admin.badge>
                        </div>
                        @if ($product && $product->nutritionFacts->isNotEmpty())
                            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                @foreach ($product->nutritionFacts as $fact)
                                    <div class="flex items-center justify-between rounded-lg border border-[var(--nb-border)] px-3 py-2 text-xs">
                                        <span class="font-medium text-[var(--nb-text-primary)]">{{ $fact->nutrient_key?->label() ?? $fact->nutrient_key }}</span>
                                        <span class="text-[var(--nb-text-secondary)]">{{ $fact->value }} {{ $fact->unit }}</span>
                                    </div>
                                @endforeach
                            </div>
                        @else
                            <p class="text-xs text-[var(--nb-text-secondary)]">No nutrition facts recorded.</p>
                        @endif
                    </div>
                </div>
            </x-admin.card>
        </div>

        <div class="space-y-6">
            <x-admin.card title="Agronomist Verification Decision">
                @if ($actionable)
                    <form wire:submit="submitReview" class="space-y-4 text-sm">
                        @if (in_array($verification->status, [\App\Enums\ProductVerificationStatus::Assigned, \App\Enums\ProductVerificationStatus::ReturnedByAdmin], true))
                            <div class="rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface-muted)] p-3 text-xs">
                                <p class="mb-2 text-[var(--nb-text-secondary)]">Mark this assignment as In Review while conducting checks, or submit your decision directly below.</p>
                                <x-admin.button type="button" variant="secondary" size="sm" wire:click="startReview">
                                    Mark In Review
                                </x-admin.button>
                            </div>
                        @endif

                        <div>
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Decision</label>
                            <select wire:model.live="decision" class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]">
                                <option value="verified">Verified (Recommend Admin Approval)</option>
                                <option value="needs_review">Needs Review (Flag Issues / Clarification)</option>
                            </select>
                            @error('decision') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">
                                Remarks {{ $decision === 'needs_review' ? '(Required)' : '(Optional)' }}
                            </label>
                            <textarea
                                wire:model="remarks"
                                rows="4"
                                placeholder="Document your agronomic findings, residue/organic observations, or required corrections..."
                                class="w-full rounded-lg border border-[var(--nb-border)] bg-[var(--nb-surface)] px-3 py-2 text-sm text-[var(--nb-text-primary)]"
                            ></textarea>
                            @error('remarks') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>

                        <div>
                            <label class="mb-1 block text-xs font-medium text-[var(--nb-text-secondary)]">Supporting Document (Optional: JPEG, PNG, WebP, PDF)</label>
                            <input type="file" accept=".jpg,.jpeg,.png,.webp,.pdf" wire:model="documentUpload" class="block w-full text-xs text-[var(--nb-text-secondary)]" />
                            @error('documentUpload') <p class="mt-1 text-xs text-danger">{{ $message }}</p> @enderror
                        </div>

                        <div class="pt-2">
                            <x-admin.button type="submit" variant="primary" class="w-full justify-center">
                                Submit Verification Decision
                            </x-admin.button>
                        </div>
                    </form>
                @else
                    <div class="space-y-3 text-sm">
                        <div>
                            <div class="text-xs text-[var(--nb-text-secondary)]">Submitted Status</div>
                            <div class="mt-1">
                                <x-admin.badge :variant="$verification->status->badgeColor()">{{ $verification->status->label() }}</x-admin.badge>
                            </div>
                        </div>
                        @if ($verification->agronomist_remarks)
                            <div>
                                <div class="text-xs text-[var(--nb-text-secondary)]">Your Remarks</div>
                                <div class="text-[var(--nb-text-primary)]">{{ $verification->agronomist_remarks }}</div>
                            </div>
                        @endif
                        @if ($verification->submitted_by_agronomist_at)
                            <div class="text-xs text-[var(--nb-text-secondary)]">
                                Submitted on {{ $verification->submitted_by_agronomist_at->format('d M Y H:i') }}
                            </div>
                        @endif
                    </div>
                @endif
            </x-admin.card>
        </div>
    </div>
</div>
