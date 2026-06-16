<?php

namespace App\Models;

use App\Events\RoomMemberRemoved;
use App\Events\VoiceParticipantLeft;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoomMember extends Model
{
    use HasFactory;

    public const ROLE_OWNER = 'owner';

    public const ROLE_MEMBER = 'member';

    protected $fillable = [
        'room_id',
        'user_id',
        'role',
        'joined_at',
    ];

    protected $casts = [
        'joined_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(function (RoomMember $membership) {
            $deleted = RoomVoiceParticipant::query()
                ->where('room_id', $membership->room_id)
                ->where('user_id', $membership->user_id)
                ->delete();

            if ($deleted > 0) {
                VoiceParticipantLeft::dispatch($membership->room_id, $membership->user_id);
            }
        });

        static::deleted(function (RoomMember $membership) {
            RoomMemberRemoved::dispatch($membership->room_id, $membership->user_id);
        });
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
