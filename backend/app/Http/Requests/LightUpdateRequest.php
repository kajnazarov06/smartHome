<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Models\Light;
use Illuminate\Foundation\Http\FormRequest;

/** Switching needs `control`, naming needs `settings` (the route already required `view`). */
class LightUpdateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $light = $this->route('light');
        $user = $this->user();

        return $light instanceof Light && $user !== null
            && (! $this->has('on') || $user->can('control', $light))
            && (! $this->hasAny(['name', 'room']) || $user->can('settings', $light));
    }

    public function rules(): array
    {
        return [
            'on' => ['sometimes', 'boolean'],
            'name' => ['sometimes', 'required', ...DeviceSettingsRequest::NAME_RULES],
            'room' => ['sometimes', 'nullable', 'string', 'max:64'],
        ];
    }
}
