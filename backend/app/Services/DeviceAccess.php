<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\DevicePermission;
use App\Models\Device;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;

/**
 * The one place that knows who may do what with a device: the owner holds every permission on every
 * device; a member holds what `device_grants` gives them (`view` implied by the rest). Policies, lists,
 * light queries and broadcast recipients all ask this class.
 */
final readonly class DeviceAccess
{
    /**
     * Devices the user holds `$permission` on.
     *
     * @return Builder<Device>
     */
    public function devicesWith(User $user, DevicePermission $permission = DevicePermission::View): Builder
    {
        return Device::query()->when(! $user->isOwner(), fn (Builder $query) => $query->whereHas(
            'grants',
            fn (Builder $grants) => $grants->where('user_id', $user->id)->where('permission', $permission->value),
        ));
    }

    /**
     * The user's permissions on `$device` (empty = may not even see it). Uses the device's loaded
     * `grants` when present (eager-load them for lists), otherwise one query.
     *
     * @return list<DevicePermission>
     */
    public function permissionsOn(User $user, Device $device): array
    {
        if ($user->isOwner()) {
            return DevicePermission::cases();
        }

        $grants = $device->relationLoaded('grants')
            ? $device->grants->where('user_id', $user->id)
            : $device->grants()->where('user_id', $user->id)->get();

        return DevicePermission::normalize($grants->pluck('permission'));
    }

    /**
     * Everyone who may see `$deviceId`: the recipients of its broadcasts.
     *
     * @return list<int>
     */
    public function viewerIds(string $deviceId): array
    {
        return User::query()
            ->owners()
            ->orWhereHas('grants', fn (Builder $grants) => $grants
                ->where('device_id', $deviceId)
                ->where('permission', DevicePermission::View->value))
            ->pluck('id')
            ->map(fn (mixed $id) => (int) $id)
            ->all();
    }

    /** 404 when the user can't see the device at all (IDs aren't confirmed), 403 when a permission is missing. */
    public function check(User $user, Device $device, DevicePermission $permission): Response
    {
        $granted = $this->permissionsOn($user, $device);

        return match (true) {
            in_array($permission, $granted, true) => Response::allow(),
            $granted === [] => Response::denyAsNotFound(),
            default => Response::deny("You don't have the \"{$permission->value}\" permission on this device."),
        };
    }

    /** For actions no grant unlocks (unpairing): same 404 rule, then 403 for members. */
    public function checkOwner(User $user, Device $device): Response
    {
        return match (true) {
            $user->isOwner() => Response::allow(),
            $this->permissionsOn($user, $device) === [] => Response::denyAsNotFound(),
            default => Response::deny('Only the owner can do this.'),
        };
    }
}
