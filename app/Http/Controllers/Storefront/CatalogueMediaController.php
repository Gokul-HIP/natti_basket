<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Agronomist;
use App\Models\Category;
use App\Models\ProductHighlight;
use App\Models\ProductImage;
use App\Models\Recipe;
use App\Services\CatalogueMediaService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogueMediaController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        if (
            str_contains($path, '..')
            || (! str_starts_with($path, CatalogueMediaService::DIRECTORY_PRODUCTS.'/')
                && ! str_starts_with($path, CatalogueMediaService::DIRECTORY_CATEGORIES.'/')
                && ! str_starts_with($path, CatalogueMediaService::DIRECTORY_HIGHLIGHTS.'/')
                && ! str_starts_with($path, CatalogueMediaService::DIRECTORY_AGRONOMISTS.'/')
                && ! str_starts_with($path, CatalogueMediaService::DIRECTORY_RECIPES.'/'))
        ) {
            abort(404);
        }

        $allowed = false;

        if (str_starts_with($path, CatalogueMediaService::DIRECTORY_PRODUCTS.'/')) {
            $allowed = ProductImage::query()
                ->where('path', $path)
                ->whereHas('product', static function ($query): void {
                    $query->publishable();
                })
                ->exists();
        }

        if (str_starts_with($path, CatalogueMediaService::DIRECTORY_CATEGORIES.'/')) {
            $allowed = Category::query()
                ->active()
                ->where('image_path', $path)
                ->exists();
        }

        if (str_starts_with($path, CatalogueMediaService::DIRECTORY_HIGHLIGHTS.'/')) {
            $allowed = ProductHighlight::query()
                ->active()
                ->where('icon_path', $path)
                ->whereHas('product', static function ($query): void {
                    $query->publishable();
                })
                ->exists();
        }

        if (str_starts_with($path, CatalogueMediaService::DIRECTORY_AGRONOMISTS.'/')) {
            // Only photos of agronomists who currently hold an approved verification on a publishable product.
            $allowed = Agronomist::query()
                ->active()
                ->where('photo_path', $path)
                ->whereHas('currentVerifiedProducts', static function ($verification): void {
                    $verification->whereHas('product', static fn ($product) => $product->publishable());
                })
                ->exists();
        }

        if (str_starts_with($path, CatalogueMediaService::DIRECTORY_RECIPES.'/')) {
            $allowed = Recipe::query()
                ->published()
                ->where('thumbnail_path', $path)
                ->exists();
        }

        if (! $allowed) {
            abort(404);
        }

        $disk = Storage::disk(CatalogueMediaService::DISK);

        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, null, [
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
