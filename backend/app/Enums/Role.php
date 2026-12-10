<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * A home has exactly one owner (the first account). Members join through an invitation link
 * the owner creates, and see only the devices the owner granted them (`DevicePermission`).
 */
enum Role: string
{
    case Owner = 'owner';
    case Member = 'member';
}
