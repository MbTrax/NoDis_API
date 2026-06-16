<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Tests\TestCase;

class BroadcastChannelTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('broadcasting.default', 'reverb');
        config()->set('broadcasting.connections.reverb', [
            'driver' => 'reverb',
            'key' => 'test-key',
            'secret' => 'test-secret',
            'app_id' => 'test-app',
            'options' => [
                'host' => '127.0.0.1',
                'port' => 8080,
                'scheme' => 'http',
                'useTLS' => false,
            ],
            'client_options' => [],
        ]);

        Broadcast::purge('reverb');
        require base_path('routes/channels.php');
    }

    public function test_member_can_authorize_private_and_presence_room_channels(): void
    {
        [$room, $member] = $this->ownedRoom();
        $token = $member->createToken('broadcast')->plainTextToken;

        foreach (['private-room.', 'presence-room.'] as $prefix) {
            $this->withToken($token)
                ->postJson('/broadcasting/auth', [
                    'socket_id' => '1234.5678',
                    'channel_name' => $prefix.$room->id,
                ])
                ->assertOk()
                ->assertJsonStructure(['auth']);
        }
    }

    public function test_authenticated_user_can_authorize_global_online_presence_channel(): void
    {
        $user = User::factory()->create([
            'name' => 'Alice',
            'email' => 'alice@example.com',
            'avatar_path' => 'avatars/alice.jpg',
        ]);
        $token = $user->createToken('broadcast')->plainTextToken;

        $response = $this->withToken($token)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'presence-online',
            ])
            ->assertOk()
            ->assertJsonStructure(['auth', 'channel_data']);

        $channelData = json_decode($response->json('channel_data'), true, flags: JSON_THROW_ON_ERROR);

        $this->assertSame((string) $user->id, $channelData['user_id']);
        $this->assertSame([
            'id' => $user->id,
            'name' => 'Alice',
            'avatar_url' => $user->avatar_url,
        ], $channelData['user_info']);
        $this->assertArrayNotHasKey('email', $channelData['user_info']);
        $this->assertArrayNotHasKey('avatar_path', $channelData['user_info']);
    }

    public function test_global_online_presence_channel_requires_authentication(): void
    {
        $this->postJson('/broadcasting/auth', [
            'socket_id' => '1234.5678',
            'channel_name' => 'presence-online',
        ])->assertUnauthorized();
    }

    public function test_outsider_cannot_authorize_room_channels(): void
    {
        [$room] = $this->ownedRoom();
        $outsider = User::factory()->create();
        $token = $outsider->createToken('broadcast')->plainTextToken;

        $this->withToken($token)
            ->postJson('/broadcasting/auth', [
                'socket_id' => '1234.5678',
                'channel_name' => 'presence-room.'.$room->id,
            ])
            ->assertForbidden();
    }

    private function ownedRoom(): array
    {
        $owner = User::factory()->create();
        $room = Room::create(['owner_id' => $owner->id, 'name' => 'Room']);
        $room->memberships()->create([
            'user_id' => $owner->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        return [$room, $owner];
    }
}
