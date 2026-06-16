<?php

namespace App\Services;

use App\Events\VoiceParticipantLeft;
use App\Models\Room;
use App\Models\RoomVoiceParticipant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class RoomVoiceParticipantService
{
    public const HEARTBEAT_TTL_SECONDS = 30;

    /**
     * @return Collection<int, RoomVoiceParticipant>
     */
    public function removeStale(Room $room): Collection
    {
        $cutoff = now()->subSeconds(self::HEARTBEAT_TTL_SECONDS);

        $staleParticipants = DB::transaction(function () use ($room, $cutoff) {
            $participants = $room->voiceParticipants()
                ->whereNotNull('last_heartbeat_at')
                ->where('last_heartbeat_at', '<', $cutoff)
                ->lockForUpdate()
                ->get();

            if ($participants->isNotEmpty()) {
                RoomVoiceParticipant::whereKey($participants->modelKeys())->delete();
            }

            return $participants;
        });

        $staleParticipants->each(
            fn (RoomVoiceParticipant $participant) => VoiceParticipantLeft::dispatch(
                $participant->room_id,
                $participant->user_id,
            ),
        );

        return $staleParticipants;
    }
}
