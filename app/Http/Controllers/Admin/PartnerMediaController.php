<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\PartnerMediaService;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PartnerMediaController extends Controller
{
    public function __invoke(string $path): StreamedResponse
    {
        if (Gate::denies('delivery-partners.view') && Gate::denies('delivery-partners.workspace')) {
            abort(403);
        }

        if (str_contains($path, '..') || ! str_starts_with($path, PartnerMediaService::DIRECTORY.'/')) {
            abort(404);
        }

        $disk = Storage::disk(PartnerMediaService::DISK);
        if (! $disk->exists($path)) {
            abort(404);
        }

        return $disk->response($path, null, ['Cache-Control' => 'private, max-age=3600']);
    }
}
