<?php

namespace App\Services;

use App\Enums\UnitOfMeasure;
use App\Models\Product;
use App\Models\ProductPackage;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProductPackageService
{
    /**
     * Normalize, validate, and replace package rows for a product.
     *
     * Pass an empty list to clear packages (legacy product pricing only).
     * Client-supplied package IDs that do not belong to this product are rejected.
     *
     * @param  list<array<string, mixed>>  $packages
     * @return list<ProductPackage>
     */
    public function syncForProduct(Product $product, array $packages): array
    {
        $normalized = $this->validateAndNormalize($packages, $product->id);

        return DB::transaction(function () use ($product, $normalized): array {
            $locked = Product::query()->lockForUpdate()->findOrFail($product->id);

            if ($normalized === []) {
                ProductPackage::query()->where('product_id', $locked->id)->delete();

                return [];
            }

            $keptIds = [];

            foreach ($normalized as $index => $row) {
                $packageId = $row['id'] ?? null;

                if ($packageId !== null) {
                    $package = ProductPackage::query()
                        ->whereKey($packageId)
                        ->where('product_id', $locked->id)
                        ->lockForUpdate()
                        ->first();

                    if ($package === null) {
                        throw ValidationException::withMessages([
                            "packages.{$index}.id" => 'Package option does not belong to this product.',
                        ]);
                    }

                    $package->update([
                        'quantity' => $row['quantity'],
                        'unit_of_measure' => $row['unit_of_measure'],
                        'selling_price_paise' => $row['selling_price_paise'],
                        'actual_price_paise' => $row['actual_price_paise'],
                        'is_default' => $row['is_default'],
                        'display_order' => $row['display_order'],
                    ]);
                } else {
                    $package = ProductPackage::query()->create([
                        'product_id' => $locked->id,
                        'quantity' => $row['quantity'],
                        'unit_of_measure' => $row['unit_of_measure'],
                        'selling_price_paise' => $row['selling_price_paise'],
                        'actual_price_paise' => $row['actual_price_paise'],
                        'is_default' => $row['is_default'],
                        'display_order' => $row['display_order'],
                    ]);
                }

                $keptIds[] = $package->id;
            }

            ProductPackage::query()
                ->where('product_id', $locked->id)
                ->whereNotIn('id', $keptIds)
                ->delete();

            $default = collect($normalized)->firstWhere('is_default', true);
            if ($default !== null) {
                $locked->update([
                    'unit_quantity' => $default['quantity'],
                    'unit_of_measure' => $default['unit_of_measure'],
                    'selling_price_paise' => $default['selling_price_paise'],
                    'actual_price_paise' => $default['actual_price_paise'],
                ]);
            }

            return ProductPackage::query()
                ->where('product_id', $locked->id)
                ->orderBy('display_order')
                ->orderBy('id')
                ->get()
                ->all();
        });
    }

    /**
     * @param  list<array<string, mixed>>  $packages
     * @return list<array{
     *     id: ?int,
     *     quantity: float,
     *     unit_of_measure: string,
     *     selling_price_paise: int,
     *     actual_price_paise: int,
     *     is_default: bool,
     *     display_order: int
     * }>
     */
    public function validateAndNormalize(array $packages, ?int $productId = null): array
    {
        if ($packages === []) {
            return [];
        }

        $normalized = [];
        $seenKeys = [];
        $defaultCount = 0;

        foreach (array_values($packages) as $index => $raw) {
            if (! is_array($raw)) {
                throw ValidationException::withMessages([
                    "packages.{$index}" => 'Each package option must be an object.',
                ]);
            }

            $quantity = (float) ($raw['quantity'] ?? 0);
            if ($quantity <= 0) {
                throw ValidationException::withMessages([
                    "packages.{$index}.quantity" => 'Package quantity must be greater than zero.',
                ]);
            }

            $unit = trim((string) ($raw['unit_of_measure'] ?? ''));
            if (UnitOfMeasure::tryFrom($unit) === null) {
                throw ValidationException::withMessages([
                    "packages.{$index}.unit_of_measure" => 'Select a valid package unit.',
                ]);
            }

            $selling = (int) ($raw['selling_price_paise'] ?? -1);
            $actual = (int) ($raw['actual_price_paise'] ?? -1);

            if ($selling < 0) {
                throw ValidationException::withMessages([
                    "packages.{$index}.selling_price_paise" => 'Selling price must be zero or greater.',
                ]);
            }

            if ($actual < 0) {
                throw ValidationException::withMessages([
                    "packages.{$index}.actual_price_paise" => 'Comparison price must be zero or greater.',
                ]);
            }

            if ($selling > $actual) {
                throw ValidationException::withMessages([
                    "packages.{$index}.selling_price_paise" => 'Selling price cannot exceed the comparison price (MRP).',
                ]);
            }

            $packageId = null;
            if (array_key_exists('id', $raw) && $raw['id'] !== null && $raw['id'] !== '') {
                $packageId = (int) $raw['id'];
                if ($packageId <= 0) {
                    throw ValidationException::withMessages([
                        "packages.{$index}.id" => 'Invalid package option id.',
                    ]);
                }

                if ($productId !== null) {
                    $owned = ProductPackage::query()
                        ->whereKey($packageId)
                        ->where('product_id', $productId)
                        ->exists();

                    if (! $owned) {
                        throw ValidationException::withMessages([
                            "packages.{$index}.id" => 'Package option does not belong to this product.',
                        ]);
                    }
                }
            }

            $key = $this->normalizeQuantityKey($quantity).'|'.$unit;
            if (isset($seenKeys[$key])) {
                throw ValidationException::withMessages([
                    "packages.{$index}.quantity" => 'Duplicate package size for the same unit is not allowed.',
                ]);
            }
            $seenKeys[$key] = true;

            $isDefault = (bool) ($raw['is_default'] ?? false);
            if ($isDefault) {
                $defaultCount++;
            }

            $normalized[] = [
                'id' => $packageId,
                'quantity' => $quantity,
                'unit_of_measure' => $unit,
                'selling_price_paise' => $selling,
                'actual_price_paise' => $actual,
                'is_default' => $isDefault,
                'display_order' => $index,
            ];
        }

        if ($defaultCount === 0) {
            $normalized[0]['is_default'] = true;
        } elseif ($defaultCount > 1) {
            throw ValidationException::withMessages([
                'packages' => 'Exactly one package option must be marked as the default.',
            ]);
        }

        return $normalized;
    }

    private function normalizeQuantityKey(float $quantity): string
    {
        return rtrim(rtrim(number_format($quantity, 3, '.', ''), '0'), '.') ?: '0';
    }
}
