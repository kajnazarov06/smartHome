<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/** Live reading pushed to the owner's browser (Echo: `.device.state` on `users.{id}` of everyone who can see the device). */
class DeviceStateUpdated implements ShouldBroadcastNow
{
    use BroadcastsToDeviceViewers, Dispatchable;

    public function __construct(
        public readonly string $deviceId,
        public readonly array $state,
    ) {}

    public function broadcastAs(): string
    {
        return 'device.state';
    }

    public function broadcastWith(): array
    {
        return ['device_id' => $this->deviceId, 'state' => $this->state];
    }
}
