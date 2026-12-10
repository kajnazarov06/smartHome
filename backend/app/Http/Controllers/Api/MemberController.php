<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\DevicePermission;
use App\Http\Controllers\Controller;
use App\Http\Requests\MemberPermissionsRequest;
use App\Http\Resources\MemberResource;
use App\Models\Device;
use App\Models\User;
use App\Services\MemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

/** The owner's view of members (routes: `can:owner`; `{member}` resolves members only). */
class MemberController extends Controller
{
    public function __construct(private readonly MemberService $members) {}

    public function index(): AnonymousResourceCollection
    {
        return MemberResource::collection(
            User::query()->members()->with('grants')->orderBy('id')->get(),
        );
    }

    /** Replaces the member's permissions on one device; `[]` takes the device away. */
    public function updatePermissions(MemberPermissionsRequest $request, User $member, Device $device): JsonResponse
    {
        $permissions = $this->members->setPermissions($member, $device, $request->permissions());

        return response()->json(['data' => [
            'device_id' => $device->id,
            'permissions' => DevicePermission::values($permissions),
        ]]);
    }

    public function destroy(User $member): Response
    {
        $this->members->remove($member);

        return response()->noContent();
    }
}
