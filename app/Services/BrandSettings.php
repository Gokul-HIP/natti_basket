<?php

namespace App\Services;

use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class BrandSettings
{
    public const KEY_NAME = 'brand.name';

    public const KEY_LOGO_PATH = 'brand.logo_path';

    public const KEY_INTRO_ENABLED = 'brand.intro_enabled';

    public const DEFAULT_NAME = 'Naati Fresh';

    public const CACHE_KEY = 'brand.settings.v1';

    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @return array{name: string, logo_path: ?string, intro_enabled: bool, version: string}
     */
    public function all(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            try {
                $rows = SystemSetting::query()
                    ->whereIn('key', [self::KEY_NAME, self::KEY_LOGO_PATH, self::KEY_INTRO_ENABLED])
                    ->get(['key', 'value', 'updated_at'])
                    ->keyBy('key');

                $name = trim((string) ($rows->get(self::KEY_NAME)?->value ?? ''));
                $logoPath = trim((string) ($rows->get(self::KEY_LOGO_PATH)?->value ?? ''));
                $introRaw = $rows->get(self::KEY_INTRO_ENABLED)?->value;
                $updatedAt = $rows->get(self::KEY_LOGO_PATH)?->updated_at?->timestamp;

                return [
                    'name' => $name !== '' ? $name : self::DEFAULT_NAME,
                    'logo_path' => $logoPath !== '' ? $logoPath : null,
                    'intro_enabled' => $introRaw === null ? true : filter_var($introRaw, FILTER_VALIDATE_BOOLEAN),
                    'version' => (string) ($updatedAt ?? '1'),
                ];
            } catch (\Throwable) {
                return [
                    'name' => self::DEFAULT_NAME,
                    'logo_path' => null,
                    'intro_enabled' => true,
                    'version' => '1',
                ];
            }
        });
    }

    public function name(): string
    {
        return $this->all()['name'];
    }

    public function logoPath(): ?string
    {
        return $this->all()['logo_path'];
    }

    public function hasLogo(): bool
    {
        $path = $this->logoPath();

        return $path !== null && Storage::disk('public')->exists($path);
    }

    public function logoUrl(): ?string
    {
        if (! $this->hasLogo()) {
            return null;
        }

        $path = (string) $this->logoPath();
        $trimmed = $this->ensureTrimmedLogo($path);
        $servePath = ($trimmed !== null && Storage::disk('public')->exists($trimmed)) ? $trimmed : $path;
        $version = $this->all()['version'];

        return '/storage/'.ltrim($servePath, '/').'?v='.$version;
    }

    public function introEnabled(): bool
    {
        return $this->all()['intro_enabled'];
    }

    public function clearCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Persist brand settings via existing system_settings key-value store.
     *
     * @throws ValidationException
     */
    public function update(
        User $actor,
        string $name,
        ?UploadedFile $logoUpload = null,
        bool $removeLogo = false,
        bool $introEnabled = true,
    ): void {
        if (! $actor->can('settings.update')) {
            abort(403);
        }

        Validator::make(
            [
                'brand_name' => $name,
                'brand_logo' => $logoUpload,
                'intro_enabled' => $introEnabled,
            ],
            [
                'brand_name' => ['required', 'string', 'max:60'],
                'brand_logo' => ['nullable', 'file', 'mimes:png,jpg,jpeg,webp', 'max:2048', 'dimensions:min_width=600'],
                'intro_enabled' => ['boolean'],
            ],
            [
                'brand_logo.mimes' => 'Logo must be a PNG, WebP, or JPG image. SVG files are not allowed.',
                'brand_logo.dimensions' => 'Logo image must be at least 600px wide.',
            ]
        )->validate();

        $cleanName = trim($name);
        $previous = $this->all();
        $oldLogoPath = $previous['logo_path'];
        $newLogoPath = null;

        if ($logoUpload instanceof UploadedFile) {
            $newLogoPath = Storage::disk('public')->putFile('branding', $logoUpload);
            $this->ensureTrimmedLogo($newLogoPath);
        }

        try {
            DB::transaction(function () use ($actor, $cleanName, $newLogoPath, $removeLogo, $introEnabled): void {
                $this->saveSetting(self::KEY_NAME, $cleanName, $actor->id);
                $this->saveSetting(self::KEY_INTRO_ENABLED, $introEnabled ? '1' : '0', $actor->id);

                if ($newLogoPath !== null) {
                    $this->saveSetting(self::KEY_LOGO_PATH, $newLogoPath, $actor->id);
                } elseif ($removeLogo) {
                    $this->saveSetting(self::KEY_LOGO_PATH, '', $actor->id);
                }
            }, 5);
        } catch (\Throwable $e) {
            if ($newLogoPath !== null) {
                $this->deleteLogoFiles($newLogoPath);
            }

            throw $e;
        }

        if ($oldLogoPath !== null && ($newLogoPath !== null || $removeLogo) && $oldLogoPath !== $newLogoPath) {
            $this->deleteLogoFiles($oldLogoPath);
        }

        $this->clearCache();
        config(['app.name' => $cleanName, 'mail.from.name' => $cleanName]);

        $this->auditLogger->log(
            action: 'brand.updated',
            subject: SystemSetting::query()->where('key', self::KEY_NAME)->first(),
            targetLabel: 'Brand Settings',
            previousState: [
                'name' => $previous['name'],
                'intro_enabled' => $previous['intro_enabled'],
            ],
            newState: [
                'name' => $cleanName,
                'intro_enabled' => $introEnabled,
            ],
        );

        if ($newLogoPath !== null) {
            $this->auditLogger->log(
                action: 'brand.logo_uploaded',
                subject: SystemSetting::query()->where('key', self::KEY_LOGO_PATH)->first(),
                targetLabel: 'Brand Logo',
                previousState: ['logo_path' => $oldLogoPath],
                newState: ['logo_path' => $newLogoPath],
            );
        } elseif ($removeLogo && $oldLogoPath !== null) {
            $this->auditLogger->log(
                action: 'brand.logo_removed',
                subject: SystemSetting::query()->where('key', self::KEY_LOGO_PATH)->first(),
                targetLabel: 'Brand Logo',
                previousState: ['logo_path' => $oldLogoPath],
                newState: ['logo_path' => null],
            );
        }
    }

    public function trimmedPath(string $logoPath): string
    {
        $dir = pathinfo($logoPath, PATHINFO_DIRNAME);
        $name = pathinfo($logoPath, PATHINFO_FILENAME);
        $prefix = ($dir === '' || $dir === '.') ? '' : $dir.'/';

        return $prefix.$name.'-trim.png';
    }

    public function ensureTrimmedLogo(string $logoPath): ?string
    {
        $trimmed = $this->trimmedPath($logoPath);
        $disk = Storage::disk('public');

        if ($disk->exists($trimmed)) {
            return $trimmed;
        }

        if (! $disk->exists($logoPath) || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        try {
            $raw = $disk->get($logoPath);
            if ($raw === null || $raw === '') {
                return null;
            }

            $src = @imagecreatefromstring($raw);
            if (! $src) {
                return null;
            }

            $w = imagesx($src);
            $h = imagesy($src);
            if ($w < 1 || $h < 1) {
                imagedestroy($src);

                return null;
            }

            $step = ($w > 2500 || $h > 2500) ? 2 : 1;
            $minX = $w;
            $minY = $h;
            $maxX = -1;
            $maxY = -1;

            $isForeground = static function (int $rgba): bool {
                $gdAlpha = ($rgba >> 24) & 0x7F;
                $opacity = 127 - $gdAlpha; // 0 = transparent, 127 = opaque
                // alpha > 10 in 0..255 scale => opacity > 5 in 0..127 scale
                if ($opacity <= 5) {
                    return false;
                }
                $r = ($rgba >> 16) & 0xFF;
                $g = ($rgba >> 8) & 0xFF;
                $b = $rgba & 0xFF;

                return ! ($r > 245 && $g > 245 && $b > 245);
            };

            for ($y = 0; $y < $h; $y += $step) {
                for ($x = 0; $x < $w; $x += $step) {
                    if ($isForeground(imagecolorat($src, $x, $y))) {
                        if ($x < $minX) {
                            $minX = $x;
                        }
                        if ($x > $maxX) {
                            $maxX = $x;
                        }
                        if ($y < $minY) {
                            $minY = $y;
                        }
                        if ($y > $maxY) {
                            $maxY = $y;
                        }
                    }
                }
            }

            if ($maxX < $minX || $maxY < $minY) {
                imagedestroy($src);

                return null;
            }

            // Refine +/-1px when stepped
            if ($step > 1) {
                $minX = max(0, $minX - 1);
                $minY = max(0, $minY - 1);
                $maxX = min($w - 1, $maxX + 1);
                $maxY = min($h - 1, $maxY + 1);
            }

            $boxW = $maxX - $minX + 1;
            $boxH = $maxY - $minY + 1;
            $padX = (int) ceil($boxW * 0.02);
            $padY = (int) ceil($boxH * 0.02);

            $cropX = max(0, $minX - $padX);
            $cropY = max(0, $minY - $padY);
            $cropMaxX = min($w - 1, $maxX + $padX);
            $cropMaxY = min($h - 1, $maxY + $padY);
            $cropW = max(1, $cropMaxX - $cropX + 1);
            $cropH = max(1, $cropMaxY - $cropY + 1);

            $dst = imagecreatetruecolor($cropW, $cropH);
            if (! $dst) {
                imagedestroy($src);

                return null;
            }

            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            $transparent = imagecolorallocatealpha($dst, 0, 0, 0, 127);
            imagefilledrectangle($dst, 0, 0, $cropW, $cropH, $transparent);
            imagecopy($dst, $src, 0, 0, $cropX, $cropY, $cropW, $cropH);

            ob_start();
            imagepng($dst);
            $pngBytes = ob_get_clean();

            imagedestroy($dst);
            imagedestroy($src);

            if (! is_string($pngBytes) || $pngBytes === '') {
                return null;
            }

            $disk->put($trimmed, $pngBytes);

            return $trimmed;
        } catch (\Throwable) {
            return null;
        }
    }

    private function deleteLogoFiles(string $logoPath): void
    {
        $disk = Storage::disk('public');
        $disk->delete($logoPath);

        $trimmed = $this->trimmedPath($logoPath);
        if ($disk->exists($trimmed)) {
            $disk->delete($trimmed);
        }
    }

    private function saveSetting(string $key, string $value, int $actorId): void
    {
        $row = SystemSetting::query()->firstOrNew(['key' => $key]);
        $row->value = $value;
        $row->updated_by = $actorId;
        $row->save();
    }
}
