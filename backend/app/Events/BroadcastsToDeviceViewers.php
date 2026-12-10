<?php

declare(strict_types=1);

namespace App\Events;

use App\Services\DeviceAccess;
use Illuminate\Broadcasting\PrivateChannel;

/**
 * A device event goes to the private channel (`users.{id}`) of everyone who may see the device:
 * the owner and members granted `view`. Resolved at broadcast time, so permission changes apply
 * to the very next event. The using class provides `$deviceId`.
 */
trait BroadcastsToDeviceViewers
{
    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return array_map(fn (int $id) => new PrivateChannel("users.{$id}"), app(DeviceAccess::class)->viewerIds($this->deviceId));
    }
}
