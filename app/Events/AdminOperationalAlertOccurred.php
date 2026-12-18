<?php

namespace App\Events;

use App\Enums\AdminNotificationType;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class AdminOperationalAlertOccurred implements ShouldDispatchAfterCommit
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param  array<string, mixed>  $meta
     * @param  list<int>|null  $recipientUserIds
     */
    public function __construct(
        public readonly AdminNotificationType $type,
        public readonly string $title,
        public readonly string $message,
        public readonly ?string $actionUrl = null,
        public readonly ?string $relatedType = null,
        public readonly int|string|null $relatedId = null,
        public readonly array $meta = [],
        public readonly ?string $dedupeKey = null,
        public readonly ?array $recipientUserIds = null,
    ) {}
}
