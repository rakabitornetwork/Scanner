<?php

namespace App\Services\Scanner;

use App\Models\Setting;

/**
 * Global switch that lets lab targets use loopback and private addresses. Read from the database
 * every time, so a change also reaches workers that are already running.
 */
class LabMode
{
    private const string KEY = 'lab_mode';

    /**
     * LAB_MODE from the environment only applies until an operator uses the switch.
     */
    public function isEnabled(): bool
    {
        $value = Setting::query()->whereKey(self::KEY)->value('value');

        return $value === null ? (bool) config('scanner.lab_mode') : $value === '1';
    }

    public function set(bool $enabled): void
    {
        Setting::query()->updateOrCreate(['key' => self::KEY], ['value' => $enabled ? '1' : '0']);
    }
}
