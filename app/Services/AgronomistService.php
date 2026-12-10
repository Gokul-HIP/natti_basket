<?php

namespace App\Services;

use App\Models\Agronomist;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class AgronomistService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    public function generateNextCode(): string
    {
        $nextId = ((int) Agronomist::query()->max('id')) + 1;

        do {
            $candidate = 'NB-AGR-'.str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
            $nextId++;
        } while (Agronomist::query()->where('agronomist_code', $candidate)->exists());

        return $candidate;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{path: string, original_name: string}|null  $photoSpec
     *
     * @throws ValidationException
     */
    public function create(User $actor, array $data, ?array $photoSpec = null): Agronomist
    {
        Gate::forUser($actor)->authorize('create', Agronomist::class);

        $name = trim((string) ($data['name'] ?? ''));
        $qualification = trim((string) ($data['qualification'] ?? ''));

        if ($name === '' || $qualification === '') {
            throw ValidationException::withMessages([
                'name' => $name === '' ? 'Agronomist name is required.' : [],
                'qualification' => $qualification === '' ? 'Qualification/degree is required.' : [],
            ]);
        }

        $agronomist = DB::transaction(function () use ($actor, $data, $name, $qualification, $photoSpec): Agronomist {
            return Agronomist::query()->create([
                'agronomist_code' => $this->generateNextCode(),
                'name' => $name,
                'qualification' => $qualification,
                'short_bio' => trim((string) ($data['short_bio'] ?? '')) ?: null,
                'credentials' => trim((string) ($data['credentials'] ?? '')) ?: null,
                'photo_disk' => $photoSpec !== null ? CatalogueMediaService::DISK : null,
                'photo_path' => $photoSpec['path'] ?? null,
                'photo_original_name' => $photoSpec['original_name'] ?? null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
        });

        $this->auditLogger->log(
            action: 'agronomist.created',
            subject: $agronomist,
            targetLabel: "{$agronomist->agronomist_code} — {$agronomist->name}",
            newState: ['is_active' => $agronomist->is_active, 'qualification' => $agronomist->qualification],
        );

        return $agronomist;
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array{path: string, original_name: string}|null  $photoSpec
     *
     * @throws ValidationException
     */
    public function update(User $actor, Agronomist $agronomist, array $data, ?array $photoSpec = null, bool $removePhoto = false): Agronomist
    {
        Gate::forUser($actor)->authorize('update', $agronomist);

        $name = trim((string) ($data['name'] ?? ''));
        $qualification = trim((string) ($data['qualification'] ?? ''));

        if ($name === '' || $qualification === '') {
            throw ValidationException::withMessages([
                'name' => $name === '' ? 'Agronomist name is required.' : [],
                'qualification' => $qualification === '' ? 'Qualification/degree is required.' : [],
            ]);
        }

        $previous = [
            'name' => $agronomist->name,
            'qualification' => $agronomist->qualification,
            'is_active' => $agronomist->is_active,
        ];

        $updated = DB::transaction(function () use ($actor, $agronomist, $data, $name, $qualification, $photoSpec, $removePhoto): Agronomist {
            $locked = Agronomist::query()->lockForUpdate()->findOrFail($agronomist->id);

            $photoDisk = $locked->photo_disk;
            $photoPath = $locked->photo_path;
            $photoName = $locked->photo_original_name;

            if ($photoSpec !== null) {
                $photoDisk = CatalogueMediaService::DISK;
                $photoPath = $photoSpec['path'];
                $photoName = $photoSpec['original_name'];
            } elseif ($removePhoto) {
                $photoDisk = null;
                $photoPath = null;
                $photoName = null;
            }

            $locked->update([
                'name' => $name,
                'qualification' => $qualification,
                'short_bio' => trim((string) ($data['short_bio'] ?? '')) ?: null,
                'credentials' => trim((string) ($data['credentials'] ?? '')) ?: null,
                'photo_disk' => $photoDisk,
                'photo_path' => $photoPath,
                'photo_original_name' => $photoName,
                'is_active' => (bool) ($data['is_active'] ?? $locked->is_active),
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: 'agronomist.updated',
            subject: $updated,
            targetLabel: "{$updated->agronomist_code} — {$updated->name}",
            previousState: $previous,
            newState: ['name' => $updated->name, 'qualification' => $updated->qualification, 'is_active' => $updated->is_active],
        );

        return $updated;
    }

    public function toggleStatus(User $actor, Agronomist $agronomist): Agronomist
    {
        Gate::forUser($actor)->authorize('toggleStatus', $agronomist);

        $updated = DB::transaction(function () use ($actor, $agronomist): Agronomist {
            $locked = Agronomist::query()->lockForUpdate()->findOrFail($agronomist->id);
            $locked->update([
                'is_active' => ! $locked->is_active,
                'updated_by' => $actor->id,
            ]);

            return $locked->fresh();
        });

        $this->auditLogger->log(
            action: $updated->is_active ? 'agronomist.activated' : 'agronomist.deactivated',
            subject: $updated,
            targetLabel: "{$updated->agronomist_code} — {$updated->name}",
            previousState: ['is_active' => ! $updated->is_active],
            newState: ['is_active' => $updated->is_active],
        );

        return $updated;
    }

    /**
     * @return list<string>
     */
    public function allReferencedPhotoPaths(): array
    {
        return Agronomist::query()
            ->whereNotNull('photo_path')
            ->pluck('photo_path')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
