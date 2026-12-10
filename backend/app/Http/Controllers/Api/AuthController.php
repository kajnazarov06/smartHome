<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Http\Requests\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\RegistrationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Local accounts on Sanctum SPA cookie sessions (call GET /sanctum/csrf-cookie first).
 * v2 (mobile app) will add bearer-token login; HasApiTokens and the tokens table are already in place.
 */
class AuthController extends Controller
{
    public function __construct(private readonly RegistrationService $registration) {}

    /**
     * Lets the UI decide between the screens on first launch: no owner yet = owner sign-up,
     * otherwise sign-in (or member sign-up when opened from an invitation link).
     */
    public function status(): JsonResponse
    {
        $hasOwner = $this->registration->ownerExists();

        return response()->json([
            'has_users' => $hasOwner || User::query()->exists(),
            'has_owner' => $hasOwner,
            'registration_open' => ! $hasOwner, // public sign-up = the owner only; members need an invitation
        ]);
    }

    /**
     * The first account becomes the owner. After that, sign-up needs `invitation` (the token from
     * the owner's link) and creates a member: 403 without one, 422 `invitation` when it is unusable.
     */
    public function register(RegisterRequest $request): JsonResponse
    {
        $data = $request->safe()->except('invitation');
        $token = $request->validated('invitation');

        $user = is_string($token) && $token !== ''
            ? $this->registration->registerMember($token, $data)
            : $this->registration->registerOwner($data);

        // Sign the browser in right away. A request from outside the SPA origin has no session to sign into.
        if ($request->hasSession()) {
            Auth::guard('web')->login($user);
            $request->session()->regenerate();
        }

        return UserResource::make($user)->response()->setStatusCode(201);
    }

    public function login(LoginRequest $request): UserResource
    {
        abort_unless($request->hasSession(), 400, 'Sign-in is only available from the web UI (SANCTUM_STATEFUL_DOMAINS).');
        $this->ensureNotRateLimited($request);

        if (! Auth::guard('web')->attempt($request->credentials(), $request->boolean('remember'))) {
            RateLimiter::hit($request->throttleKey());

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        RateLimiter::clear($request->throttleKey());
        $request->session()->regenerate();

        return UserResource::make(Auth::guard('web')->user());
    }

    public function logout(Request $request): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }

    public function me(Request $request): JsonResponse
    {
        // Explicit 200: JsonResource would answer 201 for a model created earlier in the same process.
        return UserResource::make($request->user())->response()->setStatusCode(200);
    }

    private function ensureNotRateLimited(LoginRequest $request): void
    {
        if (! RateLimiter::tooManyAttempts($request->throttleKey(), (int) config('smarthome.rate_limits.login', 5))) {
            return;
        }

        throw ValidationException::withMessages([
            'login' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($request->throttleKey()), 'minutes' => 1]),
        ])->status(429);
    }
}
