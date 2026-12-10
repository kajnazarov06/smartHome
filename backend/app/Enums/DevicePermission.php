<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a member may do with one device (`device_grants`). Owners hold every permission on every device;
 * pairing, discovery, unpairing, invitations and members are owner-only and not grantable.
 * The case values double as the DevicePolicy / LightPolicy ability names (`can:control,device`).
 */
enum DevicePermission: string
{
    /** See the device, its live state, history, alarms and lights. Implied by every other permission. */
    case View = 'view';
    /** Switch lights on/off and identify them. */
    case Control = 'control';
    /** Create, change and delete alarms. */
    case Alarms = 'alarms';
    /** Rename the device and change its settings; rename lights and set their room. */
    case Settings = 'settings';

    /**
     * Deduplicated, in declaration order, with `view` added when anything is granted.
     *
     * @param  iterable<self>  $permissions
     * @return list<self>
     */
    public static function normalize(iterable $permissions): array
    {
        $given = [...$permissions];
        if ($given === []) {
            return [];
        }

        return array_values(array_filter(
            self::cases(),
            fn (self $case) => $case === self::View || in_array($case, $given, true),
        ));
    }

    /**
     * @param  iterable<self>  $permissions
     * @return list<string>
     */
    public static function values(iterable $permissions): array
    {
        return array_map(fn (self $p) => $p->value, [...$permissions]);
    }
}
