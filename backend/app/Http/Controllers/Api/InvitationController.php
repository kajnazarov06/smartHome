<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidInvitationException;
use App\Http\Controllers\Controller;
use App\Http\Requests\InvitationRequest;
use App\Http\Resources\InvitationResource;
use App\Models\Invitation;
use App\Services\InvitationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Member invitation links. Owner only, except show() which the invited person calls before signing up. */
class InvitationController extends Controller
{
    public function __construct(private readonly InvitationService $invitations) {}

    /** Links not used yet and not expired. */
    public function index(): AnonymousResourceCollection
    {
        return InvitationResource::collection(Invitation::query()->pending()->latest()->get());
    }

    /** 201 with `token` and `url`: shown only now, the token itself is not stored. */
    public function store(InvitationRequest $request): JsonResponse
    {
        $label = $request->validated('label');
        $created = $this->invitations->create($request->user(), is_string($label) ? $label : null);

        return InvitationResource::make($created['invitation'])
            ->additional(['data' => ['token' => $created['token'], 'url' => $created['url']]])
            ->response()
            ->setStatusCode(201);
    }

    /** Revokes a link (used or not). */
    public function destroy(Invitation $invitation): Response
    {
        $invitation->delete();

        return response()->noContent();
    }

    /** Public: lets the sign-up page check a link and show who invited you. */
    public function show(string $token): JsonResponse
    {
        $invitation = $this->invitations->findPending($token)?->load('inviter')
            ?? throw new InvalidInvitationException;

        return response()->json(['data' => [
            'invited_by' => $invitation->inviter->username ?? $invitation->inviter->email,
            'expires_at' => $invitation->expires_at->toIso8601String(),
        ]]);
    }
}
