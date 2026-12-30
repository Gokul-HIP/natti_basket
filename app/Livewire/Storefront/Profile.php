<?php

namespace App\Livewire\Storefront;

use App\Enums\SubscriptionDeliveryStatus;
use App\Enums\SubscriptionPauseStatus;
use App\Enums\SubscriptionStatus;
use App\Models\CustomerAddress;
use App\Models\Subscription;
use App\Services\Auth\SessionManagementService;
use App\Services\CustomerPortalService;
use App\Services\SubscriptionSettings;
use App\Services\SubscriptionStartDateResolver;
use App\Services\SubscriptionStatusService;
use App\Services\WishlistService;
use App\Support\Time12h;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

class Profile extends Component
{
    public string $password = '';

    public bool $confirmLogoutAll = false;

    public bool $confirmRevokeToken = false;

    #[Locked]
    public string $pendingRevokeToken = '';

    public string $statusMessage = '';

    public string $statusTone = 'success';

    public bool $editingPersonal = false;

    public string $fullName = '';

    public string $dateOfBirth = '';

    public string $profileNoticeMessage = '';

    public string $profileNoticeTitle = '';

    public string $profileNoticeTone = 'success';

    public function mount(): void
    {
        $this->hydratePersonalForm();
    }

    public function startEditPersonal(): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login'), navigate: false);

