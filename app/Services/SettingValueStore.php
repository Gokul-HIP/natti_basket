<?php

namespace App\Services;

use App\Models\SystemSetting;

/**
 * Reads single system_settings values once per request (or per queue job). The store is bound as a scoped
 * singleton, so a long-running worker or Octane never serves a value from an earlier request, and the
 * SystemSetting model forgets a key the moment it is saved or deleted.
 */
class SettingValueStore
{
    /**
     * @var array<string, string|null>
     */
    private array $values = [];

    public function get(string $key): ?string
    {
        if (! array_key_exists($key, $this->values)) {
            $value = SystemSetting::query()->where('key', $key)->value('value');
            $this->values[$key] = $value === null ? null : (string) $value;
        }

        return $this->values[$key];
    }

    public function forget(?string $key = null): void
    {
        if ($key === null) {
            $this->values = [];

            return;
        }

        unset($this->values[$key]);
    }
}
