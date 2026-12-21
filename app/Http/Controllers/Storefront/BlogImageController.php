<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Blog;
use App\Models\BlogImage;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BlogImageController extends Controller
{
    /**
     * Serves a blog image only while its blog is publicly visible
     * (global Blog switch on, blog enabled, published_at reached).
     */
    public function __invoke(int $image): StreamedResponse
    {
        $record = BlogImage::query()
            ->whereNotNull('blog_id')
            ->whereIn('blog_id', Blog::query()->visibleToShoppers()->select('id'))
            ->find($image);

        abort_if($record === null, 404);

        $disk = Storage::disk($record->disk);

        abort_unless($disk->exists($record->path), 404);

        return $disk->response($record->path, null, [
            'Cache-Control' => 'public, max-age=300',
        ]);
    }
}
