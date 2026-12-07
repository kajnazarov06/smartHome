<?php

declare(strict_types=1);

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class LightUpdateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'on' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'required', ...DeviceSettingsRequest::NAME_RULES],
            'room' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
