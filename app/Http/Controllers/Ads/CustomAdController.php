<?php

namespace App\Http\Controllers\Ads;

use App\Enums\ProviderType;
use Illuminate\Database\Eloquent\Model;

class CustomAdController extends ProviderAdController
{
    protected function type(): ProviderType
    {
        return ProviderType::Custom;
    }

    protected function rules(?Model $ad): array
    {
        return [
            // Raw ad code is intentionally stored and served as-is (admin only).
            'adcode' => ['required', 'string', 'min:5', 'max:65535'],
            'rpm' => ['required', 'numeric', 'min:0', 'max:99.999'],
        ];
    }
}
