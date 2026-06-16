<?php

namespace App\Http\Controllers;

use App\Models\Room;
use App\Services\LiveKitTokenService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LiveKitTokenController extends Controller
{
    public function __invoke(
        Request $request,
        Room $room,
        LiveKitTokenService $tokenService,
    ): JsonResponse {
        $this->authorize('view', $room);

        if (! config('livekit.url') || ! config('livekit.api_key') || ! config('livekit.api_secret')) {
            abort(503, 'LiveKit is not configured.');
        }

        return response()->json([
            'token' => $tokenService->create($request->user(), $room),
            'url' => config('livekit.url'),
            'room' => 'room_'.$room->id,
        ]);
    }
}
