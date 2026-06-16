<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomVoiceParticipant extends Model
{
    use HasFactory;

    protected $fillable = [
        'room_id',
        'user_id',
        'mic_enabled',
        'screen_sharing',
        'last_heartbeat_at',
        'joined_at',
    ];

    protected $casts = [
        'mic_enabled' => 'boolean',
        'screen_sharing' => 'boolean',
        'last_heartbeat_at' => 'datetime',
        'joined_at' => 'datetime',
    ];

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function toVoicePayload(): array
    {
        $this->loadMissing('user:id,name,avatar_path');

        return [
            'user_id' => $this->user_id,
            'name' => $this->user->name,
            'avatar_url' => $this->user->avatar_url,
            'mic_enabled' => $this->mic_enabled,
            'screen_sharing' => $this->screen_sharing,
            'joined_at' => $this->joined_at?->toISOString(),
            'last_heartbeat_at' => $this->last_heartbeat_at?->toISOString(),
        ];
    }
}
