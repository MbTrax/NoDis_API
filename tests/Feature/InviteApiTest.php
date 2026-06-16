<?php

namespace Tests\Feature;

use App\Events\RoomMemberJoined;
use App\Models\Room;
use App\Models\RoomMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InviteApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_invite_is_single_use_and_adds_member_once(): void
    {
        Event::fake([RoomMemberJoined::class]);
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $other = User::factory()->create();
        $room = $this->createOwnedRoom($owner);

        Sanctum::actingAs($owner);
        $response = $this->postJson('/api/rooms/'.$room->id.'/invites')
            ->assertCreated();
        $token = $response->json('token');

        Sanctum::actingAs($member);
        $this->postJson('/api/invites/'.$token.'/accept')->assertOk();
        $this->assertDatabaseHas('room_members', [
            'room_id' => $room->id,
            'user_id' => $member->id,
            'role' => RoomMember::ROLE_MEMBER,
        ]);
        Event::assertDispatched(RoomMemberJoined::class, function (RoomMemberJoined $event) use ($room, $member) {
            return $event->membership->room_id === $room->id
                && $event->broadcastWith()['user_id'] === $member->id
                && $event->broadcastWith()['role'] === RoomMember::ROLE_MEMBER;
        });

        Sanctum::actingAs($other);
        $this->postJson('/api/invites/'.$token.'/accept')
            ->assertStatus(410)
            ->assertJsonPath('message', 'Invite has already been used.');
        Event::assertDispatchedTimes(RoomMemberJoined::class, 1);
    }

    public function test_expired_invite_returns_gone(): void
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $room = $this->createOwnedRoom($owner);
        $invite = $room->invites()->create([
            'token' => str_repeat('a', 64),
            'created_by' => $owner->id,
            'expires_at' => now()->subMinute(),
        ]);

        Sanctum::actingAs($member);
        $this->postJson('/api/invites/'.$invite->token.'/accept')->assertStatus(410);
    }

    private function createOwnedRoom(User $owner): Room
    {
        $room = Room::create(['owner_id' => $owner->id, 'name' => 'Room']);
        $room->memberships()->create([
            'user_id' => $owner->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        return $room;
    }
}
