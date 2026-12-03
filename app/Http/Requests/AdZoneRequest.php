<?php

namespace App\Http\Requests;

use App\Enums\Platform;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AdZoneRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:3', 'max:50'],
            'platform' => ['required', Rule::enum(Platform::class)],
            'width' => ['required', 'integer', 'min:1', 'max:4000'],
            'height' => ['required', 'integer', 'min:1', 'max:4000'],
        ];
    }
}
