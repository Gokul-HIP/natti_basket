<?php

namespace App\Listeners;

use App\Events\AdminOperationalAlertOccurred;
use App\Services\AdminNotifier;

/**
 * Runs synchronously after the originating DB transaction commits
 * (see AdminOperationalAlertOccurred::ShouldDispatchAfterCommit) so
 * database notifications + ShouldBroadcastNow pushes land without a queue worker.
 */
class SendAdminOperationalAlert
{
    public function __construct(public AdminNotifier $notifier) {}

    public function handle(AdminOperationalAlertOccurred $event): void
    {
        $this->notifier->dispatch($event);
    }
}
