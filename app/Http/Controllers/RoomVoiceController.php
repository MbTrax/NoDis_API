<?php

namespace App\Http\Controllers;

use App\Events\VoiceParticipantJoined;
use App\Events\VoiceParticipantLeft;
use App\Events\VoiceParticipantUpdated;
use App\Models\Room;
use App\Models\RoomVoiceParticipant;
use App\Services\RoomVoiceParticipantService;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RoomVoiceController extends Controller
{
    public function __construct(
        private readonly RoomVoiceParticipantService $voiceParticipants,
    ) {}

    public function index(Room $room): JsonResponse
    {
        $this->authorize('view', $room);
        $this->voiceParticipants->removeStale($room);

        $participants = $room->voiceParticipants()
            ->with('user:id,name,avatar_path')
            ->orderBy('joined_at')
            ->orderBy('id')
            ->get()
            ->map(fn (RoomVoiceParticipant $participant) => $participant->toVoicePayload());

        return response()->json(['data' => $participants]);
    }

    public function join(Request $request, Room $room): JsonResponse
    {
        $this->authorize('view', $room);
        $validated = $request->validate($this->optionalStateRules());
        $this->voiceParticipants->removeStale($room);

        $participant = DB::transaction(function () use ($request, $room, $validated) {
            $now = now();
            $participant = $this->findOrCreateParticipant($room, $request->user()->id, $now);
            $participant->fill($this->stateFromRequest($request, $validated, defaultMissing: true));
            $participant->last_heartbeat_at = $now;
            $participant->joined_at ??= $now;
            $participant->save();

            return $participant->load('user:id,name,avatar_path');
        });

        VoiceParticipantJoined::dispatch($participant);

        return response()->json([
            'data' => $participant->toVoicePayload(),
        ]);
    }

    public function heartbeat(Request $request, Room $room): JsonResponse
    {
        $this->authorize('view', $room);
        $validated = $request->validate($this->optionalStateRules());
        $this->voiceParticipants->removeStale($room);

        [$participant, $stateChanged] = DB::transaction(function () use ($request, $room, $validated) {
            $now = now();
            $participant = $this->findOrCreateParticipant($room, $request->user()->id, $now);
            $wasRecentlyCreated = $participant->wasRecentlyCreated;
            $state = $this->stateFromRequest($request, $validated);
            $stateChanged = $wasRecentlyCreated || collect($state)->contains(
                fn (bool $value, string $key) => $participant->{$key} !== $value,
            );

            $participant->fill($state);
            $participant->last_heartbeat_at = $now;
            $participant->joined_at ??= $now;
            $participant->save();

            return [
                $participant->load('user:id,name,avatar_path'),
                $stateChanged,
            ];
        });

        if ($stateChanged) {
            VoiceParticipantUpdated::dispatch($participant);
        }

        return response()->json([
            'data' => $participant->toVoicePayload(),
        ]);
    }

    public function updateState(Request $request, Room $room): JsonResponse
    {
        $this->authorize('view', $room);
        $validated = $request->validate([
            'mic_enabled' => ['required_without:screen_sharing', 'boolean'],
            'screen_sharing' => ['required_without:mic_enabled', 'boolean'],
        ]);
        $this->voiceParticipants->removeStale($room);

        $participant = DB::transaction(function () use ($request, $room, $validated) {
            $participant = $room->voiceParticipants()
                ->where('user_id', $request->user()->id)
                ->lockForUpdate()
                ->first();

            if (! $participant) {
                abort(404, 'Voice participant not found.');
            }

            $participant->fill($this->stateFromRequest($request, $validated));
            $participant->last_heartbeat_at = now();
            $participant->save();

            return $participant->load('user:id,name,avatar_path');
        });

        VoiceParticipantUpdated::dispatch($participant);

        return response()->json([
            'data' => $participant->toVoicePayload(),
        ]);
    }

    public function leave(Request $request, Room $room): JsonResponse
    {
        $this->authorize('view', $room);

        $deleted = $room->voiceParticipants()
            ->where('user_id', $request->user()->id)
            ->delete();

        if ($deleted > 0) {
            VoiceParticipantLeft::dispatch($room->id, $request->user()->id);
        }

        return response()->json(null, 204);
    }

    private function findOrCreateParticipant(
        Room $room,
        int $userId,
        CarbonInterface $now,
    ): RoomVoiceParticipant {
        $participant = $room->voiceParticipants()
            ->where('user_id', $userId)
            ->lockForUpdate()
            ->first();

        if ($participant) {
            return $participant;
        }

        return $room->voiceParticipants()->createOrFirst(
            ['user_id' => $userId],
            [
                'mic_enabled' => false,
                'screen_sharing' => false,
                'last_heartbeat_at' => $now,
                'joined_at' => $now,
            ],
        );
    }

    private function stateFromRequest(
        Request $request,
        array $validated,
        bool $defaultMissing = false,
    ): array {
        $state = [];

        foreach (['mic_enabled', 'screen_sharing'] as $key) {
            if (array_key_exists($key, $validated)) {
                $state[$key] = $request->boolean($key);
            } elseif ($defaultMissing) {
                $state[$key] = false;
            }
        }

        return $state;
    }

    private function optionalStateRules(): array
    {
        return [
            'mic_enabled' => ['sometimes', 'boolean'],
            'screen_sharing' => ['sometimes', 'boolean'],
        ];
    }
}
