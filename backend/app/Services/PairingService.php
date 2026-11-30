<?php

declare(strict_types=1);

namespace App\Services;

use App\Devices\DeviceClient;
use App\Devices\DeviceStateStore;
use App\Devices\Exceptions\DeviceException;
use App\Devices\Exceptions\UnsupportedDeviceTypeException;
use App\Enums\DeviceType;
use App\Models\Device;
use App\Models\User;
use Illuminate\Support\Facades\Log;

/**
 * Pairing = physical presence: the clock shows a 6-digit code (120 s) that the user types in;
 * the device returns a long random token which only the backend keeps (encrypted).
 * The device itself enforces the 5-tries / 5-minute lockout.
 */
class PairingService
{
    public function __construct(
        private readonly DeviceClient $client,
        private readonly AlarmService $alarms,
        private readonly DeviceStateStore $states,
    ) {}

    /**
     * Makes the clock show its pairing code.
     *
     * @return int seconds the code stays valid
     */
    public function start(string $host): int
    {
        $this->supportedType($this->client->info($host)); // don't show a code for a device we can't pair
        $body = $this->client->startPairing($host);

        return (int) ($body['expires_in'] ?? 120);
    }

    /** Exchanges the code for a token and stores the device for `$user`. */
    public function confirm(User $user, string $host, string $code, ?string $name = null): Device
    {
        // Check the type before the device issues a token, so an unsupported device is never left holding one.
        $info = $this->client->info($host);
        $type = $this->supportedType($info);
        $token = $this->client->confirmPairing($host, $code);

        $existing = Device::query()->find($info['id']);
        if ($existing && $existing->user_id !== $user->id) {
            // The clock was factory-reset and paired again by another account: the old token is dead anyway.
            Log::info('Device re-paired by a different account', ['device' => $info['id']]);
            $existing = null;
        }

        $name = $name
            ?: $existing?->name
            ?? $info['name']
            ?? 'Clock '.strtoupper(substr($info['id'], -4));

        $device = Device::query()->updateOrCreate(['id' => $info['id']], [
            'user_id' => $user->id,
            'type' => $type,
            'name' => $name,
            'token' => $token,
            'last_ip' => $host,
            'fw_version' => $info['fw'] ?? null,
            'mac' => $info['mac'] ?? null,
            'capabilities' => $info['capabilities'] ?? [],
            'last_seen_at' => now(),
        ]);

        $this->bestEffortSetup($device, $name, $info);

        return $device->refresh();
    }

    private function supportedType(array $info): DeviceType
    {
        $type = (string) ($info['type'] ?? '');

        return DeviceType::tryFrom($type) ?? throw new UnsupportedDeviceTypeException($type);
    }

    /** Pushes the chosen name and warms the caches; pairing already succeeded, so failures are only logged. */
    private function bestEffortSetup(Device $device, string $name, array $info): void
    {
        try {
            if ($name !== ($info['name'] ?? null)) {
                $this->client->updateSettings($device, ['name' => $name]);
            }
            $this->states->put($device->id, $this->client->state($device));
            $this->alarms->sync($device, wait: 0); // adopts alarms already on the clock
        } catch (DeviceException $e) {
            Log::warning('Post-pairing setup failed', ['device' => $device->id, 'error' => $e->getMessage()]);
        }
    }
}
