<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\DevicePermission;
use App\Models\Light;
use App\Models\User;
use App\Services\DeviceAccess;
use Illuminate\Auth\Access\Response;

/** A light is governed by its switch board's permissions (same 404 / 403 rules as DevicePolicy). */
class LightPolicy
{
    public function __construct(private readonly DeviceAccess $access) {}

    public function view(User $user, Light $light): Response
    {
        return $this->check($user, $light, DevicePermission::View);
    }

    /** Switch on/off, identify. */
    public function control(User $user, Light $light): Response
    {
        return $this->check($user, $light, DevicePermission::Control);
    }

    /** Name and room. */
    public function settings(User $user, Light $light): Response
    {
        return $this->check($user, $light, DevicePermission::Settings);
    }

    private function check(User $user, Light $light, DevicePermission $permission): Response
    {
        return $this->access->check($user, $light->loadMissing('device')->device, $permission);
    }
}
