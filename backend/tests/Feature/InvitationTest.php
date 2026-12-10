<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Invitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class InvitationTest extends TestCase
{
    use RefreshDatabase;

    private array $spa = ['Origin' => 'http://localhost', 'Referer' => 'http://localhost/'];

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create(['username' => 'owner']);
    }

    private function invite(array $body = []): array
    {
        return $this->actingAs($this->owner)->postJson('/api/invitations', $body)->assertCreated()->json('data');
    }

    private function signUp(string $token, string $username = 'kid'): TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeaders($this->spa)->postJson('/api/auth/register', [
            'username' => $username, 'password' => 'secret-password', 'password_confirmation' => 'secret-password', 'invitation' => $token,
        ]);
    }

    public function test_owner_creates_a_link_shown_once_and_stored_hashed(): void
    {
        $data = $this->invite(['label' => "Mum's phone"]);

        $this->assertSame('http://localhost:8080/invite/'.$data['token'], $data['url']);
        $this->assertSame("Mum's phone", $data['label']);
        $this->assertNotNull($data['expires_at']);
        $this->assertDatabaseMissing('invitations', ['token_hash' => $data['token']]);
        $this->assertDatabaseHas('invitations', ['token_hash' => hash('sha256', $data['token'])]);

        $this->actingAs($this->owner)->getJson('/api/invitations')
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonMissingPath('data.0.token')->assertJsonMissingPath('data.0.token_hash');
    }

    public function test_invited_person_signs_up_as_member_and_is_signed_in(): void
    {
        $token = $this->invite()['token'];

        $this->getJson("/api/auth/invitations/{$token}")->assertOk()->assertJsonPath('data.invited_by', 'owner');

        $this->signUp($token)->assertCreated()->assertJsonPath('data.role', 'member');
        $this->withHeaders($this->spa)->getJson('/api/user')->assertOk()->assertJsonPath('data.username', 'kid');

        $this->assertNotNull(Invitation::query()->sole()->accepted_at);
    }

    public function test_a_link_works_only_once(): void
    {
        $token = $this->invite()['token'];
        $this->signUp($token)->assertCreated();

        $this->signUp($token, 'another')->assertUnprocessable()->assertJsonValidationErrors('invitation')
            ->assertJsonPath('code', 'invitation_invalid');
        $this->getJson("/api/auth/invitations/{$token}")->assertNotFound()->assertJsonPath('code', 'invitation_invalid');
        $this->assertDatabaseMissing('users', ['username' => 'another']);
    }

    public function test_expired_revoked_and_unknown_links_are_refused(): void
    {
        $expired = $this->invite()['token'];
        $this->travel(config('smarthome.invitations.ttl_minutes') + 1)->minutes();
        $this->signUp($expired)->assertJsonValidationErrors('invitation');

        $revoked = $this->invite();
        $this->actingAs($this->owner)->deleteJson("/api/invitations/{$revoked['id']}")->assertNoContent();
        $this->signUp($revoked['token'])->assertJsonValidationErrors('invitation');

        $this->signUp('made-up-token')->assertJsonValidationErrors('invitation');
        $this->assertSame(1, User::query()->count());
    }

    public function test_members_cannot_invite_or_manage_the_home(): void
    {
        $member = User::factory()->member()->create();

        $this->actingAs($member)->postJson('/api/invitations')->assertForbidden();
        $this->actingAs($member)->getJson('/api/invitations')->assertForbidden();
        $this->actingAs($member)->getJson('/api/members')->assertForbidden();
        $this->actingAs($member)->getJson('/api/discovery')->assertForbidden();
        $this->actingAs($member)->postJson('/api/pairing/start', ['host' => '192.168.1.50'])->assertForbidden();
    }
}
