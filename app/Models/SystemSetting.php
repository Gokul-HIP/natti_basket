<?php

namespace App\Models;

use App\Services\SettingValueStore;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SystemSetting extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'key',
        'value',
        'updated_by',
    ];

    protected static function booted(): void
    {
        $forget = static function (SystemSetting $setting): void {
            app(SettingValueStore::class)->forget((string) $setting->getOriginal('key', $setting->key));
            app(SettingValueStore::class)->forget((string) $setting->key);
        };

        static::saved($forget);
        static::deleted($forget);
    }

    public function updatedByUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }
}
