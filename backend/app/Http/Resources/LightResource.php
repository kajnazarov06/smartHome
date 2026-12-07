<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Light;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A light = one channel of a switch board. Its online state is its board's (`device_id`),
 * so it is not repeated here. Also the `.light.state` broadcast payload.
 *
 * @mixin Light
 */
class LightResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'device_id' => $this->device_id,
            'channel' => $this->channel,
            'name' => $this->name,
            'room' => $this->room,
            'on' => $this->is_on,
        ];
    }
}
