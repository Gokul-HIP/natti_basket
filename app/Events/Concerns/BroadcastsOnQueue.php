<?php

namespace App\Events\Concerns;

/**
 * Realtime pushes are best effort: they run on the queue so a page never waits on Reverb, and a Reverb
 * outage only fails (and retries) the queued job. The persisted notification / ticket message is the source of truth.
 */
trait BroadcastsOnQueue
{
    public int $tries = 2;

    public int $timeout = 10;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [5];
    }
}