            return;
        }

        if ($user->customerProfile === null) {
            return;
        }

        $this->hydratePersonalForm();
        $this->editingPersonal = true;
        $this->resetValidation();
    }

    public function cancelEditPersonal(): void
    {
        $this->hydratePersonalForm();
        $this->editingPersonal = false;
        $this->resetValidation();
    }

    public function dismissProfileNotice(): void
    {
        $this->profileNoticeMessage = '';
        $this->profileNoticeTitle = '';
    }

    public function savePersonal(CustomerPortalService $portal): void
    {
        $user = Auth::user();
        if ($user === null) {
            $this->redirect(route('login'), navigate: false);

            return;
        }

        if ($user->customerProfile === null) {
            abort(403);
        }

        $this->fullName = trim($this->fullName);
        $this->dateOfBirth = trim($this->dateOfBirth);

        $validated = $this->validate([
            'fullName' => ['required', 'string', 'min:2', 'max:120'],
            'dateOfBirth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
        ], [
            'fullName.required' => 'Enter your full name.',
            'fullName.min' => 'Enter your full name.',
            'dateOfBirth.before_or_equal' => "Date of birth can't be in the future.",
        ]);

        $portal->updateOwnProfile($user, [
            'name' => $validated['fullName'],
            'date_of_birth' => $validated['dateOfBirth'] !== '' ? $validated['dateOfBirth'] : null,
        ]);

        $user->refresh()->load('customerProfile');
        $this->hydratePersonalForm();
        $this->editingPersonal = false;
        $this->profileNoticeTone = 'success';
        $this->profileNoticeTitle = 'Profile updated:';
        $this->profileNoticeMessage = 'Your personal information has been saved.';
    }

    #[On('open-logout-all')]
    public function openLogoutAll(): void
    {
        $this->resetValidation();
        $this->password = '';
        $this->confirmLogoutAll = true;
        $this->confirmRevokeToken = false;
        $this->pendingRevokeToken = '';
    }

    public function closeLogoutAll(): void
    {
        $this->confirmLogoutAll = false;
        $this->password = '';
        $this->resetValidation();
    }

    public function logoutFromAllDevices(SessionManagementService $sessions): mixed
    {
        $user = Auth::user();

        if ($user === null) {
            return $this->redirect(route('login'), navigate: false);
        }

        $this->validate([
            'password' => ['required', 'string'],
        ]);

        try {
            $sessions->assertPassword($user, $this->password);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages([
                'password' => $exception->errors()['password'] ?? ['The password is incorrect.'],
            ]);
        }

        $sessions->revokeAllSessions($user);

        Auth::guard('web')->logout();

        $request = request();
        if ($request->hasSession()) {
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        session()->flash('status', 'You have been signed out from all devices.');

        return $this->redirect(route('login'), navigate: false);
    }

    public function confirmRevoke(string $token): void
    {
        $this->resetValidation();
        $this->pendingRevokeToken = $token;
        $this->confirmRevokeToken = true;
        $this->confirmLogoutAll = false;
    }

    public function closeRevoke(): void
    {
        $this->confirmRevokeToken = false;
        $this->pendingRevokeToken = '';
        $this->resetValidation();
    }

    public function revokeDevice(SessionManagementService $sessions): void
    {
        $user = Auth::user();

        if ($user === null) {
            $this->redirect(route('login'), navigate: false);

            return;
        }

        $this->validate([
            'pendingRevokeToken' => ['required', 'string', 'size:64'],
        ]);

        try {
            $sessions->revokeSession(
                $user,
                $this->pendingRevokeToken,
                $this->currentSessionId(),
            );
        } catch (ValidationException $exception) {
            $this->statusTone = 'error';
            $this->statusMessage = $exception->errors()['session'][0]
                ?? 'Unable to sign out that device.';
            $this->closeRevoke();

            return;
        }

        $this->closeRevoke();
        $this->statusTone = 'success';
        $this->statusMessage = 'That device has been signed out.';
    }

    public function render(
        SessionManagementService $sessions,
        CustomerPortalService $portal,
        WishlistService $wishlists,
    ): View {
        $user = Auth::user();
        $deviceSessions = $user === null
            ? collect()
            : $sessions->listActiveSessions($user, $this->currentSessionId());

        $customerProfile = $user?->customerProfile;
        $hasCustomerProfile = $customerProfile !== null;

        if ($hasCustomerProfile) {
            $activeAddresses = $portal->listOwnAddresses($user)
                ->filter(static fn (CustomerAddress $address): bool => $address->is_active)
                ->values();
            $defaultAddress = $activeAddresses->firstWhere('is_default', true);
            $savedAddressesCount = $activeAddresses->count();
            $activeOrdersCount = $portal->countOwnOrdersByFilter($user)['active'];
            $summaryStats = $portal->profileSummaryStats($customerProfile);
        } else {
            $defaultAddress = null;
            $savedAddressesCount = 0;
            $activeOrdersCount = 0;
            $summaryStats = [
                'fresh_dispatches_delivered' => 0,
                'local_farm_spent_paise' => 0,
                'native_produce_kg' => null,
            ];
        }

        $wishlistCount = $user !== null ? $wishlists->countForUser($user) : 0;
        $memberSince = $customerProfile?->created_at ?? $user?->created_at;

        $mySubscription = null;
        $subscriptionDeliveredCount = 0;
        $nextScheduledDelivery = null;
        $activePause = null;
        $upcomingPauses = collect();
        $subscriptionExtraDays = 0;
        $subscriptionSidebarChip = null;
        $effectiveSubscriptionStatus = null;
        $statusService = app(SubscriptionStatusService::class);
        $nowIst = CarbonImmutable::now('Asia/Kolkata');
        $todayIst = $nowIst->toDateString();

        if ($user !== null) {
            $mySubscription = Subscription::query()
                ->with(['slot', 'pauses'])
                ->where('user_id', $user->id)
                ->whereIn('status', ['pending_payment', 'upcoming', 'active', 'paused', 'completed', 'cancelled'])
                ->latest('id')
                ->first();

            if ($mySubscription !== null) {
                $subscriptionDeliveredCount = $mySubscription->deliveries()
                    ->where('status', SubscriptionDeliveryStatus::Delivered->value)
                    ->count();

                $effectiveSubscriptionStatus = $statusService->effectiveStatus($mySubscription, $nowIst);

                $nextScheduledDelivery = $mySubscription->deliveries()
                    ->with('slot')
                    ->where('status', SubscriptionDeliveryStatus::Scheduled->value)
                    ->where('delivery_date', '>=', $todayIst)
                    ->orderBy('delivery_date')
                    ->first();

                if ($effectiveSubscriptionStatus === SubscriptionStatus::Paused) {
                    $activePause = $mySubscription->pauses
                        ->filter(fn ($p) => in_array($p->status, [SubscriptionPauseStatus::Active, SubscriptionPauseStatus::Scheduled], true)
                            && $p->from_date->toDateString() <= $todayIst
                            && $p->to_date->toDateString() >= $todayIst)
                        ->sortBy('from_date')
                        ->first();
                }

                $upcomingPauses = $mySubscription->pauses
                    ->filter(fn ($p) => in_array($p->status, [SubscriptionPauseStatus::Active, SubscriptionPauseStatus::Scheduled], true)
                        && $p->to_date->toDateString() >= $todayIst)
                    ->sortBy('from_date')
                    ->values();

                if ($mySubscription->start_date && $mySubscription->end_date) {
                    $span = (int) $mySubscription->start_date->diffInDays($mySubscription->end_date) + 1;
                    $subscriptionExtraDays = max(0, $span - (int) $mySubscription->plan_days);
                }

                $subscriptionSidebarChip = match ($effectiveSubscriptionStatus) {
                    SubscriptionStatus::Active => 'Active '.$subscriptionDeliveredCount.'/'.$mySubscription->plan_days,
                    SubscriptionStatus::Upcoming => 'Upcoming',
                    SubscriptionStatus::Paused => 'Paused',
                    SubscriptionStatus::PendingPayment => 'Pending',
                    default => null,
                };
            }
        }

        $earliestVacationDate = app(SubscriptionStartDateResolver::class)->earliestNoticeDate($nowIst)->toDateString();

        return view('storefrontend.pages.profile', [
            'deviceSessions' => $deviceSessions,
            'profileUser' => $user,
            'customerProfile' => $customerProfile,
            'hasCustomerProfile' => $hasCustomerProfile,
            'initials' => $this->initialsFor((string) ($user?->name ?? '')),
            'memberSinceLabel' => $memberSince?->format('F Y') ?? '',
            'defaultAddress' => $defaultAddress,
            'savedAddressesCount' => $savedAddressesCount,
            'activeOrdersCount' => $activeOrdersCount,
            'wishlistCount' => $wishlistCount,
            'freshDispatchesDelivered' => $summaryStats['fresh_dispatches_delivered'],
            'localFarmSpentFormatted' => $this->formatPaiseRupees($summaryStats['local_farm_spent_paise']),
            'nativeProduceLabel' => '—',
            'mySubscription' => $mySubscription,
            'subscriptionDeliveredCount' => $subscriptionDeliveredCount,
            'effectiveSubscriptionStatus' => $effectiveSubscriptionStatus,
            'nextScheduledDelivery' => $nextScheduledDelivery,
            'activePause' => $activePause,
            'upcomingPauses' => $upcomingPauses,
            'subscriptionExtraDays' => $subscriptionExtraDays,
            'subscriptionSidebarChip' => $subscriptionSidebarChip,
            'subscriptionFromPricePaise' => SubscriptionSettings::enabled() ? SubscriptionSettings::fromPricePaise() : null,
            'subscriptionsAvailable' => SubscriptionSettings::isAvailableForCustomers(),
            'earliestVacationDate' => $earliestVacationDate,
            'noticeCutoffLabel' => Time12h::format(SubscriptionSettings::noticeCutoffTime()),
            'maxPauseDays' => SubscriptionSettings::maxPauseDays(),
            'slotOptions' => \App\Models\SubscriptionSlot::query()->where('is_active', true)->whereNotNull('order_slot')->orderBy('sort_order')->get(),
        ])->layout('storefrontend.layouts.app', [
            'title' => 'My Profile — '.brand()->name(),
            'description' => 'Manage your '.brand()->name().' profile and preferences.',
            'bodyClass' => 'page-body page-profile',
            'styles' => [
                0 => 'tokens',
                1 => 'base',
                2 => 'layout',
                3 => 'components',
                4 => 'pages',
                5 => 'account-hub',
            ],
            'pageScript' => 'profile',
            'robots' => 'noindex',
        ]);
    }

    private function initialsFor(string $name): string
    {
        $parts = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $letters = array_map(
            static fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)),
            array_slice($parts, 0, 2),
        );

        return $letters !== [] ? implode('', $letters) : '?';
    }

    private function formatPaiseRupees(int $paise): string
    {
        $decimals = $paise % 100 === 0 ? 0 : 2;

        return '₹'.number_format($paise / 100, $decimals, '.', ',');
    }

    private function hydratePersonalForm(): void
    {
        $user = Auth::user();
        $profile = $user?->customerProfile;

        $this->fullName = (string) ($user?->name ?? '');
        $this->dateOfBirth = $profile?->date_of_birth?->format('Y-m-d') ?? '';
    }

    private function currentSessionId(): string
    {
        $request = request();

        if ($request->hasSession()) {
            return (string) $request->session()->getId();
        }

        return (string) session()->getId();
    }
}
