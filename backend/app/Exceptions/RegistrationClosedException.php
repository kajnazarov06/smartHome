<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/** Public sign-up after the home has an owner (rendered as 403 `registration_closed` in bootstrap/app.php). */
class RegistrationClosedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct('Registration is closed. Ask the owner for an invitation link.');
    }
}
