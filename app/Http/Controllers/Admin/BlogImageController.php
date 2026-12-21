<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BlogImage;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BlogImageController extends Controller
{
    public function __invoke(BlogImage $image): StreamedResponse
    {
        abort_if(Gate::denies('blogs.view'), 403);

        $disk = Storage::disk($image->disk);

        abort_unless($disk->exists($image->path), 404);

        return $disk->response($image->path, null, [
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
