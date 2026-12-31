<?php

namespace App\Livewire\Admin\Settings;

use App\Services\Auth\OtpSettings;
use App\Services\BrandSettings;
use App\Services\SystemSettingService;
use Carbon\Carbon;
use Illuminate\Contracts\View\View;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

class Index extends Component
{
    use WithFileUploads;

    public string $brandName = BrandSettings::DEFAULT_NAME;

    public ?TemporaryUploadedFile $brandLogoUpload = null;

    public ?string $existingBrandLogoUrl = null;

    public bool $removeBrandLogo = false;

    public bool $brandIntroEnabled = true;

    public string $minimumOrderValueRupees = '300.00';

    public bool $maintenanceEnabled = false;

    public bool $maintenanceScopeAdminDashboard = true;

    public bool $maintenanceScopeStorefront = false;

    public string $maintenanceEndTime = '';

    public string $maintenanceMessage = '';

    public ?string $maintenanceUpdatedBy = null;

    public ?string $maintenanceUpdatedAt = null;

    public string $otpChannel = OtpSettings::CHANNEL_EMAIL;

    public string $whatsappTemplateName = '';

    public string $whatsappTemplateLanguage = 'en';

    public function mount(SystemSettingService $settings, BrandSettings $brandSettings): void
    {
        abort_unless(auth()->user()?->can('settings.view'), 403);

        $this->brandName = $brandSettings->name();
        $this->existingBrandLogoUrl = $brandSettings->logoUrl();
        $this->brandIntroEnabled = $brandSettings->introEnabled();

        $this->minimumOrderValueRupees = number_format($settings->minimumOrderValuePaise() / 100, 2, '.', '');
        $state = $settings->maintenanceState();
        $this->maintenanceEnabled = $state['enabled'];
        $this->maintenanceScopeAdminDashboard = $state['scope_admin_dashboard'];
        $this->maintenanceScopeStorefront = $state['scope_storefront'];
        $this->maintenanceEndTime = $state['end_time'] ?? '';
        $this->maintenanceMessage = $state['message'];
        $this->maintenanceUpdatedBy = $state['updated_by_name'];
        $this->maintenanceUpdatedAt = $state['updated_at'];

        $this->otpChannel = OtpSettings::channel();
        $this->whatsappTemplateName = OtpSettings::whatsappTemplateName();
        $this->whatsappTemplateLanguage = OtpSettings::whatsappTemplateLanguage();
    }

    public function updatedBrandLogoUpload(): void
    {
        $this->resetErrorBag('brandLogoUpload');

        if (! $this->brandLogoUpload instanceof UploadedFile) {
            return;
        }

        try {
            $this->validateOnly(
                'brandLogoUpload',
                [
                    'brandLogoUpload' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=600'],
                ],
                [
                    'brandLogoUpload.mimes' => 'Logo must be a PNG, WebP, or JPG image. SVG files are not allowed.',
                    'brandLogoUpload.dimensions' => 'Logo image must be at least 600px wide.',
                ]
            );
            $this->removeBrandLogo = false;
        } catch (ValidationException $e) {
            $this->brandLogoUpload = null;
            $this->dispatch(
                'naati-toast',
                type: 'error',
                title: 'Invalid Brand Logo',
                message: collect($e->errors())->flatten()->first() ?? 'Logo must be PNG, WebP, or JPG (max 2 MB, min 600px wide).',
            );

            throw $e;
        }
    }

    public function removeBrandLogoAction(): void
    {
        $this->resetErrorBag('brandLogoUpload');

        if ($this->brandLogoUpload !== null) {
            $this->brandLogoUpload = null;
            $this->dispatch('naati-toast', type: 'info', title: 'Selection Cleared', message: 'Selected brand logo preview cleared.');

            return;
        }

        if ($this->existingBrandLogoUrl !== null && ! $this->removeBrandLogo) {
            $this->removeBrandLogo = true;
            $this->dispatch('naati-toast', type: 'info', title: 'Logo Marked for Removal', message: 'Existing brand logo will be removed when you save.');
        }
    }

    public function restoreBrandLogo(): void
    {
        $this->removeBrandLogo = false;
    }

