<?php

namespace App\Services;

use App\Enums\CustomerNoteCategory;
use App\Models\CustomerNote;
use App\Models\CustomerProfile;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;

class CustomerNoteService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * Create an internal staff-only note for a customer profile.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    public function createNote(User $actor, CustomerProfile $profile, array $data): CustomerNote
    {
        Gate::forUser($actor)->authorize('createNotes', $profile);

        $note = CustomerNote::create([
            'customer_profile_id' => $profile->id,
            'created_by' => $actor->id,
            'category' => $data['category'] ?? CustomerNoteCategory::General->value,
            'note' => trim((string) $data['note']),
            'visibility' => 'internal',
        ]);

        $this->auditLogger->log(
            action: 'customer.note_created',
            subject: $profile,
            targetLabel: "{$profile->customer_code} — {$profile->user?->name}",
            newState: ['category' => $note->category?->value],
        );

        return $note->fresh('author');
    }

    /**
     * Soft-delete an internal note by authorized staff.
     *
     * @throws AuthorizationException
     */
    public function deleteNote(User $actor, CustomerNote $note): void
    {
        $profile = $note->customerProfile;
        Gate::forUser($actor)->authorize('createNotes', $profile);

        if ($note->created_by !== $actor->id && ! $actor->isSuperAdmin() && ! $actor->can('customers.update')) {
            throw new AuthorizationException('You may only remove notes you authored.');
        }

        $note->delete();

        $this->auditLogger->log(
            action: 'customer.note_deleted',
            subject: $profile,
            targetLabel: "{$profile?->customer_code} — Note #{$note->id}",
        );
    }
}
