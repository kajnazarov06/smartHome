<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\DevicePermission;
use App\Events\DevicePermissionsChanged;
use App\Events\DeviceStateUpdated;
use App\Models\Device;
use App\Models\Light;
use App\Models\User;
use App\Services\MemberService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MemberPermissionTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private User $member;

    private Device $clock;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->owner = User::factory()->create();
        $this->member = User::factory()->member()->create();
        $this->clock = Device::factory()->for($this->owner)->create(['last_ip' => '192.168.1.50']);
    }

    /** @param list<string> $permissions */
    private function grant(Device $device, array $permissions): void
    {
        app(MemberService::class)->setPermissions($this->member, $device, array_map(DevicePermission::from(...), $permissions));
    }

    public function test_owner_sets_permissions_view_is_implied_and_member_is_told(): void
    {
        Event::fake([DevicePermissionsChanged::class]);

        $this->actingAs($this->owner)
            ->putJson("/api/members/{$this->member->id}/devices/{$this->clock->id}", ['permissions' => ['alarms']])
            ->assertOk()
            ->assertJsonPath('data.permissions', ['view', 'alarms']);

        $this->actingAs($this->owner)->getJson('/api/members')
            ->assertJsonPath('data.0.role', 'member')
            ->assertJsonPath('data.0.devices.0', ['device_id' => $this->clock->id, 'permissions' => ['view', 'alarms']]);

        Event::assertDispatched(DevicePermissionsChanged::class, fn ($e) => $e->userId === $this->member->id && $e->permissions === ['view', 'alarms']);
    }

    public function test_an_empty_set_revokes_access(): void
    {
        $this->grant($this->clock, ['view']);

        $this->actingAs($this->owner)
            ->putJson("/api/members/{$this->member->id}/devices/{$this->clock->id}", ['permissions' => []])
            ->assertJsonPath('data.permissions', []);

        $this->actingAs($this->member)->getJson("/api/devices/{$this->clock->id}")->assertNotFound();
    }

    public function test_invalid_permissions_and_the_owner_as_member_are_refused(): void
    {
        $this->actingAs($this->owner)
            ->putJson("/api/members/{$this->member->id}/devices/{$this->clock->id}", ['permissions' => ['delete']])
            ->assertJsonValidationErrors('permissions.0');

        $this->actingAs($this->owner)
            ->putJson("/api/members/{$this->owner->id}/devices/{$this->clock->id}", ['permissions' => ['view']])
            ->assertNotFound();
        $this->actingAs($this->owner)->deleteJson("/api/members/{$this->owner->id}")->assertNotFound();
    }

    public function test_view_only_member_can_read_but_not_change(): void
    {
        $this->grant($this->clock, ['view']);
        $url = "/api/devices/{$this->clock->id}";

        $this->actingAs($this->member)->getJson($url)->assertOk()->assertJsonPath('data.permissions', ['view']);
        $this->actingAs($this->member)->getJson("{$url}/readings?range=24h")->assertOk();

        $this->actingAs($this->member)->patchJson($url, ['name' => 'Mine'])->assertForbidden();
        $this->actingAs($this->member)->putJson("{$url}/settings", ['brightness' => 10])->assertForbidden();
        $this->actingAs($this->member)->postJson("{$url}/alarms", ['time' => '07:00', 'days' => []])->assertForbidden();
        $this->actingAs($this->member)->deleteJson($url)->assertForbidden();
        $this->assertModelExists($this->clock);
    }

    public function test_alarms_permission_allows_alarm_changes_only(): void
    {
        $this->grant($this->clock, ['alarms']);
        Http::fake(['192.168.1.50/api/alarms' => Http::response(['api_version' => 1, 'id' => 4, 'time' => '07:00', 'days' => [], 'enabled' => true])]);

        $this->actingAs($this->member)->postJson("/api/devices/{$this->clock->id}/alarms", ['time' => '07:00', 'days' => []])->assertCreated();
        $this->actingAs($this->member)->putJson("/api/devices/{$this->clock->id}/settings", ['brightness' => 10])->assertForbidden();
    }

    public function test_member_lights_follow_their_board_permissions(): void
    {
        $board = Device::factory()->for($this->owner)->switchBoard(1)->create(['last_ip' => '192.168.1.60']);
        $light = Light::query()->create(['device_id' => $board->id, 'channel' => 1, 'name' => 'Lamp', 'is_on' => true]);
        $hidden = Device::factory()->for($this->owner)->switchBoard(1)->create();
        Light::query()->create(['device_id' => $hidden->id, 'channel' => 1, 'name' => 'Hidden', 'is_on' => true]);

        $this->actingAs($this->member)->getJson('/api/lights')->assertJsonCount(0, 'data');
        $this->actingAs($this->member)->patchJson("/api/lights/{$light->id}", ['on' => false])->assertNotFound();

        $this->grant($board, ['view']);
        $this->actingAs($this->member)->getJson('/api/lights')->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Lamp');
        $this->actingAs($this->member)->patchJson("/api/lights/{$light->id}", ['on' => false])->assertForbidden();
        $this->actingAs($this->member)->patchJson("/api/lights/{$light->id}", ['name' => 'Desk'])->assertForbidden();
        $this->actingAs($this->member)->postJson('/api/lights/off')->assertOk(); // nothing it may control: no device call

        $this->grant($board, ['control']);
        Http::fake(['192.168.1.60/api/channels/1' => Http::response(['api_version' => 1, 'channel' => 1, 'on' => false])]);
        $this->actingAs($this->member)->patchJson("/api/lights/{$light->id}", ['on' => false])->assertOk()->assertJsonPath('data.on', false);
        $this->actingAs($this->member)->patchJson("/api/lights/{$light->id}", ['name' => 'Desk'])->assertForbidden();
    }

    public function test_device_broadcasts_reach_the_owner_and_members_who_can_view(): void
    {
        $this->grant($this->clock, ['view']);
        $outsider = User::factory()->member()->create();

        $channels = array_map(fn ($c) => $c->name, (new DeviceStateUpdated($this->clock->id, []))->broadcastOn());

        $this->assertEqualsCanonicalizing(["private-users.{$this->owner->id}", "private-users.{$this->member->id}"], $channels);
        $this->assertNotContains("private-users.{$outsider->id}", $channels);
    }

    public function test_removing_a_member_keeps_the_devices_and_drops_the_grants(): void
    {
        $this->grant($this->clock, ['view', 'alarms']);

        $this->actingAs($this->owner)->deleteJson("/api/members/{$this->member->id}")->assertNoContent();

        $this->assertModelMissing($this->member);
        $this->assertModelExists($this->clock);
        $this->assertDatabaseCount('device_grants', 0);
    }
}
