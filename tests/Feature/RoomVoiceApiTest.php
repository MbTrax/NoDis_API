<?php

namespace Tests\Feature;

use App\Events\VoiceParticipantJoined;
use App\Events\VoiceParticipantLeft;
use App\Events\VoiceParticipantUpdated;
use App\Events\RoomMemberRemoved;
use App\Models\Room;
use App\Models\RoomMember;
use App\Models\RoomVoiceParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RoomVoiceApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_room_member_can_join_update_and_leave_voice_state(): void
    {
        Event::fake([
            VoiceParticipantJoined::class,
            VoiceParticipantUpdated::class,
            VoiceParticipantLeft::class,
        ]);
        [$room, $owner] = $this->ownedRoom();
        Sanctum::actingAs($owner);

        $joinResponse = $this->postJson('/api/rooms/'.$room->id.'/voice/join', [
            'mic_enabled' => true,
            'screen_sharing' => false,
        ])
            ->assertOk()
            ->assertJsonPath('data.user_id', $owner->id)
            ->assertJsonPath('data.name', $owner->name)
            ->assertJsonPath('data.mic_enabled', true)
            ->assertJsonPath('data.screen_sharing', false);

        $this->assertNotNull($joinResponse->json('data.joined_at'));
        $this->assertNotNull($joinResponse->json('data.last_heartbeat_at'));
        $this->assertDatabaseHas('room_voice_participants', [
            'room_id' => $room->id,
            'user_id' => $owner->id,
            'mic_enabled' => true,
            'screen_sharing' => false,
        ]);

        Event::assertDispatched(VoiceParticipantJoined::class, function ($event) use ($room, $owner) {
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'VoiceParticipantJoined'
                && $payload['room_id'] === $room->id
                && $payload['participant']['user_id'] === $owner->id
                && $payload['participant']['mic_enabled'] === true;
        });

        $this->postJson('/api/rooms/'.$room->id.'/voice/join')
            ->assertOk()
            ->assertJsonPath('data.mic_enabled', false)
            ->assertJsonPath('data.screen_sharing', false);

        Event::fake([VoiceParticipantUpdated::class]);

        $this->postJson('/api/rooms/'.$room->id.'/voice/heartbeat', [
            'mic_enabled' => false,
            'screen_sharing' => false,
        ])->assertOk();

        Event::assertNotDispatched(VoiceParticipantUpdated::class);

        $this->patchJson('/api/rooms/'.$room->id.'/voice/state', [
            'mic_enabled' => false,
            'screen_sharing' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.mic_enabled', false)
            ->assertJsonPath('data.screen_sharing', true);

        Event::assertDispatched(VoiceParticipantUpdated::class, function ($event) use ($room, $owner) {
            $payload = $event->broadcastWith();

            return $event->broadcastAs() === 'VoiceParticipantUpdated'
                && $payload['room_id'] === $room->id
                && $payload['participant']['user_id'] === $owner->id
                && $payload['participant']['screen_sharing'] === true;
        });

        Event::fake([VoiceParticipantLeft::class]);

        $this->postJson('/api/rooms/'.$room->id.'/voice/leave')
            ->assertNoContent();

        $this->assertDatabaseMissing('room_voice_participants', [
            'room_id' => $room->id,
            'user_id' => $owner->id,
        ]);
        Event::assertDispatched(VoiceParticipantLeft::class, function ($event) use ($room, $owner) {
            return $event->broadcastAs() === 'VoiceParticipantLeft'
                && $event->broadcastWith() === [
                    'room_id' => $room->id,
                    'user_id' => $owner->id,
                ];
        });
    }

    public function test_voice_participant_list_removes_stale_records_and_broadcasts_leave(): void
    {
        Event::fake([VoiceParticipantLeft::class]);
        [$room, $owner] = $this->ownedRoom();
        $activeUser = $this->addMember($room);
        $staleUser = $this->addMember($room);

        $active = $room->voiceParticipants()->create([
            'user_id' => $activeUser->id,
            'mic_enabled' => true,
            'last_heartbeat_at' => now()->subSeconds(10),
            'joined_at' => now()->subMinute(),
        ]);
        $room->voiceParticipants()->create([
            'user_id' => $staleUser->id,
            'screen_sharing' => true,
            'last_heartbeat_at' => now()->subSeconds(31),
            'joined_at' => now()->subMinutes(2),
        ]);

        Sanctum::actingAs($owner);

        $this->getJson('/api/rooms/'.$room->id.'/voice-participants')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.user_id', $activeUser->id)
            ->assertJsonPath('data.0.mic_enabled', true)
            ->assertJsonPath('data.0.screen_sharing', false)
            ->assertJsonPath('data.0.joined_at', $active->joined_at->toISOString());

        $this->assertDatabaseMissing('room_voice_participants', [
            'room_id' => $room->id,
            'user_id' => $staleUser->id,
        ]);
        Event::assertDispatched(VoiceParticipantLeft::class, fn ($event) => $event->broadcastWith() === [
            'room_id' => $room->id,
            'user_id' => $staleUser->id,
        ]);
    }

    public function test_heartbeat_recreates_missing_participant_and_broadcasts_update(): void
    {
        Event::fake([VoiceParticipantUpdated::class]);
        [$room, $owner] = $this->ownedRoom();
        Sanctum::actingAs($owner);

        $this->postJson('/api/rooms/'.$room->id.'/voice/heartbeat', [
            'mic_enabled' => true,
        ])
            ->assertOk()
            ->assertJsonPath('data.user_id', $owner->id)
            ->assertJsonPath('data.mic_enabled', true)
            ->assertJsonPath('data.screen_sharing', false);

        Event::assertDispatched(VoiceParticipantUpdated::class);
    }

    public function test_only_room_members_can_access_voice_endpoints(): void
    {
        [$room] = $this->ownedRoom();
        $outsider = User::factory()->create();

        $this->getJson('/api/rooms/'.$room->id.'/voice-participants')
            ->assertUnauthorized();

        Sanctum::actingAs($outsider);

        $this->getJson('/api/rooms/'.$room->id.'/voice-participants')
            ->assertForbidden();
        $this->postJson('/api/rooms/'.$room->id.'/voice/join')
            ->assertForbidden();
        $this->postJson('/api/rooms/'.$room->id.'/voice/heartbeat')
            ->assertForbidden();
        $this->patchJson('/api/rooms/'.$room->id.'/voice/state', [
            'mic_enabled' => true,
        ])->assertForbidden();
        $this->postJson('/api/rooms/'.$room->id.'/voice/leave')
            ->assertForbidden();
    }

    public function test_removing_room_membership_removes_voice_participant(): void
    {
        Event::fake([VoiceParticipantLeft::class, RoomMemberRemoved::class]);
        [$room] = $this->ownedRoom();
        $member = $this->addMember($room);
        $membership = RoomMember::where('room_id', $room->id)
            ->where('user_id', $member->id)
            ->firstOrFail();

        RoomVoiceParticipant::create([
            'room_id' => $room->id,
            'user_id' => $member->id,
            'last_heartbeat_at' => now(),
            'joined_at' => now(),
        ]);

        $membership->delete();

        $this->assertDatabaseMissing('room_voice_participants', [
            'room_id' => $room->id,
            'user_id' => $member->id,
        ]);
        Event::assertDispatched(VoiceParticipantLeft::class, fn ($event) => $event->broadcastWith() === [
            'room_id' => $room->id,
            'user_id' => $member->id,
        ]);
        Event::assertDispatched(RoomMemberRemoved::class, fn ($event) => $event->broadcastWith() === [
            'room_id' => $room->id,
            'user_id' => $member->id,
        ]);
    }

    private function ownedRoom(): array
    {
        $owner = User::factory()->create(['name' => 'Alice']);
        $room = Room::create([
            'owner_id' => $owner->id,
            'name' => 'Voice Room',
        ]);
        $room->memberships()->create([
            'user_id' => $owner->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        return [$room, $owner];
    }

    private function addMember(Room $room): User
    {
        $user = User::factory()->create();
        $room->memberships()->create([
            'user_id' => $user->id,
            'role' => RoomMember::ROLE_MEMBER,
            'joined_at' => now(),
        ]);

        return $user;
    }
}
