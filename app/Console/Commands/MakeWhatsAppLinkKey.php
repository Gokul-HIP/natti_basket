<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class MakeWhatsAppLinkKey extends Command
{
    protected $signature = 'whatsapp:make-link-key';

    protected $description = 'Generate a random 32-byte base64 key for WHATSAPP_LINK_KEY (does not modify .env)';

    public function handle(): int
    {
        $key = base64_encode(random_bytes(SODIUM_CRYPTO_AEAD_XCHACHA20POLY1305_IETF_KEYBYTES));

        $this->line($key);

        return self::SUCCESS;
    }
}
