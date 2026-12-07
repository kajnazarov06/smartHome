<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Device types this backend can pair and control. The value is what the device reports
 * in `GET /api/info` (`type`) and in its mDNS TXT record.
 *
 * Stored as a plain string column: adding a type is a new case here, with no migration.
 * The UI renders a device from `type` + `capabilities`.
 */
enum DeviceType: string
{
    case Clock = 'clock';
    case Switch = 'switch';

    public function label(): string
    {
        return match ($this) {
            self::Clock => 'Clock station',
            self::Switch => 'Smart switch',
        };
    }

    /** Name given at pairing when neither the user nor the device supplied one, e.g. "Clock AB12". */
    public function defaultName(string $deviceId): string
    {
        $prefix = match ($this) {
            self::Clock => 'Clock',
            self::Switch => 'Switch',
        };

        return $prefix.' '.strtoupper(substr($deviceId, -4));
    }
}
