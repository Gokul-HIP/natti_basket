<?php

namespace App\Services;

use App\Models\Product;
use App\Models\User;
use App\Models\Wishlist;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class WishlistService
{
    /**
     * @return Collection<int, Wishlist>
     */
    public function listForUser(User $user): Collection
    {
        return Wishlist::query()
            ->where('user_id', $user->id)
            ->whereHas('product', static function ($query): void {
                $query->publishable();
            })
            ->with([
                'product' => static function ($query): void {
                    $query->publishable()->with([
                        'category:id,name,slug,is_active',
                        'primaryImage',
                        'images',
                        'packages',
                    ]);
                },
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function countForUser(User $user): int
    {
        return Wishlist::query()
            ->where('user_id', $user->id)
            ->whereHas('product', static function ($query): void {
                $query->publishable();
            })
            ->count();
    }

    /**
     * Admin customer-details view: all wishlist rows for the user, including
     * unpublished/unavailable products (handled safely in the UI).
     *
     * @return Collection<int, Wishlist>
     */
    public function listForAdmin(User $user): Collection
    {
        return Wishlist::query()
            ->where('user_id', $user->id)
            ->with([
                'product' => static function ($query): void {
                    $query->with([
                        'category:id,name,slug,is_active',
                        'primaryImage',
                        'packages',
                    ]);
                },
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->get();
    }

    public function countForAdmin(User $user): int
    {
        return Wishlist::query()
            ->where('user_id', $user->id)
            ->count();
    }

    /**
     * @return list<string>
     */
    public function savedSlugsForUser(User $user): array
    {
        return Wishlist::query()
            ->where('user_id', $user->id)
            ->whereHas('product', static function ($query): void {
                $query->publishable();
            })
            ->with('product:id,slug')
            ->get()
            ->pluck('product.slug')
            ->filter()
            ->values()
            ->all();
    }

    public function isSaved(User $user, Product $product): bool
    {
        return Wishlist::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->exists();
    }

    public function add(User $user, Product $product): Wishlist
    {
        if (! Product::query()->publishable()->whereKey($product->id)->exists()) {
            throw ValidationException::withMessages([
                'product' => 'Only published products can be saved to your wishlist.',
            ]);
        }

        return DB::transaction(function () use ($user, $product): Wishlist {
            $existing = Wishlist::query()
                ->where('user_id', $user->id)
                ->where('product_id', $product->id)
                ->first();

            if ($existing !== null) {
                return $existing;
            }

            return Wishlist::query()->create([
                'user_id' => $user->id,
                'product_id' => $product->id,
            ]);
        });
    }

    public function remove(User $user, Product $product): void
    {
        Wishlist::query()
            ->where('user_id', $user->id)
            ->where('product_id', $product->id)
            ->delete();
    }

    public function toggle(User $user, Product $product): bool
    {
        if ($this->isSaved($user, $product)) {
            $this->remove($user, $product);

            return false;
        }

        $this->add($user, $product);

        return true;
    }
}
