<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\PairConfirmRequest;
use App\Http\Resources\DeviceResource;
use App\Rules\LanHost;
use App\Services\PairingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Pairing endpoints; the flow and its rules live in PairingService. */
class PairingController extends Controller
{
    public function __construct(private readonly PairingService $pairing) {}

    public function start(Request $request): JsonResponse
    {
        $data = $request->validate(['host' => ['required', 'string', new LanHost]]);

        return response()->json([
            'status' => 'code_displayed',
            'expires_in' => $this->pairing->start($data['host']),
        ]);
    }

    public function confirm(PairConfirmRequest $request): JsonResponse
    {
        $name = $request->input('name');

        $device = $this->pairing->confirm(
            $request->user(),
            $request->string('host')->value(),
            $request->string('code')->value(),
            is_string($name) ? $name : null,
        );

        return DeviceResource::make($device)->response()->setStatusCode(201);
    }
}
