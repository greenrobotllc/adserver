<?php

namespace App\Http\Controllers\Ads;

use App\Enums\ProviderType;
use Illuminate\Database\Eloquent\Model;

class LsmAdController extends ProviderAdController
{
    protected function type(): ProviderType
    {
        return ProviderType::Lsm;
    }

    protected function rules(?Model $ad): array
    {
        return [
            'adhead' => ['required', 'string', 'max:65535'],
            'adcode' => ['required', 'string', 'min:10', 'max:65535'],
        ];
    }
}
