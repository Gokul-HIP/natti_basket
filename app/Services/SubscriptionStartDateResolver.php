<?php

namespace App\Services;

use App\Support\Time12h;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Resolves customer start-date choices ("tomorrow" / "next_week") in Asia/Kolkata.
 */
class SubscriptionStartDateResolver
{
    public const TIMEZONE = 'Asia/Kolkata';

    public const CHOICE_TOMORROW = 'tomorrow';

    public const CHOICE_NEXT_WEEK = 'next_week';

    /**
     * @throws ValidationException
     */
    public function resolve(string $choice, ?CarbonImmutable $now = null): CarbonImmutable
    {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $today = $now->startOfDay();

        return match ($choice) {
            self::CHOICE_TOMORROW => $this->resolveTomorrow($now, $today),
            self::CHOICE_NEXT_WEEK => $this->resolveNextWeek($today),
            default => throw ValidationException::withMessages([
                'start_date' => 'Invalid start date choice. Choose tomorrow or next week.',
            ]),
        };
    }

    /**
     * Whether starting tomorrow is currently allowed under the configured same-day cutoff.
     */
    public function canStartTomorrow(?CarbonImmutable $now = null): bool
    {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $cutoff = SubscriptionSettings::sameDayCutoffTime();

        if ($cutoff === null) {
            return true;
        }

        return $now->format('H:i') <= $cutoff;
    }

    /**
     * Earliest allowed date for a pause or early-resume request based on notice_cutoff_time.
     */
    public function earliestNoticeDate(?CarbonImmutable $now = null): CarbonImmutable
    {
        $now = ($now ?? CarbonImmutable::now(self::TIMEZONE))->setTimezone(self::TIMEZONE);
        $today = $now->startOfDay();
        $cutoff = SubscriptionSettings::noticeCutoffTime();

        return $now->format('H:i') <= $cutoff
            ? $today->addDay()
            : $today->addDays(2);
    }

    private function resolveTomorrow(CarbonImmutable $now, CarbonImmutable $today): CarbonImmutable
    {
        $cutoff = SubscriptionSettings::sameDayCutoffTime();

        if ($cutoff !== null && $now->format('H:i') > $cutoff) {
            throw ValidationException::withMessages([
                'start_date' => sprintf('The %s cut-off for starting tomorrow has passed.', Time12h::format($cutoff)),
            ]);
        }

        return $today->addDay();
    }

    private function resolveNextWeek(CarbonImmutable $today): CarbonImmutable
    {
        $targetDay = SubscriptionSettings::weekStartDay(); // 1 (Mon) .. 7 (Sun)
        $daysAhead = ($targetDay - $today->dayOfWeekIso + 7) % 7;

        if ($daysAhead === 0) {
            $daysAhead = 7;
        }

        return $today->addDays($daysAhead);
    }
}
