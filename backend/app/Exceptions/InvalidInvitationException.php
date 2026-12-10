<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * An invitation link that is unknown, expired, revoked or already used. Rendered in bootstrap/app.php:
 * 422 with a validation error on `invitation` at sign-up, 404 `invitation_invalid` on the lookup.
 */
class InvalidInvitationException extends RuntimeException
{
    public const CODE = 'invitation_invalid';

    public function __construct()
    {
        parent::__construct('This invitation link is invalid, expired or already used.');
    }
}