    public function toggleBrandIntro(): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);
        $this->brandIntroEnabled = ! $this->brandIntroEnabled;
    }

    public function saveBrandSettings(BrandSettings $brandSettings): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);

        $this->validate([
            'brandName' => ['required', 'string', 'max:60'],
            'brandLogoUpload' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=600'],
            'brandIntroEnabled' => ['boolean'],
        ], [
            'brandLogoUpload.mimes' => 'Logo must be a PNG, WebP, or JPG image. SVG files are not allowed.',
            'brandLogoUpload.dimensions' => 'Logo image must be at least 600px wide.',
        ]);

        $brandSettings->update(
            actor: auth()->user(),
            name: $this->brandName,
            logoUpload: $this->brandLogoUpload instanceof UploadedFile ? $this->brandLogoUpload : null,
            removeLogo: $this->removeBrandLogo,
            introEnabled: $this->brandIntroEnabled,
        );

        $this->brandName = $brandSettings->name();
        $this->existingBrandLogoUrl = $brandSettings->logoUrl();
        $this->brandIntroEnabled = $brandSettings->introEnabled();
        $this->brandLogoUpload = null;
        $this->removeBrandLogo = false;

        $this->dispatch('naati-toast', type: 'success', title: 'Brand Settings Saved', message: 'Brand name, logo, and intro preferences updated.');
    }

    public function saveMinimumOrderValue(SystemSettingService $settings): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);

        $this->validate([
            'minimumOrderValueRupees' => ['required', 'numeric', 'min:0'],
        ]);

        $paise = (int) round(((float) $this->minimumOrderValueRupees) * 100);
        $settings->updateMinimumOrderValuePaise(auth()->user(), $paise);
        $this->minimumOrderValueRupees = number_format($paise / 100, 2, '.', '');
        $this->dispatch('naati-toast', type: 'success', title: 'Settings Updated', message: 'Minimum Order Value updated.');
    }

    public function saveMaintenanceMode(SystemSettingService $settings): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);

        $this->validate([
            'maintenanceEnabled' => ['boolean'],
            'maintenanceScopeAdminDashboard' => ['boolean'],
            'maintenanceScopeStorefront' => ['boolean'],
            'maintenanceEndTime' => ['nullable', 'string', 'max:64'],
            'maintenanceMessage' => ['required', 'string', 'max:500'],
        ]);

        if ($this->maintenanceEnabled && ! $this->maintenanceScopeAdminDashboard && ! $this->maintenanceScopeStorefront) {
            throw ValidationException::withMessages([
                'maintenanceScopeAdminDashboard' => 'Select at least one target (Admin Dashboard or Frontend Store) when enabling maintenance mode.',
            ]);
        }

        if ($this->maintenanceEnabled && trim($this->maintenanceEndTime) !== '') {
            try {
                $parsedEnd = Carbon::parse($this->maintenanceEndTime, 'Asia/Kolkata');
                if ($parsedEnd->lessThanOrEqualTo(Carbon::now('Asia/Kolkata'))) {
                    throw ValidationException::withMessages([
                        'maintenanceEndTime' => 'Maintenance end time must be in the future, or leave it blank to end maintenance manually.',
                    ]);
                }
            } catch (ValidationException $e) {
                throw $e;
            } catch (\Throwable) {
                throw ValidationException::withMessages([
                    'maintenanceEndTime' => 'Please enter a valid maintenance end time.',
                ]);
            }
        }

        $settings->updateMaintenanceMode(
            actor: auth()->user(),
            enabled: $this->maintenanceEnabled,
            message: $this->maintenanceMessage,
            scopeAdminDashboard: $this->maintenanceScopeAdminDashboard,
            scopeStorefront: $this->maintenanceScopeStorefront,
            endTime: $this->maintenanceEndTime !== '' ? $this->maintenanceEndTime : null,
        );
        $state = $settings->maintenanceState();
        $this->maintenanceUpdatedBy = $state['updated_by_name'];
        $this->maintenanceUpdatedAt = $state['updated_at'];
        $this->dispatch(
            'naati-toast',
            type: $this->maintenanceEnabled ? 'warning' : 'success',
            title: 'Maintenance Mode Updated',
            message: $this->maintenanceEnabled ? 'Maintenance mode enabled.' : 'Maintenance mode disabled.',
        );
    }

    public function saveOtpSettings(OtpSettings $otpSettings): void
    {
        abort_unless(auth()->user()?->can('settings.update'), 403);

        $this->validate([
            'otpChannel' => ['required', 'in:email,whatsapp,both'],
            'whatsappTemplateName' => ['nullable', 'string', 'max:120'],
            'whatsappTemplateLanguage' => ['nullable', 'string', 'max:16'],
        ]);

        $otpSettings->update(auth()->user(), [
            'otp_channel' => $this->otpChannel,
            'whatsapp_template_name' => $this->whatsappTemplateName,
            'whatsapp_template_language' => $this->whatsappTemplateLanguage,
        ]);

        $this->dispatch(
            'naati-toast',
            type: 'success',
            title: 'OTP Settings Updated',
            message: 'Sign-in and recovery channel settings saved.',
        );
    }

    public function render(): View
    {
        return view('livewire.admin.settings.index', [
            'otpEmailConfigured' => OtpSettings::isEmailConfigured(),
            'otpWhatsappTemplateSet' => OtpSettings::isWhatsappTemplateSet(),
        ])->layout('layouts.admin', [
            'title' => 'System Settings',
            'breadcrumbs' => [
                ['label' => 'System Settings'],
            ],
        ]);
    }
}
