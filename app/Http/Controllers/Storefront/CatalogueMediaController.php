<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ProductImage;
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
                && ! str_starts_with($path, CatalogueMediaService::DIRECTORY_CATEGORIES.'/'))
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
