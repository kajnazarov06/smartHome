<?php

declare(strict_types=1);

namespace App\Services;

use App\Devices\DeviceClient;
use App\Devices\Discovery\DiscoveredDevice;
use App\Devices\Exceptions\DeviceException;
use App\Devices\Exceptions\DeviceUnreachableException;
use App\Enums\DevicePermission;
use App\Enums\DeviceType;
use App\Events\LightStateUpdated;
use App\Models\Device;
use App\Models\Light;
use App\Models\User;
use App\Support\SafeBroadcast;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Log;

/**
 * Lights = the relay channels of switch boards.
 *
 * Name and room are the user's and live in the DB only (saved even when the board is offline).
 * On/off is the board's: it is never queued. A switch to an offline board fails right away with
 * `device_unreachable`, and `is_on` is written only once the board confirmed it. The board's state
 * pushes (`channels`) keep `is_on` current, including changes made on the wall switch.
 */
class LightService
{
    public function __construct(
        private readonly DeviceClient $client,
        private readonly DeviceAccess $access,
    ) {}

    /**
     * Sets up a freshly paired switch board from its `/api/info`: stores its relay count (1 when it
     * doesn't say, or says nonsense) and creates one light per channel, named "Switch {n}" with no room.
     * Re-pairing keeps the user's names; channels the board no longer has are removed.
     * Does nothing for other device types.
     */
    public function provision(Device $device, array $info): void
    {
        if ($device->type !== DeviceType::Switch) {
            return;
        }

        $count = DiscoveredDevice::channels($info['channels'] ?? null) ?? 1;
        $device->forceFill(['channels' => $count])->save();
        $device->lights()->where('channel', '>', $count)->delete();

        for ($channel = 1; $channel <= $count; $channel++) {
            Light::query()->firstOrCreate(
                ['device_id' => $device->id, 'channel' => $channel],
                ['name' => Light::defaultName($channel)],
            );
        }
    }

    /**
     * Saves name/room, then switches the light when `on` is given.
     *
     * @param  array{on?:bool,name?:string,room?:?string}  $changes
     *
     * @throws DeviceException when the board can't be reached or refuses; name/room stay saved
     */
    public function update(Light $light, array $changes): Light
    {
        $light->fill(array_intersect_key($changes, array_flip(['name', 'room'])))->save();
        $renamed = $light->wasChanged();

        try {
            if (array_key_exists('on', $changes)) {
                $this->switch($light, (bool) $changes['on']);
            }
        } finally {
            if ($renamed || $light->wasChanged('is_on')) {
                $this->broadcast($light);
            }
        }

        return $light;
    }

    /**
     * Turns off every light that is on and that the user may control, board by board. Offline boards
     * are skipped and a board that fails is logged; the result is every light the user can see,
     * as the backend now knows it.
     *
     * @return Collection<int, Light>
     */
    public function allOff(User $user): Collection
    {
        $lights = $this->lightsOf($user, DevicePermission::Control)->with('device')->where('is_on', true)->get();

        foreach ($lights as $light) {
            if (! $light->device->isOnline()) {
                continue;
            }

            try {
                $this->switch($light, false);
                $this->broadcast($light);
            } catch (DeviceException $e) {
                Log::warning('Could not switch a light off', ['device' => $light->device_id, 'channel' => $light->channel, 'error' => $e->getMessage()]);
            }
        }

        return $this->forUser($user);
    }

    /** @throws DeviceException when the board can't be reached or refuses */
    public function identify(Light $light): void
    {
        $this->client->identifyChannel($this->reachableBoard($light), $light->channel);
    }

    /**
     * The lights of every switch board the user may see.
     *
     * @return Collection<int, Light>
     */
    public function forUser(User $user): Collection
    {
        return $this->lightsOf($user)
            ->select('lights.*')
            ->join('devices', 'devices.id', '=', 'lights.device_id')
            ->orderBy('devices.name')->orderBy('lights.device_id')->orderBy('lights.channel')
            ->get();
    }

    /** @return Builder<Light> */
    private function lightsOf(User $user, DevicePermission $permission = DevicePermission::View): Builder
    {
        return Light::query()->whereIn('lights.device_id', $this->access->devicesWith($user, $permission)->select('devices.id'));
    }

    /**
     * Applies a board's state (`channels: [{channel, on}]`, from a WebSocket push, a poll or pairing)
     * and broadcasts the lights that changed. Untrusted input: malformed entries are ignored.
     */
    public function applyState(Device $device, array $state): void
    {
        $reported = [];
        foreach (is_array($state['channels'] ?? null) ? $state['channels'] : [] as $entry) {
            if (is_array($entry) && is_numeric($entry['channel'] ?? null) && is_bool($entry['on'] ?? null)) {
                $reported[(int) $entry['channel']] = $entry['on'];
            }
        }
        if ($reported === []) {
            return;
        }

        $changed = Light::query()
            ->where('device_id', $device->id)
            ->whereIn('channel', array_keys($reported))
            ->get()
            ->filter(fn (Light $light) => $light->is_on !== $reported[$light->channel]);

        foreach ($changed as $light) {
            $light->forceFill(['is_on' => $reported[$light->channel]])->save();
            SafeBroadcast::dispatch(new LightStateUpdated($light));
        }
    }

    private function switch(Light $light, bool $on): void
    {
        $body = $this->client->setChannel($this->reachableBoard($light), $light->channel, $on);

        // Trust what the board says it did, if it says so.
        $light->forceFill(['is_on' => is_bool($body['on'] ?? null) ? $body['on'] : $on])->save();
    }

    /** The light's board, or `device_unreachable` straight away when the listener hasn't heard from it. */
    private function reachableBoard(Light $light): Device
    {
        $device = $light->loadMissing('device')->device;
        if (! $device->isOnline()) {
            throw DeviceUnreachableException::forHost((string) $device->last_ip);
        }

        return $device;
    }

    private function broadcast(Light $light): void
    {
        SafeBroadcast::dispatch(new LightStateUpdated($light));
    }
}
