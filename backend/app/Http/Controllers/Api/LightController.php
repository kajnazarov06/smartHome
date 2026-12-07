<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\LightUpdateRequest;
use App\Http\Resources\LightResource;
use App\Models\Light;
use App\Services\LightService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** Lights of the user's switch boards; the rules live in LightService. */
class LightController extends Controller
{
    public function __construct(private readonly LightService $lights) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return LightResource::collection($this->lights->forUser($request->user()));
    }

    /**
     * `{on?, name?, room?}`. Name/room are saved even if switching fails;
     * `on` to an offline board answers 503 `device_unreachable`.
     */
    public function update(LightUpdateRequest $request, Light $light): LightResource
    {
        return LightResource::make($this->lights->update($light, $request->validated()));
    }

    /** Every reachable light off; answers every light of the user. */
    public function allOff(Request $request): AnonymousResourceCollection
    {
        return LightResource::collection($this->lights->allOff($request->user()));
    }

    /** Blinks the light (Add device → Test). */
    public function identify(Light $light): Response
    {
        $this->lights->identify($light);

        return response()->noContent(202);
    }
}
