<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Services\WishlistService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WishlistController extends Controller
{
    public function toggle(Request $request, string $product, WishlistService $wishlists): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $resolved = Product::query()->publishable()->where('slug', $product)->firstOrFail();
        $saved = $wishlists->toggle($user, $resolved);

        return response()->json([
            'saved' => $saved,
            'count' => $wishlists->countForUser($user),
            'slug' => $resolved->slug,
        ]);
    }

    public function destroy(Request $request, string $product, WishlistService $wishlists): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        $resolved = Product::query()->where('slug', $product)->firstOrFail();
        $wishlists->remove($user, $resolved);

        return response()->json([
            'saved' => false,
            'count' => $wishlists->countForUser($user),
            'slug' => $resolved->slug,
        ]);
    }

    public function status(Request $request, WishlistService $wishlists): JsonResponse
    {
        $user = $request->user();
        abort_unless($user !== null, 401);

        return response()->json([
            'count' => $wishlists->countForUser($user),
            'slugs' => $wishlists->savedSlugsForUser($user),
        ]);
    }
}
