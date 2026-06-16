<?php

namespace Tests\Feature;

use App\Events\RoomUpdated;
use App\Models\Room;
use App\Models\RoomMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_is_automatically_added_and_room_is_private(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();

        Sanctum::actingAs($owner);
        $roomId = $this->postJson('/api/rooms', [
            'name' => 'Backend',
            'description' => 'Private room',
        ])->assertCreated()->json('data.id');

        $this->assertDatabaseHas('room_members', [
            'room_id' => $roomId,
            'user_id' => $owner->id,
            'role' => RoomMember::ROLE_OWNER,
        ]);

        Sanctum::actingAs($outsider);
        $this->getJson('/api/rooms/'.$roomId)->assertForbidden();
        $this->getJson('/api/rooms/'.$roomId.'/messages')->assertForbidden();
        $this->postJson('/api/rooms/'.$roomId.'/livekit-token')->assertForbidden();
    }

    public function test_only_owner_can_update_delete_or_create_invite(): void
    {
        Event::fake([RoomUpdated::class]);
        [$room, $owner, $member] = $this->roomWithMember();

        Sanctum::actingAs($member);
        $this->patchJson('/api/rooms/'.$room->id, ['name' => 'Changed'])->assertForbidden();
        $this->deleteJson('/api/rooms/'.$room->id)->assertForbidden();
        $this->postJson('/api/rooms/'.$room->id.'/invites')->assertForbidden();

        Sanctum::actingAs($owner);
        $this->patchJson('/api/rooms/'.$room->id, ['name' => 'Changed'])
            ->assertOk()
            ->assertJsonPath('data.name', 'Changed');

        Event::assertDispatched(RoomUpdated::class, function (RoomUpdated $event) use ($room) {
            $payload = $event->broadcastWith();

            return $payload['id'] === $room->id
                && $payload['name'] === 'Changed'
                && $payload['members_count'] === 2;
        });
    }

    private function roomWithMember(): array
    {
        $owner = User::factory()->create();
        $member = User::factory()->create();
        $room = Room::create([
            'owner_id' => $owner->id,
            'name' => 'Room',
        ]);
        $room->memberships()->create([
            'user_id' => $owner->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);
        $room->memberships()->create([
            'user_id' => $member->id,
            'role' => RoomMember::ROLE_MEMBER,
            'joined_at' => now(),
        ]);

        return [$room, $owner, $member];
    }
}
