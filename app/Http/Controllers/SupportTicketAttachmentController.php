<?php

namespace App\Http\Controllers;

use App\Models\SupportTicketAttachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SupportTicketAttachmentController extends Controller
{
    public function download(SupportTicketAttachment $attachment): StreamedResponse
    {
        return $this->stream($attachment, inline: false);
    }

    public function inline(SupportTicketAttachment $attachment): StreamedResponse
    {
        return $this->stream($attachment, inline: true);
    }

    private function stream(SupportTicketAttachment $attachment, bool $inline): StreamedResponse
    {
        $ticket = $attachment->ticket;
        abort_unless($ticket !== null, 404);

        Gate::authorize('downloadAttachment', $ticket);

        if ($attachment->message?->is_internal && auth()->user()?->customerProfile !== null) {
            abort(403);
        }

        $disk = (string) ($attachment->disk ?: 'local');
        $path = (string) $attachment->path;

        if ($path === '' || str_contains($path, '..') || ! Storage::disk($disk)->exists($path)) {
            abort(404);
        }

        $downloadName = $attachment->original_name !== ''
            ? $attachment->original_name
            : basename($path);

        $mime = (string) ($attachment->mime ?: 'application/octet-stream');
        if ($inline && ! str_starts_with($mime, 'image/')) {
            abort(404);
        }

        return Storage::disk($disk)->response(
            $path,
            $downloadName,
            [
                'Content-Type' => $mime,
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, max-age=300',
            ],
            $inline ? 'inline' : 'attachment',
        );
    }
}
