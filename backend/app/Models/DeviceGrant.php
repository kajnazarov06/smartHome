<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DevicePermission;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One permission of one member on one device. Written only by MemberService::setPermissions().
 *
 * @property int $user_id
 * @property string $device_id
 * @property DevicePermission $permission
 */
#[Fillable(['user_id', 'device_id', 'permission'])]
class DeviceGrant extends Model
{
    protected function casts(): array
    {
        return ['permission' => DevicePermission::class];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Device, $this> */
    public function device(): BelongsTo
    {
        return $this->belongsTo(Device::class);
    }
}
