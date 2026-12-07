<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Light;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class LightPolicy
{
    /** A light belongs to whoever owns its switch board; others get 404, like devices. */
    public function manage(User $user, Light $light): Response
    {
        return $light->loadMissing('device')->device->user_id === $user->id
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
