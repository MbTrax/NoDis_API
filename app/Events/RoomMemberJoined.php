<?php

namespace App\Events;

use App\Models\RoomMember;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class RoomMemberJoined implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public function __construct(public RoomMember $membership)
    {
        $this->membership->loadMissing('user');
    }

    public function broadcastOn(): array
    {
        return [
            new PrivateChannel('room.'.$this->membership->room_id),
        ];
    }

    public function broadcastAs(): string
    {
        return 'RoomMemberJoined';
    }

    public function broadcastWith(): array
    {
        return [
            'user_id' => $this->membership->user_id,
            'user_name' => $this->membership->user->name,
            'user_avatar_url' => $this->membership->user->avatar_url,
            'role' => $this->membership->role,
            'joined_at' => $this->membership->joined_at?->toISOString(),
        ];
    }
}
