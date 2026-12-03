<?php

namespace App\Http\Controllers\Ads;

use App\Enums\ProviderType;
use App\Models\AdsenseZone;
use Illuminate\Database\Eloquent\Model;

class AdsenseAdController extends ProviderAdController
{
    protected function type(): ProviderType
    {
        return ProviderType::Adsense;
    }

    protected function rules(?Model $ad): array
    {
        return [
            // Raw ad code is intentionally stored and served as-is (admin only).
            // Leave empty for AdMob units used by the native SDKs.
            'adcode' => ['nullable', 'string', 'max:65535'],
            'adsense_zone' => ['nullable', 'integer', 'exists:adsense_zones,id'],
        ];
    }

    protected function attributes(array $validated): array
    {
        return [
            'name' => $validated['name'],
            'adcode' => (string) ($validated['adcode'] ?? ''),
            'adsense_zone' => (int) ($validated['adsense_zone'] ?? 0),
        ];
    }

    protected function formData(): array
    {
        return ['adsenseUnits' => AdsenseZone::query()->orderBy('name')->get()];
    }
}
