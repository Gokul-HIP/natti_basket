<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PartnerMediaService
{
    public const DISK = 'local';

    public const DIRECTORY = 'delivery-partners/photos';

    public const MAX_FILE_SIZE_KB = 2048;

    /** @var list<string> */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
    ];

    /**
     * @return array{path: string, mime: string, size: int}
     *
     * @throws ValidationException
     */
    public function storePhoto(UploadedFile $file, string $errorKey = 'profilePhoto'): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([$errorKey => 'Uploaded photo could not be processed.']);
        }

        $sizeBytes = (int) $file->getSize();
        if ($sizeBytes <= 0 || $sizeBytes > self::MAX_FILE_SIZE_KB * 1024) {
            throw ValidationException::withMessages([$errorKey => 'Profile photo must be under 2 MB.']);
        }

        $realPath = $file->getRealPath();
        $finfo = $realPath ? new \finfo(FILEINFO_MIME_TYPE) : null;
        $mime = ($realPath && $finfo) ? $finfo->file($realPath) : null;
        $info = $realPath ? @getimagesize($realPath) : false;

        if (! is_string($mime) || ! in_array($mime, self::ALLOWED_MIMES, true) || $info === false) {
            throw ValidationException::withMessages([$errorKey => 'Only valid JPEG, PNG, or WebP images are allowed.']);
        }

        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };

        $storedPath = $file->storeAs(self::DIRECTORY, Str::uuid()->toString().'.'.$ext, ['disk' => self::DISK]);
        if ($storedPath === false) {
            throw ValidationException::withMessages([$errorKey => 'Failed to save profile photo.']);
        }

        return ['path' => $storedPath, 'mime' => $mime, 'size' => $sizeBytes];
    }

    public function deleteIfExists(?string $path): void
    {
        if (! is_string($path) || $path === '' || str_contains($path, '..')) {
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

        return route('admin.delivery-partners.media', ['path' => $path]);
    }
}
