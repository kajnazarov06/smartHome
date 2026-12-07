<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One relay channel of a switch board. `name` and `room` are the user's (DB only, never pushed);
 * `is_on` mirrors the board: written after a successful switch and from the board's state pushes
 * (which also carry changes made on the wall switch). Its online state is its board's.
 *
 * @property int $id
 * @property string $device_id
 * @property int $channel
 * @property string $name
 * @property string|null $room
 * @property bool $is_on
 */
#[Fillable(['device_id', 'channel', 'name', 'room', 'is_on'])]
class Light extends Model
{
    protected $attributes = ['is_on' => false];

    protected function casts(): array
    {
        return [
            'channel' => 'integer',
            'is_on' => 'boolean',
        ];
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }

    /** Name a fresh channel gets at pairing ("Switch 2"); the UI shows it as an unnamed light. */
    public static function defaultName(int $channel): string
    {
        return "Switch {$channel}";
    }
}
