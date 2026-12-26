<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CatalogueMediaService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CatalogueMediaController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        if (
            Gate::denies('products.view')
            && Gate::denies('categories.view')
            && Gate::denies('agronomists.view')
            && Gate::denies('product-verifications.view')
            && Gate::denies('recipes.view')
        ) {
            abort(403);
        }

        $allowedPrefixes = [
            CatalogueMediaService::DIRECTORY_PRODUCTS.'/',
            CatalogueMediaService::DIRECTORY_CATEGORIES.'/',
            CatalogueMediaService::DIRECTORY_HIGHLIGHTS.'/',
            CatalogueMediaService::DIRECTORY_AGRONOMISTS.'/',
            CatalogueMediaService::DIRECTORY_VERIFICATIONS.'/',
            CatalogueMediaService::DIRECTORY_RECIPES.'/',
        ];

        $allowed = false;
        foreach ($allowedPrefixes as $prefix) {
            if (str_starts_with($path, $prefix)) {
                $allowed = true;
                break;
            }
        }

        if (str_contains($path, '..') || ! $allowed) {
            abort(404);
        }

        $disk = Storage::disk(CatalogueMediaService::DISK);

        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, null, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
