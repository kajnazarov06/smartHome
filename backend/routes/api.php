<?php

declare(strict_types=1);

use App\Http\Controllers\Api\AlarmController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeviceController;
use App\Http\Controllers\Api\DiscoveryController;
use App\Http\Controllers\Api\InvitationController;
use App\Http\Controllers\Api\LightController;
use App\Http\Controllers\Api\MemberController;
use App\Http\Controllers\Api\PairingController;
use App\Http\Controllers\Api\ReadingController;
use Illuminate\Support\Facades\Route;

/*
| Public JSON API (prefix /api). The web UI and the v2 mobile app use the same routes.
| v1 auth: Sanctum SPA cookie session. v2 adds bearer-token login for the mobile app.
|
| Roles: one owner (the first account) may do everything. Members sign up through an owner's invitation
| link and only reach the devices they were granted, per permission (App\Enums\DevicePermission).
| A device a member can't see answers 404; a missing permission on a visible device answers 403.
*/

Route::prefix('auth')->group(function () {
    Route::get('status', [AuthController::class, 'status']);
    Route::post('register', [AuthController::class, 'register'])->middleware('throttle:register');
    Route::post('login', [AuthController::class, 'login']);
    Route::get('invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:invitation_lookup');
});

Route::middleware('auth:sanctum')->group(function () {
    Route::get('user', [AuthController::class, 'me']);
    Route::post('auth/logout', [AuthController::class, 'logout']);

    // Owner only: adding devices, inviting and managing members
    Route::middleware('can:owner')->group(function () {
        Route::get('discovery', [DiscoveryController::class, 'index']);
        Route::post('discovery/scan', [DiscoveryController::class, 'scan'])->middleware('throttle:discovery_scan');
        Route::post('discovery/probe', [DiscoveryController::class, 'probe'])->middleware('throttle:discovery_probe');
        Route::middleware('throttle:pairing')->group(function () {
            Route::post('pairing/start', [PairingController::class, 'start']);
            Route::post('pairing/confirm', [PairingController::class, 'confirm']);
        });

        Route::get('invitations', [InvitationController::class, 'index']);
        Route::post('invitations', [InvitationController::class, 'store']);
        Route::delete('invitations/{invitation}', [InvitationController::class, 'destroy'])->whereNumber('invitation');

        Route::get('members', [MemberController::class, 'index']);
        Route::delete('members/{member}', [MemberController::class, 'destroy'])->whereNumber('member');
        Route::put('members/{member}/devices/{device}', [MemberController::class, 'updatePermissions'])->whereNumber('member');
    });

    // Devices the user may see (owner: all; member: granted). Abilities = DevicePermission values.
    Route::get('devices', [DeviceController::class, 'index']);
    // scopeBindings: {alarm} must belong to {device}, else 404.
    Route::middleware('can:view,device')->prefix('devices/{device}')->scopeBindings()->group(function () {
        Route::get('/', [DeviceController::class, 'show']);
        Route::patch('/', [DeviceController::class, 'update'])->middleware('can:settings,device');
        Route::delete('/', [DeviceController::class, 'destroy'])->middleware('can:delete,device');
        Route::get('state', [DeviceController::class, 'state']);
        Route::put('settings', [DeviceController::class, 'updateSettings'])->middleware('can:settings,device');
        Route::get('readings', ReadingController::class);

        Route::get('alarms', [AlarmController::class, 'index']);
        Route::middleware('can:alarms,device')->group(function () {
            Route::post('alarms', [AlarmController::class, 'store']);
            Route::put('alarms/{alarm}', [AlarmController::class, 'update'])->whereNumber('alarm');
            Route::delete('alarms/{alarm}', [AlarmController::class, 'destroy'])->whereNumber('alarm');
        });
    });

    // Lights: the channels of the switch boards the user may see (others answer 404)
    Route::get('lights', [LightController::class, 'index']);
    Route::post('lights/off', [LightController::class, 'allOff']); // only the lights the user may control
    Route::middleware('can:view,light')->prefix('lights/{light}')->whereNumber('light')->group(function () {
        Route::patch('/', [LightController::class, 'update']); // on: control; name/room: settings (LightUpdateRequest)
        Route::post('identify', [LightController::class, 'identify'])->middleware('can:control,light');
    });
});
