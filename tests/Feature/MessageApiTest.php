<?php

namespace Tests\Feature;

use App\Events\MessageCreated;
use App\Events\MessageDeleted;
use App\Models\Message;
use App\Models\Room;
use App\Models\RoomMember;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class MessageApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_member_can_send_text_or_image_and_event_is_dispatched(): void
    {
        Storage::fake('public');
        Event::fake([MessageCreated::class]);
        [$room, $user] = $this->ownedRoom();
        Sanctum::actingAs($user);

        $this->postJson('/api/rooms/'.$room->id.'/messages', ['body' => 'Hello'])
            ->assertCreated()
            ->assertJsonPath('data.body', 'Hello');

        $imageResponse = $this->post('/api/rooms/'.$room->id.'/messages', [
            'image' => UploadedFile::fake()->image('message.jpg'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $imageMessage = Message::findOrFail($imageResponse->json('data.id'));
        Storage::disk('public')->assertExists($imageMessage->image_path);
        Event::assertDispatchedTimes(MessageCreated::class, 2);
    }

    public function test_message_requires_content_and_only_author_can_delete_it(): void
    {
        Event::fake([MessageDeleted::class]);
        [$room, $author] = $this->ownedRoom();
        $other = User::factory()->create();
        $room->memberships()->create([
            'user_id' => $other->id,
            'role' => RoomMember::ROLE_MEMBER,
            'joined_at' => now(),
        ]);

        Sanctum::actingAs($author);
        $this->postJson('/api/rooms/'.$room->id.'/messages', [])->assertUnprocessable();
        $message = $room->messages()->create([
            'user_id' => $author->id,
            'body' => 'Private',
        ]);

        Sanctum::actingAs($other);
        $this->deleteJson('/api/rooms/'.$room->id.'/messages/'.$message->id)->assertForbidden();

        Sanctum::actingAs($author);
        $this->deleteJson('/api/rooms/'.$room->id.'/messages/'.$message->id)->assertNoContent();

        Event::assertDispatched(MessageDeleted::class, function (MessageDeleted $event) use ($room, $message) {
            return $event->broadcastWith() === [
                'message_id' => $message->id,
                'room_id' => $room->id,
            ];
        });
    }

    private function ownedRoom(): array
    {
        $user = User::factory()->create();
        $room = Room::create(['owner_id' => $user->id, 'name' => 'Room']);
        $room->memberships()->create([
            'user_id' => $user->id,
            'role' => RoomMember::ROLE_OWNER,
            'joined_at' => now(),
        ]);

        return [$room, $user];
    }
}
