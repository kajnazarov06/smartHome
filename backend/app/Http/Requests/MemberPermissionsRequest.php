<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\DevicePermission;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MemberPermissionsRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // The full set (replaces the current one); [] revokes access. `view` is implied by the others.
            'permissions' => ['present', 'array'],
            'permissions.*' => ['string', 'distinct', Rule::enum(DevicePermission::class)],
        ];
    }

    /** @return list<DevicePermission> */
    public function permissions(): array
    {
        return array_map(
            fn (mixed $value) => DevicePermission::from((string) $value),
            array_values((array) $this->validated('permissions')),
        );
    }
}
