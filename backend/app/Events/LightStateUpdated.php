<?php

declare(strict_types=1);

namespace App\Events;

use App\Http\Resources\LightResource;
use App\Models\Light;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A light changed: switched through the API, or on the wall switch (seen in the board's state push).
 * Echo: `.light.state {light}` on `users.{id}`.
 */
class LightStateUpdated implements ShouldBroadcastNow
{
    use BroadcastsToDeviceViewers, Dispatchable;

    /** @var array{id:int,device_id:string,channel:int,name:string,room:?string,on:bool} */
    public readonly array $light;

    public readonly string $deviceId;

    public function __construct(Light $light)
    {
        $this->light = LightResource::make($light)->resolve();
        $this->deviceId = $light->device_id;
    }

    public function broadcastAs(): string
    {
        return 'light.state';
    }

    public function broadcastWith(): array
    {
        return ['light' => $this->light];
    }
}
