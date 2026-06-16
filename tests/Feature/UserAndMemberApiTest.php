<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class UserAndMemberApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_public_user_profile_requires_authentication(): void
    {
        $user = User::factory()->create();

        $this->getJson('/api/users/'.$user->id)
            ->assertUnauthorized()
            ->assertJson(['message' => 'Unauthenticated.']);
    }

    public function test_authenticated_user_can_view_public_profile_with_only_mutual_rooms(): void
    {
        $currentUser = User::factory()->create(['last_seen_at' => null]);
        $profileUser = User::factory()->create([
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'avatar_path' => 'avatars/alice.jpg',
        ]);
        $profileUser->forceFill([
            'last_seen_at' => now()->subMinutes(30)->startOfSecond(),
        ])->saveQuietly();
        $profileUser->createToken('private-token');

        $mutualRoom = Room::create([
            'owner_id' => $profileUser->id,
            'name' => 'General',
        ]);
        $mutualRoom->memberships()->createMany([
            [
                'user_id' => $profileUser->id,
                'role' => RoomMember::ROLE_OWNER,
                'joined_at' => now()->subMinute(),
            ],
            [
                'user_id' => $currentUser->id,
                'role' => RoomMember::ROLE_MEMBER,
                'joined_at' => now(),
            ],
        ]);

        $profileOnlyRoom = Room::create([
            'owner_id' => $profileUser->id,
            'name' => 'Private',
        ]);
        $profileOnlyRoom->memberships()->create([
            'user_id' => $profileUser->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        $currentOnlyRoom = Room::create([
            'owner_id' => $currentUser->id,
            'name' => 'Current only',
        ]);
        $currentOnlyRoom->memberships()->create([
            'user_id' => $currentUser->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($currentUser);

        $response = $this->getJson('/api/users/'.$profileUser->id)
            ->assertOk()
            ->assertJsonPath('data.id', $profileUser->id)
            ->assertJsonPath('data.name', 'Alice')
            ->assertJsonPath('data.avatar_url', $profileUser->avatar_url)
            ->assertJsonPath('data.created_at', $profileUser->created_at->toISOString())
            ->assertJsonPath('data.last_seen_at', $profileUser->last_seen_at->toISOString())
            ->assertJsonCount(1, 'data.mutual_rooms')
            ->assertJsonPath('data.mutual_rooms.0.id', $mutualRoom->id)
            ->assertJsonPath('data.mutual_rooms.0.name', 'General')
            ->assertJsonPath('data.mutual_rooms.0.avatar_url', null)
            ->assertJsonMissingPath('data.email')
            ->assertJsonMissingPath('data.password')
            ->assertJsonMissingPath('data.remember_token')
            ->assertJsonMissingPath('data.avatar_path')
            ->assertJsonMissingPath('data.tokens');

        $this->assertEqualsCanonicalizing(
            ['id', 'name', 'avatar_url', 'created_at', 'last_seen_at', 'mutual_rooms'],
            array_keys($response->json('data')),
        );
        $this->assertNotNull($currentUser->fresh()->last_seen_at);
    }

    public function test_public_profile_returns_empty_mutual_rooms_when_users_share_none(): void
    {
        $currentUser = User::factory()->create();
        $profileUser = User::factory()->create();

        Sanctum::actingAs($currentUser);

        $this->getJson('/api/users/'.$profileUser->id)
            ->assertOk()
            ->assertJsonPath('data.mutual_rooms', []);
    }

    public function test_last_seen_is_not_written_on_every_authenticated_request(): void
    {
        $lastSeenAt = now()->subSeconds(20)->startOfSecond();
        $user = User::factory()->create();
        $user->forceFill(['last_seen_at' => $lastSeenAt])->saveQuietly();

        Sanctum::actingAs($user);

        $this->getJson('/api/me')->assertOk();

        $this->assertTrue($user->fresh()->last_seen_at->equalTo($lastSeenAt));
    }

    public function test_room_member_can_fetch_member_list(): void
    {
        $owner = User::factory()->create(['name' => 'Alice']);
        $member = User::factory()->create(['name' => 'Alex']);
        $room = Room::create(['owner_id' => $owner->id, 'name' => 'Room']);
        $room->memberships()->create([
            'user_id' => $owner->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now()->subMinute(),
        ]);
        $room->memberships()->create([
            'user_id' => $member->id,
            'role' => RoomMember::ROLE_MEMBER,
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($member);

        $this->getJson('/api/rooms/'.$room->id.'/members')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $owner->id)
            ->assertJsonPath('data.0.role', RoomMember::ROLE_OWNER)
            ->assertJsonPath('data.1.id', $member->id)
            ->assertJsonMissingPath('data.0.email');
    }

    public function test_outsider_cannot_fetch_room_members(): void
    {
        $owner = User::factory()->create();
        $outsider = User::factory()->create();
        $room = Room::create(['owner_id' => $owner->id, 'name' => 'Room']);
        $room->memberships()->create([
            'user_id' => $owner->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($outsider);

        $this->getJson('/api/rooms/'.$room->id.'/members')->assertForbidden();
    }

    public function test_authenticated_user_can_search_by_name_or_email_without_exposing_email(): void
    {
        $currentUser = User::factory()->create();
        $byName = User::factory()->create([
            'name' => 'Alex Stone',
            'email' => 'stone@example.com',
        ]);
        $byEmail = User::factory()->create([
            'name' => 'Another User',
            'email' => 'alex@example.com',
        ]);
        User::factory()->create([
            'name' => 'Unrelated',
            'email' => 'unrelated@example.com',
        ]);

        Sanctum::actingAs($currentUser);

        $response = $this->getJson('/api/users/search?q=alex')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.avatar_path');

        $this->assertEqualsCanonicalizing(
            [$byName->id, $byEmail->id],
            collect($response->json('data'))->pluck('id')->all(),
        );

        $this->getJson('/api/users/search?q=a')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('q');
    }
}
