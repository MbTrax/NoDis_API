<?php

namespace App\Events;

use App\Models\RoomVoiceParticipant;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class VoiceParticipantUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public int $roomId;

    public array $participant;

    public function __construct(RoomVoiceParticipant $participant)
    {
        $participant->loadMissing('user:id,name,avatar_path');
        $this->roomId = $participant->room_id;
        $this->participant = $participant->toVoicePayload();
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('room.'.$this->roomId),
        ];
    }

    public function broadcastAs(): string
    {
        return 'VoiceParticipantUpdated';
    }

    public function broadcastWith(): array
    {
        return [
            'room_id' => $this->roomId,
            'participant' => $this->participant,
        ];
    }
}
