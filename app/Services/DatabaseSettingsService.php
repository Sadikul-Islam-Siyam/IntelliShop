<?php

namespace App\Services;

use App\Contracts\SettingsService;
use App\Models\SystemSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DatabaseSettingsService implements SettingsService
{
    public function get(string $key, mixed $default = null): mixed
    {
        return Cache::rememberForever($this->cacheKey($key), function () use ($key, $default): mixed {
            $setting = SystemSetting::query()->where('setting_key', $key)->first();

            return $setting ? $this->decode($setting) : $default;
        });
    }

    public function set(string $key, mixed $value): void
    {
        DB::transaction(function () use ($key, $value): void {
            $setting = SystemSetting::query()->where('setting_key', $key)->lockForUpdate()->first();
            if (!$setting) {
                $type = is_int($value) ? 'int' : (is_float($value) ? 'decimal' : (is_array($value) ? 'json' : 'string'));
                $encoded = $this->encode($type, $value);
                $setting = SystemSetting::create([
                    'setting_group' => 'general',
                    'setting_key' => $key,
                    'setting_value' => $encoded,
                    'value_type' => $type,
                    'description' => $key,
                    'updated_by' => auth()->id(),
                    'updated_at' => now(),
                ]);
                return;
            }

            $encoded = $this->encode($setting->value_type, $value);
            $previous = $this->decode($setting);

            if ((string) $setting->setting_value === $encoded) {
                return;
            }

            $setting->update([
                'setting_value' => $encoded,
                'updated_by' => auth()->id(),
                'updated_at' => now(),
            ]);

            AuditLogger::log(
                auth()->id(),
                'settings.update',
                'system_settings',
                $setting->id,
                ['key' => $key, 'old_value' => $previous, 'new_value' => $this->decode($setting->fresh())]
            );
        });

        Cache::forget($this->cacheKey($key));
    }

    private function decode(SystemSetting $setting): mixed
    {
        return match ($setting->value_type) {
            'int' => (int) $setting->setting_value,
            'decimal' => (float) $setting->setting_value,
            'json' => json_decode((string) $setting->setting_value, true, 512, JSON_THROW_ON_ERROR),
            default => $setting->setting_value,
        };
    }

    private function encode(string $type, mixed $value): string
    {
        return match ($type) {
            'int' => $this->encodeInteger($value),
            'decimal' => $this->encodeDecimal($value),
            'json' => $this->encodeJson($value),
            default => $this->encodeString($value),
        };
    }

    private function encodeInteger(mixed $value): string
    {
        if (!is_int($value) && !(is_string($value) && preg_match('/^-?\d+$/', $value))) {
            throw ValidationException::withMessages(['value' => 'This setting must be an integer.']);
        }

        return (string) $value;
    }

    private function encodeDecimal(mixed $value): string
    {
        if (!is_numeric($value)) {
            throw ValidationException::withMessages(['value' => 'This setting must be numeric.']);
        }

        return (string) (float) $value;
    }

    private function encodeJson(mixed $value): string
    {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw ValidationException::withMessages(['value' => 'This setting must contain valid JSON.']);
            }
            $value = $decoded;
        }

        return json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function encodeString(mixed $value): string
    {
        if (!is_scalar($value) && $value !== null) {
            throw ValidationException::withMessages(['value' => 'This setting must be a scalar value.']);
        }

        return (string) $value;
    }

    /**
     * Return all settings hydrated with typed values and short display keys.
     *
     * @return Collection<int, SystemSetting>
     */
    public function allWithValues(): Collection
    {
        $settings = SystemSetting::query()
            ->orderBy('setting_group')
            ->orderBy('setting_key')
            ->get();

        foreach ($settings as $setting) {
            $setting->typed_value = $this->get($setting->setting_key);
            $setting->short_key = Str::after(
                $setting->setting_key,
                $setting->setting_group . '_'
            );
        }

        return $settings;
    }

    /**
     * Present settings in the standard REST API array format.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function presentAll(): Collection
    {
        return $this->allWithValues()->map(fn (SystemSetting $setting) => [
            'group' => $setting->setting_group,
            'key' => $setting->setting_key,
            'value' => $setting->typed_value,
            'value_type' => $setting->value_type,
            'description' => $setting->description,
            'updated_at' => $setting->updated_at,
        ]);
    }

    /**
     * Validate & apply a batch of setting key => value updates.
     *
     * @param  array<string, mixed>  $settingsMap
     * @return Collection<int, array<string, mixed>>
     */
    public function updateBatch(array $settingsMap): Collection
    {
        foreach ($settingsMap as $key => $value) {
            $setting = SystemSetting::query()->where('setting_key', $key)->firstOrFail();
            if ($setting->value_type === 'json' && is_string($value)) {
                $value = json_decode($value, true, 512, JSON_THROW_ON_ERROR);
            }
            $this->set($key, $value);
        }

        return $this->presentAll();
    }

    private function cacheKey(string $key): string
    {
        return 'settings.value.' . $key;
    }
}
