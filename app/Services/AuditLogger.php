<?php

namespace App\Services;

use App\Models\AdminAuditLog;
use Illuminate\Database\Eloquent\Model;

class AuditLogger
{
    /**
     * Actor and source applied to every entry logged inside withContext(). Both are null outside it,
     * which leaves the logger behaving exactly as before (actor = the default guard user).
     */
    private static ?int $contextActorId = null;

    private static ?string $contextSource = null;

    /**
     * Sensitive keys stripped before persisting audit state snapshots.
     *
     * @var list<string>
     */
    private const REDACTED_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'token',
        'remember_token',
        'two_factor_secret',
        'two_factor_recovery_codes',
    ];

    /**
     * Run a callback so that audit entries written inside it carry an explicit actor and/or source.
     *
     * Used where the default auth guard cannot identify who acted: /w (webview) work that runs under the
     * storefront guard, and Razorpay webhooks, which have no user at all and are recorded with a system
     * source instead. The previous context is restored afterwards, so calls may be nested.
     *
     * @template TReturn
     *
     * @param  callable(): TReturn  $callback
     * @return TReturn
     */
    public static function withContext(callable $callback, ?int $actorId = null, ?string $source = null): mixed
    {
        $previousActorId = self::$contextActorId;
        $previousSource = self::$contextSource;

        self::$contextActorId = $actorId ?? $previousActorId;
        self::$contextSource = $source ?? $previousSource;

        try {
            return $callback();
        } finally {
            self::$contextActorId = $previousActorId;
            self::$contextSource = $previousSource;
        }
    }

    /**
     * Record an administrative security or operations audit event.
     *
     * @param  array<string, mixed>|null  $previousState
     * @param  array<string, mixed>|null  $newState
     */
    public function log(
        string $action,
        ?Model $subject = null,
        ?string $targetLabel = null,
        ?array $previousState = null,
        ?array $newState = null,
        ?string $reason = null,
    ): AdminAuditLog {
        if (self::$contextSource !== null) {
            $newState = ['source' => self::$contextSource, ...($newState ?? [])];
        }

        return AdminAuditLog::create([
            'actor_id' => self::$contextActorId ?? auth()->id(),
            'action' => $action,
            'subject_type' => $subject ? $subject::class : null,
            'subject_id' => $subject?->getKey(),
            'target_label' => $targetLabel !== null ? WhatsAppLinkToken::maskUrls($targetLabel) : null,
            'previous_state' => $previousState !== null ? $this->sanitize($previousState) : null,
            'new_state' => $newState !== null ? $this->sanitize($newState) : null,
            'reason' => $reason !== null ? WhatsAppLinkToken::maskUrls($reason) : null,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    /**
     * Recursively strip sensitive fields from state snapshots.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function sanitize(array $data): array
    {
        $clean = [];

        foreach ($data as $key => $value) {
            if (in_array(mb_strtolower((string) $key), self::REDACTED_KEYS, true)) {
                $clean[$key] = '[REDACTED]';

                continue;
            }

            $clean[$key] = is_array($value)
                ? $this->sanitize($value)
                : (is_string($value) ? WhatsAppLinkToken::maskUrls($value) : $value);
        }

        return $clean;
    }
}
