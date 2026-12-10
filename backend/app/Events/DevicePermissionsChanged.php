<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * The owner changed a member's permissions on a device (Echo: `.device.permissions` on the member's
 * `users.{id}`). Empty `permissions` = the device was taken away: drop it from the cache.
 */
class DevicePermissionsChanged implements ShouldBroadcastNow
{
    use BroadcastsToUser, Dispatchable;

    /** @param list<string> $permissions */
    public function __construct(
        public readonly int $userId,
        public readonly string $deviceId,
        public readonly array $permissions,
    ) {}

    public function broadcastAs(): string
    {
        return 'device.permissions';
    }

    public function broadcastWith(): array
    {
        return ['device_id' => $this->deviceId, 'permissions' => $this->permissions];
    }
}
