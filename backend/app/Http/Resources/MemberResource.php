<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Enums\DevicePermission;
use App\Models\DeviceGrant;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * A member with their per-device permissions (load `grants` first).
 *
 * @mixin User
 */
class MemberResource extends UserResource
{
    public function toArray(Request $request): array
    {
        return [
            ...parent::toArray($request),
            'devices' => $this->grants
                ->groupBy('device_id')
                ->map(fn ($grants) => [
                    'device_id' => $grants->first()->device_id,
                    'permissions' => DevicePermission::values(DevicePermission::normalize(
                        $grants->map(fn (DeviceGrant $grant) => $grant->permission),
                    )),
                ])
                ->values()
                ->all(),
        ];
    }
}
