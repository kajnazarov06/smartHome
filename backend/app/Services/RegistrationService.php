<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\Role;
use App\Exceptions\InvalidInvitationException;
use App\Exceptions\RegistrationClosedException;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Accounts are created two ways only: the first one becomes the home's owner; every later one is a
 * member who signed up through an owner's invitation link. There is never more than one owner.
 */
class RegistrationService
{
    public function __construct(private readonly InvitationService $invitations) {}

    public function ownerExists(): bool
    {
        return User::query()->owners()->exists();
    }

    /**
     * Creates the owner. Serialised by a lock, so two simultaneous first sign-ups can't both become owner.
     *
     * @param  array{username?:?string,email?:?string,password:string}  $data
     *
     * @throws RegistrationClosedException when the home already has an owner
     */
    public function registerOwner(array $data): User
    {
        return Cache::lock('smarthome:register-owner', 10)->block(5, function () use ($data) {
            if ($this->ownerExists()) {
                throw new RegistrationClosedException;
            }

            return $this->create($data, Role::Owner);
        });
    }

    /**
     * Creates a member and uses up the invitation (atomically: one link, one account).
     *
     * @param  array{username?:?string,email?:?string,password:string}  $data
     *
     * @throws InvalidInvitationException when the link is unknown, expired or already used
     */
    public function registerMember(string $token, array $data): User
    {
        return DB::transaction(function () use ($token, $data) {
            $invitation = $this->invitations->findPending($token);
            $user = $invitation ? $this->create($data, Role::Member) : null;

            // Conditional update = the claim: a concurrent request with the same link updates 0 rows.
            $claimed = $user !== null && Invitation::query()->whereKey($invitation->id)->whereNull('accepted_at')
                ->update(['accepted_at' => now(), 'accepted_by' => $user->id]) === 1;

            if (! $claimed) {
                throw new InvalidInvitationException;
            }

            return $user;
        });
    }

    private function create(array $data, Role $role): User
    {
        $user = new User(array_intersect_key($data, array_flip(['username', 'email', 'password'])));
        $user->forceFill(['role' => $role])->save();

        return $user;
    }
}
