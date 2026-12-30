<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Subscription;
use App\Models\SubscriptionPause;
use App\Services\SubscriptionPriceCalculator;
use App\Services\SubscriptionScheduleService;
use App\Services\SubscriptionSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class SubscriptionApiController extends Controller
{
    public function quote(Request $request, SubscriptionPriceCalculator $calculator): JsonResponse
    {
        if (! SubscriptionSettings::isAvailableForCustomers()) {
            return response()->json(['message' => 'Subscriptions are not available right now.'], 404);
        }

        $validated = $request->validate([
            'members' => ['required', 'integer', 'min:1', 'max:'.SubscriptionSettings::MAX_MEMBERS],
        ]);

        try {
            $quote = $calculator->quote((int) $validated['members']);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Unable to calculate price for that member count.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json($quote);
    }

    public function toggleAutoRenew(Request $request): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'subscription_id' => ['required', 'integer'],
            'auto_renew' => ['required', 'boolean'],
        ]);

        /** @var Subscription|null $subscription */
        $subscription = Subscription::query()
            ->where('id', (int) $validated['subscription_id'])
            ->where('user_id', $user->id)
            ->first();

        if ($subscription === null) {
            return response()->json(['message' => 'Subscription not found.'], 404);
        }

        $subscription->auto_renew = (bool) $validated['auto_renew'];
        $subscription->save();

        return response()->json([
            'ok' => true,
            'auto_renew' => (bool) $subscription->auto_renew,
        ]);
    }

    public function addVacation(Request $request, SubscriptionScheduleService $scheduleService): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'subscription_id' => ['required', 'integer'],
            'from_date' => ['required', 'date_format:Y-m-d'],
            'to_date' => ['required', 'date_format:Y-m-d'],
            'note' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var Subscription|null $subscription */
        $subscription = Subscription::query()
            ->where('id', (int) $validated['subscription_id'])
            ->where('user_id', $user->id)
            ->first();

        if ($subscription === null) {
            return response()->json(['message' => 'Subscription not found.'], 404);
        }

        try {
            $pause = $scheduleService->applyPause(
                subscription: $subscription,
                fromDate: CarbonImmutable::parse($validated['from_date'], 'Asia/Kolkata'),
                toDate: CarbonImmutable::parse($validated['to_date'], 'Asia/Kolkata'),
                requestedBy: 'customer',
                actorUserId: $user->id,
                channel: 'app',
                note: $validated['note'] ?? null,
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?? 'Could not schedule vacation.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'pause_id' => $pause->id,
            'from_date' => $pause->from_date->toDateString(),
            'to_date' => $pause->to_date->toDateString(),
            'days' => $pause->days,
            'end_date' => $subscription->fresh()->end_date?->toDateString(),
        ]);
    }

    public function cancelVacation(Request $request, int $pauseId, SubscriptionScheduleService $scheduleService): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        /** @var SubscriptionPause|null $pause */
        $pause = SubscriptionPause::query()
            ->with('subscription')
            ->where('id', $pauseId)
            ->whereHas('subscription', fn ($q) => $q->where('user_id', $user->id))
            ->first();

        if ($pause === null) {
            return response()->json(['message' => 'Vacation not found.'], 404);
        }

        try {
            $updated = $scheduleService->cancelPause(
                pause: $pause,
                overrideCutoff: false,
                actorUserId: $user->id,
                actorType: 'customer',
            );
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?? 'Could not cancel vacation.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'pause_id' => $updated->id,
            'status' => $updated->status->value,
        ]);
    }

    public function changeSlot(Request $request, SubscriptionScheduleService $scheduleService): JsonResponse
    {
        $user = $request->user();
        if ($user === null) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $validated = $request->validate([
            'subscription_id' => ['required', 'integer'],
            'slot_id' => ['required', 'integer'],
        ]);

        $subscription = Subscription::query()
            ->with('slot')
            ->where('id', (int) $validated['subscription_id'])
            ->where('user_id', $user->id)
            ->first();

        if ($subscription === null) {
            return response()->json(['message' => 'Subscription not found.'], 404);
        }

        $slot = \App\Models\SubscriptionSlot::query()->find((int) $validated['slot_id']);
        if ($slot === null) {
            return response()->json(['message' => 'Selected delivery slot not found.'], 422);
        }

        try {
            $result = $scheduleService->changeSlot($subscription, $slot, $user, 'customer');
        } catch (ValidationException $e) {
            return response()->json([
                'message' => collect($e->errors())->flatten()->first() ?? 'Could not change delivery slot.',
                'errors' => $e->errors(),
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'slot_name' => $slot->name,
            'window' => $slot->displayWindow(),
            'effective_date' => $result['effective_date'],
        ]);
    }
}
