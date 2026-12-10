<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Support\Str;

/** Single-use, expiring sign-up links for new members. Only the owner creates them (routes: `can:owner`). */
class InvitationService
{
    /**
     * @return array{invitation:Invitation,token:string,url:string} the token is only ever available here
     */
    public function create(User $owner, ?string $label = null): array
    {
        $token = Str::random(48); // ~285 bits from random_bytes()

        $invitation = Invitation::query()->create([
            'token_hash' => Invitation::hashToken($token),
            'label' => $label,
            'invited_by' => $owner->id,
            'expires_at' => now()->addMinutes((int) config('smarthome.invitations.ttl_minutes')),
        ]);

        return ['invitation' => $invitation, 'token' => $token, 'url' => self::url($token)];
    }

    /** The invitation behind a link token, if it can still be used. */
    public function findPending(string $token): ?Invitation
    {
        return Invitation::query()->pending()->where('token_hash', Invitation::hashToken($token))->first();
    }

    public static function url(string $token): string
    {
        return str_replace('{token}', rawurlencode($token), (string) config('smarthome.invitations.url'));
    }
}
