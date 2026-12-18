<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SupportTicketMediaService
{
    public const DISK = 'local';

    public const DIRECTORY = 'support-tickets';

    public const MAX_FILE_SIZE_KB = 2048;

    public const MAX_FILES_PER_MESSAGE = 3;

    /** @var list<string> */
    public const ALLOWED_MIMES = [
        'image/jpeg',
        'image/png',
        'image/webp',
        'application/pdf',
    ];

    /**
     * @return array{path: string, mime: string, size: int, original_name: string, disk: string}
     */
    public function store(UploadedFile $file, int $ticketId, string $errorKey = 'attachments'): array
    {
        if (! $file->isValid()) {
            throw ValidationException::withMessages([
                $errorKey => 'One of the uploaded files could not be processed.',
            ]);
        }

        $sizeBytes = (int) $file->getSize();
        if ($sizeBytes <= 0 || $sizeBytes > self::MAX_FILE_SIZE_KB * 1024) {
            throw ValidationException::withMessages([
                $errorKey => 'Each attachment must be under '.(self::MAX_FILE_SIZE_KB / 1024).' MB.',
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
        if (! is_string($detectedMime) || ! in_array($detectedMime, self::ALLOWED_MIMES, true)) {
            throw ValidationException::withMessages([
                $errorKey => 'Only JPEG, PNG, WebP images or PDF files are allowed.',
            ]);
        }

        if (str_starts_with($detectedMime, 'image/')) {
            $imageInfo = @getimagesize($realPath);
            if ($imageInfo === false || ! in_array($imageInfo['mime'] ?? '', self::ALLOWED_MIMES, true)) {
                throw ValidationException::withMessages([
                    $errorKey => 'Only valid JPEG, PNG, or WebP images are allowed.',
                ]);
            }
        } elseif ($detectedMime === 'application/pdf') {
            $header = (string) file_get_contents($realPath, false, null, 0, 5);
            if ($header !== '%PDF-') {
                throw ValidationException::withMessages([
                    $errorKey => 'The PDF file is invalid.',
                ]);
            }
        }

        $extension = match ($detectedMime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
            'application/pdf' => 'pdf',
            default => 'bin',
        };

        $directory = self::DIRECTORY.'/'.$ticketId;
        $filename = Str::uuid()->toString().'.'.$extension;
        $storedPath = $file->storeAs($directory, $filename, ['disk' => self::DISK]);

        if ($storedPath === false) {
            throw ValidationException::withMessages([
                $errorKey => 'Failed to save the attachment.',
            ]);
        }

        return [
            'disk' => self::DISK,
            'path' => $storedPath,
            'mime' => $detectedMime,
            'size' => $sizeBytes,
            'original_name' => Str::limit(basename($file->getClientOriginalName()), 120, ''),
        ];
    }

    public function delete(string $path, string $disk = self::DISK): void
    {
        if ($path === '' || str_contains($path, '..')) {
            return;
        }

        Storage::disk($disk)->delete($path);
    }
}
