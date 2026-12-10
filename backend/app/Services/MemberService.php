<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DevicePermission;
use App\Events\DevicePermissionsChanged;
use App\Models\Device;
use App\Models\DeviceGrant;
use App\Models\User;
use App\Support\SafeBroadcast;
use Illuminate\Support\Facades\DB;

/** The owner's management of members: per-device permissions and removal. */
class MemberService
{
    /**
     * Replaces the member's permissions on `$device` (`view` is added to any non-empty set;
     * an empty set revokes access) and tells the member's browser.
     *
     * @param  iterable<DevicePermission>  $permissions
     * @return list<DevicePermission> what the member now holds
     */
    public function setPermissions(User $member, Device $device, iterable $permissions): array
    {
        $permissions = DevicePermission::normalize($permissions);

        DB::transaction(function () use ($member, $device, $permissions) {
            DeviceGrant::query()->where('user_id', $member->id)->where('device_id', $device->id)->delete();

            foreach ($permissions as $permission) {
                DeviceGrant::query()->create(['user_id' => $member->id, 'device_id' => $device->id, 'permission' => $permission]);
            }
        });

        SafeBroadcast::dispatch(new DevicePermissionsChanged($member->id, $device->id, DevicePermission::values($permissions)));

        return $permissions;
    }

    /** Deletes the member (grants cascade) and ends their sessions and API tokens. */
    public function remove(User $member): void
    {
        DB::transaction(function () use ($member) {
            $member->tokens()->delete();
            if (config('session.driver') === 'database') {
                DB::table((string) config('session.table', 'sessions'))->where('user_id', $member->id)->delete();
            }
            $member->delete();
        });
    }
}
