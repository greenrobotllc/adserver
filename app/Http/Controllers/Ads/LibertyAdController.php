<?php

namespace App\Http\Controllers\Ads;

use App\Enums\ProviderType;
use App\Models\LibertyZone;
use App\Services\Rewarded\AdnetworkClient;
use Illuminate\Database\Eloquent\Model;

class LibertyAdController extends ProviderAdController
{
    protected function type(): ProviderType
    {
        return ProviderType::Liberty;
    }

    protected function rules(?Model $ad): array
    {
        return [
            'ad_unit_id' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9_-]+$/'],
            'liberty_zone' => ['nullable', 'integer', 'exists:liberty_zones,id'],
        ];
    }

    protected function attributes(array $validated): array
    {
        return [
            'name' => $validated['name'],
            'ad_unit_id' => $validated['ad_unit_id'],
            // Default the reporting unit to the one imported for this widget.
            'liberty_zone' => (string) ($validated['liberty_zone']
                ?? LibertyZone::query()->where('unit_id', $validated['ad_unit_id'])->value('id') ?? ''),
        ];
    }

    protected function formData(): array
    {
        $status = app(AdnetworkClient::class)->status();

        return [
            'libertyUnits' => LibertyZone::query()->orderBy('name')->get(),
            'networkBannerUnits' => collect($status['units'])->where('format', 'banner')->values()->all(),
        ];
    }
}
