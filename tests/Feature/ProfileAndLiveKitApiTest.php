<?php

namespace Tests\Feature;

use App\Models\Room;
use App\Models\RoomMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProfileAndLiveKitApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_upload_avatar(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        Sanctum::actingAs($user);

        $this->patch('/api/me', [
            'name' => 'Updated',
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('user.name', 'Updated')
            ->assertJsonPath('user.avatar_url', '/storage/'.User::firstOrFail()->getRawOriginal('avatar_path'));

        Storage::disk('public')->assertExists(User::firstOrFail()->getRawOriginal('avatar_path'));
    }

    public function test_livekit_token_contains_room_and_publish_grants(): void
    {
        config()->set('livekit.url', 'wss://livekit.example.com');
        config()->set('livekit.api_key', 'test-key');
        config()->set('livekit.api_secret', 'test-secret');

        $user = User::factory()->create(['name' => 'Alice']);
        $room = Room::create(['owner_id' => $user->id, 'name' => 'Voice']);
        $room->memberships()->create([
            'user_id' => $user->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);
        Sanctum::actingAs($user);

        $response = $this->postJson('/api/rooms/'.$room->id.'/livekit-token')
            ->assertOk()
            ->assertJsonPath('room', 'room_'.$room->id);

        $this->getJson('/api/rooms/'.$room->id.'/livekit-token')
            ->assertOk()
            ->assertJsonPath('room', 'room_'.$room->id);

        $payload = json_decode($this->base64UrlDecode(explode('.', $response->json('token'))[1]), true);

        $this->assertSame((string) $user->id, $payload['sub']);
        $this->assertSame('Alice', $payload['name']);
        $this->assertSame('room_'.$room->id, $payload['video']['room']);
        $this->assertTrue($payload['video']['roomJoin']);
        $this->assertTrue($payload['video']['canPublish']);
        $this->assertTrue($payload['video']['canSubscribe']);
        $this->assertTrue($payload['video']['canPublishData']);
    }

    private function base64UrlDecode(string $value): string
    {
        return base64_decode(strtr($value, '-_', '+/'));
    }
}
