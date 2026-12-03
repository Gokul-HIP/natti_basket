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
        if (Gate::denies('products.view') && Gate::denies('categories.view')) {
            abort(403);
        }

        if (
            str_contains($path, '..')
            || (! str_starts_with($path, CatalogueMediaService::DIRECTORY_PRODUCTS.'/')
                && ! str_starts_with($path, CatalogueMediaService::DIRECTORY_CATEGORIES.'/'))
        ) {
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
