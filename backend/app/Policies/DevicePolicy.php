<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DevicePermission;
use App\Models\Device;
use App\Models\User;
use App\Services\DeviceAccess;
use Illuminate\Auth\Access\Response;

/**
 * Abilities are the DevicePermission values (`can:view,device`, `can:control,device`, ...); the rules
 * live in DeviceAccess. The owner may do everything; a member who can't see the device gets 404,
 * a member who can see it but lacks the permission gets 403.
 */
class DevicePolicy
{
    public function __construct(private readonly DeviceAccess $access) {}

    public function view(User $user, Device $device): Response
    {
        return $this->access->check($user, $device, DevicePermission::View);
    }

    public function control(User $user, Device $device): Response
    {
        return $this->access->check($user, $device, DevicePermission::Control);
    }

    public function alarms(User $user, Device $device): Response
    {
        return $this->access->check($user, $device, DevicePermission::Alarms);
    }

    public function settings(User $user, Device $device): Response
    {
        return $this->access->check($user, $device, DevicePermission::Settings);
    }

    /** Unpairing is owner-only: not grantable. */
    public function delete(User $user, Device $device): Response
    {
        return $this->access->checkOwner($user, $device);
    }
}
