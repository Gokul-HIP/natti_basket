<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class CatalogueMediaService
{
    public const DISK = 'local';

    public const DIRECTORY_PRODUCTS = 'catalogue/products';

    public const DIRECTORY_CATEGORIES = 'catalogue/categories';

    public const DIRECTORY_HIGHLIGHTS = 'catalogue/highlights';

    public const DIRECTORY_AGRONOMISTS = 'catalogue/agronomists';

    public const DIRECTORY_VERIFICATIONS = 'catalogue/verifications';

    public const DIRECTORY_RECIPES = 'catalogue/recipes';

    public const DIRECTORY_BLOGS = 'catalogue/blogs';

    public const MAX_FILE_SIZE_KB = 2048;

    public const MAX_PRODUCT_IMAGES = 8;

    /** @var list<string> */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /**
     * Validate actual image content (magic bytes + getimagesize) and store safely.
     *
     * @return array{path: string, mime: string, size: int, original_name: string}
     *
     * @throws ValidationException
     */
    public function storeImage(UploadedFile $file, string $directory, string $errorKey = 'image'): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $errorKey => 'The uploaded image could not be processed. Please try again.',
            ]);
        }

        $sizeBytes = (int) $file->getSize();
        if ($sizeBytes <= 0 || $sizeBytes > self::MAX_FILE_SIZE_KB * 1024) {
            throw ValidationException::withMessages([
                $errorKey => 'Each image must be under '.(self::MAX_FILE_SIZE_KB / 1024).' MB.',
            ]);
        }

        $realPath = $file->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages([
                $errorKey => 'Uploaded temporary file is missing.',
            ]);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->file($realPath);
        $imageInfo = @getimagesize($realPath);

        if (
            ! is_string($detectedMime)
            || ! in_array($detectedMime, self::ALLOWED_MIMES, true)
            || $imageInfo === false
            || ! in_array($imageInfo['mime'] ?? '', self::ALLOWED_MIMES, true)
        ) {
            throw ValidationException::withMessages([
                $errorKey => 'Only valid JPEG, PNG, or WebP images are allowed.',
            ]);
        }

        $extension = match ($detectedMime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };

        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs($directory, $filename, ['disk' => self::DISK]);

        if ($storedPath === false) {
            throw ValidationException::withMessages([
                $errorKey => 'Failed to save image to storage.',
            ]);
        }

        return [
            'path' => $storedPath,
            'mime' => $detectedMime,
            'size' => $sizeBytes,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 120, ''),
        ];
    }

    /**
     * Delete a stored image only if it exists and is no longer referenced anywhere.
     *
     * @param  list<string>  $stillReferencedPaths
     */
    public function deleteIfUnreferenced(?string $path, array $stillReferencedPaths = []): void
    {
        if (! is_string($path) || $path === '') {
            return;
        }

        if (in_array($path, $stillReferencedPaths, true)) {
            return;
        }

        if (str_contains($path, '..')) {
            return;
        }

        if (Storage::disk(self::DISK)->exists($path)) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    public function urlFor(?string $path): ?string
    {
        if (! is_string($path) || $path === '') {
            return null;
        }

        return route('admin.catalogue.media', ['path' => $path], false);
    }
}
