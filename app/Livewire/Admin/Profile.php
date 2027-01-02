<?php

namespace App\Livewire\Admin;

use App\Actions\Fortify\UpdateUserPassword;
use App\Actions\Fortify\UpdateUserProfileInformation;
use App\Services\AuditLogger;
use App\Support\PermissionRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithFileUploads;

class Profile extends Component
{
    use WithFileUploads;

    public $photo = null;

    public string $name = '';

    public string $email = '';

    public string $mobile_number = '';

    public string $contact_number = '';

    public string $alternate_contact_number = '';

    public string $address = '';

    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function mount(): void
    {
        $user = auth()->user()->loadMissing(['staffProfile', 'roles.permissions', 'permissions']);
        $profile = $user->staffProfile;

        $this->name = $user->name;
        $this->email = $user->email;
        $this->mobile_number = (string) ($user->mobile_number ?? '');
        $this->contact_number = (string) ($profile?->contact_number ?? '');
        $this->alternate_contact_number = (string) ($profile?->alternate_contact_number ?? '');
        $this->address = (string) ($profile?->address ?? '');
    }

    public function updatedPhoto(): void
    {
        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=100,min_height=100'],
        ], [
            'photo.image' => 'Please choose a valid JPG, PNG, or WebP image.',
            'photo.mimes' => 'Only JPG, PNG, or WebP images are allowed.',
            'photo.max' => 'Profile photo must be 2 MB or smaller.',
            'photo.dimensions' => 'Profile photo must be at least 100 × 100 pixels.',
        ]);
    }

    public function savePhoto(AuditLogger $auditLogger): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $this->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=100,min_height=100'],
        ], [
            'photo.image' => 'Please choose a valid JPG, PNG, or WebP image.',
            'photo.mimes' => 'Only JPG, PNG, or WebP images are allowed.',
            'photo.max' => 'Profile photo must be 2 MB or smaller.',
            'photo.dimensions' => 'Profile photo must be at least 100 × 100 pixels.',
        ]);

        $realPath = $this->photo->getRealPath();
        if ($realPath === false || ! is_file($realPath)) {
            throw ValidationException::withMessages(['photo' => 'Uploaded image could not be read.']);
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = (string) $finfo->file($realPath);
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];
        if (! in_array($detectedMime, $allowedMimes, true) || @getimagesize($realPath) === false) {
            throw ValidationException::withMessages(['photo' => 'Only real JPG, PNG, or WebP images are allowed.']);
        }

        $disk = Storage::disk('public');
        $oldPath = $user->profile_photo_path;
        $directory = 'profile-photos/'.$user->id;
        $newPath = $this->storeResizedPhoto($disk, $realPath, $detectedMime, $directory);

        $user->forceFill(['profile_photo_path' => $newPath])->save();
        $this->photo = null;

        if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $newPath && $disk->exists($oldPath)) {
            $disk->delete($oldPath);
        }

        $auditLogger->log(
            action: 'profile.photo_updated',
            subject: $user,
            targetLabel: "{$user->name} ({$user->email})",
            newState: ['profile_photo_path' => $newPath],
        );

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Photo Updated',
            message: 'Your profile photo has been saved.',
        );
    }

    public function removePhoto(AuditLogger $auditLogger): void
    {
        $user = auth()->user();
        abort_unless($user !== null, 403);

        $oldPath = $user->profile_photo_path;
        if (is_string($oldPath) && $oldPath !== '') {
            $disk = Storage::disk('public');
            if ($disk->exists($oldPath)) {
                $disk->delete($oldPath);
            }
        }

        $user->forceFill(['profile_photo_path' => null])->save();
        $this->photo = null;

        $auditLogger->log(
            action: 'profile.photo_removed',
            subject: $user,
            targetLabel: "{$user->name} ({$user->email})",
            previousState: ['profile_photo_path' => $oldPath],
            newState: ['profile_photo_path' => null],
        );

        $this->dispatch('naati-toast',
            type: 'info',
            title: 'Photo Removed',
            message: 'Your profile photo has been removed.',
        );
    }

    private function storeResizedPhoto($disk, string $realPath, string $mime, string $directory): string
    {
        if (extension_loaded('gd') && function_exists('imagewebp')) {
            $source = match ($mime) {
                'image/jpeg' => @imagecreatefromjpeg($realPath),
                'image/png' => @imagecreatefrompng($realPath),
                'image/webp' => @imagecreatefromwebp($realPath),
                default => false,
            };

            if ($source !== false) {
                $srcW = imagesx($source);
                $srcH = imagesy($source);
                $maxDim = 512;

                if ($srcW > $maxDim || $srcH > $maxDim) {
                    $ratio = min($maxDim / $srcW, $maxDim / $srcH);
                    $dstW = max(1, (int) round($srcW * $ratio));
                    $dstH = max(1, (int) round($srcH * $ratio));
                    $canvas = imagecreatetruecolor($dstW, $dstH);
                    imagealphablending($canvas, false);
                    imagesavealpha($canvas, true);
                    imagecopyresampled($canvas, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);
                    imagedestroy($source);
                    $source = $canvas;
                }

                ob_start();
                imagewebp($source, null, 85);
                $binary = ob_get_clean();
                imagedestroy($source);

                if (is_string($binary) && $binary !== '') {
                    $path = $directory.'/'.Str::uuid()->toString().'.webp';
                    $disk->put($path, $binary);

                    return $path;
                }
            }
        }

        $ext = match ($mime) {
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        };
        $filename = Str::uuid()->toString().'.'.$ext;

        return (string) $this->photo->storeAs($directory, $filename, 'public');
    }

    public function updateProfile(UpdateUserProfileInformation $updater, AuditLogger $auditLogger): void
    {
        $user = auth()->user();

        try {
            $updater->update($user, [
                'name' => $this->name,
                'email' => $this->email,
                'mobile_number' => $this->mobile_number,
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        $this->validate([
            'contact_number' => ['nullable', 'string', 'max:20'],
            'alternate_contact_number' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:1000'],
        ]);

        if ($user->staffProfile) {
            $user->staffProfile->update([
                'contact_number' => $this->contact_number ?: null,
                'alternate_contact_number' => $this->alternate_contact_number ?: null,
                'address' => $this->address ?: null,
            ]);
        }

        $auditLogger->log(
            action: 'profile.updated',
            subject: $user,
            targetLabel: "{$user->name} ({$user->email})",
        );

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Profile Updated',
            message: 'Your personal information has been saved.',
        );
    }

    public function updatePassword(UpdateUserPassword $updater, AuditLogger $auditLogger): void
    {
        $user = auth()->user();

        try {
            $updater->update($user, [
                'current_password' => $this->current_password,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
            ]);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages($exception->errors());
        }

        $this->reset(['current_password', 'password', 'password_confirmation']);

        $auditLogger->log(
            action: 'profile.password_changed',
            subject: $user,
            targetLabel: "{$user->name} ({$user->email})",
        );

        $this->dispatch('naati-toast',
            type: 'success',
            title: 'Password Updated',
            message: 'Your password has been changed securely.',
        );
    }

    public function render(): View
    {
        $user = auth()->user()->loadMissing(['staffProfile', 'roles.permissions', 'permissions']);

        $effectivePermissions = $user->isSuperAdmin()
            ? PermissionRegistry::allNames()
            : $user->getAllPermissions()->pluck('name')->all();

        return view('livewire.admin.profile', [
            'user' => $user,
            'profile' => $user->staffProfile,
            'roleName' => $user->primaryRoleLabel(),
            'status' => $user->resolvedStatus(),
            'effectivePermissions' => $effectivePermissions,
        ])->layout('layouts.admin', [
            'title' => 'My Profile',
            'breadcrumbs' => [
                ['label' => 'Administration'],
                ['label' => 'My Profile'],
            ],
        ]);
    }
}
