<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = [
        'key',
        'value',
    ];

    /**
     * @return array<string, mixed>
     */
    public static function defaults(): array
    {
        return [
            'financial_year' => (int) now()->year,
            'default_annual_budget_cents' => 10_000_000,
            'max_claim_cents' => 15_000_000,
            'submission_window_days' => 45,
            'low_budget_warning_percentage' => 80,
            'organisation_name' => 'Volkswagen South Africa',
            'programme_name' => 'Dealership Marketing Fund',
        ];
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $default ??= self::defaults()[$key] ?? null;

        $value = Cache::rememberForever('setting.'.$key, function () use ($key) {
            return self::query()->where('key', $key)->value('value');
        });

        return $value ?? $default;
    }

    public static function int(string $key, int $default = 0): int
    {
        return (int) self::get($key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        self::query()->updateOrCreate(['key' => $key], ['value' => is_bool($value) ? (int) $value : (string) $value]);

        Cache::forget('setting.'.$key);
    }

    public static function financialYear(): int
    {
        return self::int('financial_year', (int) now()->year);
    }
}
