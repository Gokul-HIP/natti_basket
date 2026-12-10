<?php

namespace App\Services;

use App\Enums\ProductVerificationStatus;
use App\Models\Agronomist;
use App\Models\Product;
use App\Models\ProductVerification;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class ProductVerificationService
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array<string, mixed>  $data
     * @param  array{path: string, original_name: string}|null  $documentSpec
     *
     * @throws ValidationException
     */
    public function recordVerification(User $actor, array $data, ?array $documentSpec = null): ProductVerification
    {
        $productId = (int) ($data['product_id'] ?? 0);
        $agronomistId = (int) ($data['agronomist_id'] ?? 0);
        $status = ProductVerificationStatus::tryFrom((string) ($data['status'] ?? ''));

        if ($status === null) {
            throw ValidationException::withMessages(['status' => 'Please select a valid verification status.']);
        }

        $product = Product::query()->find($productId);
        if ($product === null) {
            throw ValidationException::withMessages(['product_id' => 'Selected product does not exist.']);
        }

        $existingCurrent = ProductVerification::query()
            ->where('product_id', $product->id)
            ->where('is_current', true)
            ->first();

        if ($existingCurrent !== null) {
            Gate::forUser($actor)->authorize('update', $existingCurrent);
        } else {
            Gate::forUser($actor)->authorize('create', ProductVerification::class);
        }

        $agronomist = Agronomist::query()->find($agronomistId);
        if ($agronomist === null) {
            throw ValidationException::withMessages(['agronomist_id' => 'Selected agronomist does not exist.']);
        }

        if ($status === ProductVerificationStatus::Verified && ! $agronomist->is_active) {
            throw ValidationException::withMessages(['agronomist_id' => 'An inactive agronomist cannot be marked as the current verified approver.']);
        }

        $verifiedAt = trim((string) ($data['verified_at'] ?? '')) ?: null;
        if ($status === ProductVerificationStatus::Verified && $verifiedAt === null) {
            $verifiedAt = now()->toDateString();
        }

        $verification = DB::transaction(function () use ($actor, $product, $agronomist, $status, $verifiedAt, $data, $documentSpec): ProductVerification {
            ProductVerification::query()
                ->where('product_id', $product->id)
                ->where('is_current', true)
                ->update([
                    'is_current' => false,
                    'updated_by' => $actor->id,
                ]);

            return ProductVerification::query()->create([
                'product_id' => $product->id,
                'agronomist_id' => $agronomist->id,
                'status' => $status,
                'verified_at' => $verifiedAt,
                'verification_note' => trim((string) ($data['verification_note'] ?? '')) ?: null,
                'document_disk' => $documentSpec !== null ? CatalogueMediaService::DISK : null,
                'document_path' => $documentSpec['path'] ?? null,
                'document_original_name' => $documentSpec['original_name'] ?? null,
                'is_current' => true,
                'created_by' => $actor->id,
                'updated_by' => $actor->id,
            ]);
        });

        $this->auditLogger->log(
            action: 'product_verification.recorded',
            subject: $verification,
            targetLabel: "{$product->sku} — {$agronomist->name}",
            newState: [
                'product_id' => $product->id,
                'agronomist_id' => $agronomist->id,
                'status' => $status->value,
                'verified_at' => $verifiedAt,
            ],
        );

        return $verification->load(['product', 'agronomist']);
    }

    /**
     * @return list<string>
     */
    public function allReferencedDocumentPaths(): array
    {
        return ProductVerification::query()
            ->whereNotNull('document_path')
            ->pluck('document_path')
            ->filter()
            ->unique()
            ->values()
            ->all();
    }
}
