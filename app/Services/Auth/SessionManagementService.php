<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SessionManagementService
{
    public const LOGOUT_ALL_MAX_ATTEMPTS = 5;

    public const LOGOUT_ALL_DECAY_SECONDS = 60;

    /**
     * @return Collection<int, array{
     *     token: string,
     *     device: string,
     *     platform: string,
     *     ip_address: string|null,
     *     last_active_at: Carbon,
     *     last_active_label: string,
     *     is_current: bool
     * }>
     */
    public function listActiveSessions(User $user, string $currentSessionId): Collection
    {
        $threshold = $this->activityThreshold();

        return DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', $threshold)
            ->orderByDesc('last_activity')
            ->get()
            ->map(function (object $session) use ($currentSessionId): array {
                $meta = $this->describeUserAgent($session->user_agent);
                $lastActive = now()->createFromTimestamp((int) $session->last_activity);
                $isCurrent = hash_equals($currentSessionId, (string) $session->id);

                return [
                    'token' => $this->publicToken((string) $session->id),
                    'device' => $meta['browser'],
                    'platform' => $meta['platform'],
                    'ip_address' => $session->ip_address,
                    'last_active_at' => $lastActive,
                    'last_active_label' => $isCurrent
                        ? 'Current session'
                        : $lastActive->diffForHumans(),
                    'is_current' => $isCurrent,
                ];
            })
            ->values();
    }

    /**
     * @throws ValidationException
     */
    public function assertPassword(User $user, string $password): void
    {
        $throttleKey = $this->logoutAllThrottleKey($user);

        if (RateLimiter::tooManyAttempts($throttleKey, self::LOGOUT_ALL_MAX_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            throw ValidationException::withMessages([
                'password' => ["Too many attempts. Try again in {$seconds} seconds."],
            ]);
        }

        if (! Hash::check($password, (string) $user->password)) {
            RateLimiter::hit($throttleKey, self::LOGOUT_ALL_DECAY_SECONDS);

            throw ValidationException::withMessages([
                'password' => ['The password is incorrect.'],
            ]);
        }

        RateLimiter::clear($throttleKey);
    }

    /**
     * Delete every database session for the user. Caller must log out and
     * invalidate the current request session afterwards.
     */
    public function revokeAllSessions(User $user): int
    {
        $deleted = DB::table('sessions')
            ->where('user_id', $user->id)
            ->delete();

        $user->setRememberToken(Str::random(60));
        $user->save();

        return $deleted;
    }

    /**
     * Terminate one non-current session belonging to the user.
     *
     * @throws ValidationException
     */
    public function revokeSession(User $user, string $publicToken, string $currentSessionId): void
    {
        $session = $this->findOwnedActiveSession($user, $publicToken);

        if ($session === null) {
            throw ValidationException::withMessages([
                'session' => ['That device session is no longer available.'],
            ]);
        }

        if (hash_equals($currentSessionId, (string) $session->id)) {
            throw ValidationException::withMessages([
                'session' => ['Use Sign Out to end the current device session.'],
            ]);
        }

        DB::table('sessions')
            ->where('id', $session->id)
            ->where('user_id', $user->id)
            ->delete();
    }

    public function publicToken(string $sessionId): string
    {
        return hash_hmac('sha256', $sessionId, (string) config('app.key'));
    }

    public function logoutAllThrottleKey(User $user): string
    {
        return 'session-logout-all:'.$user->id.'|'.request()->ip();
    }

    /**
     * @return array{browser: string, platform: string}
     */
    public function describeUserAgent(?string $userAgent): array
    {
        $ua = trim((string) $userAgent);

        if ($ua === '') {
            return [
                'browser' => 'Unknown browser',
                'platform' => 'Unknown device',
            ];
        }

        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Chrome/') && ! str_contains($ua, 'Edg/') => 'Chrome',
            str_contains($ua, 'Safari/') && ! str_contains($ua, 'Chrome/') => 'Safari',
            str_contains($ua, 'Firefox/') => 'Firefox',
            default => 'Browser',
        };

        $platform = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        return [
            'browser' => $browser,
            'platform' => $platform,
        ];
    }

    private function activityThreshold(): int
    {
        $lifetimeMinutes = (int) config('session.lifetime', 120);

        return now()->subMinutes($lifetimeMinutes)->getTimestamp();
    }

    private function findOwnedActiveSession(User $user, string $publicToken): ?object
    {
        $threshold = $this->activityThreshold();

        return DB::table('sessions')
            ->where('user_id', $user->id)
            ->where('last_activity', '>=', $threshold)
            ->get()
            ->first(fn (object $session): bool => hash_equals(
                $publicToken,
                $this->publicToken((string) $session->id)
            ));
    }
}
