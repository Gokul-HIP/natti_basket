<?php

namespace App\Console\Commands;

use App\Services\SupportChatSessionService;
use Illuminate\Console\Command;

class ExpireSupportChatSessions extends Command
{
    /**
     * @var string
     */
    protected $signature = 'support:expire-chat-sessions';

    /**
     * @var string
     */
    protected $description = 'Record and broadcast support chat sessions that have passed their expiry time';

    public function handle(SupportChatSessionService $sessions): int
    {
        $count = $sessions->sweepExpired();

        $this->info("Expired {$count} support chat session(s).");

        return self::SUCCESS;
    }
}
