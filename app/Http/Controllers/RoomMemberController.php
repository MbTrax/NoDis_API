<?php

namespace App\Http\Controllers;

use App\Models\Room;
use Illuminate\Http\JsonResponse;

class RoomMemberController extends Controller
{
    public function index(Room $room): JsonResponse
    {
        $this->authorize('view', $room);

        $members = $room->memberships()
            ->with('user:id,name,avatar_path')
            ->orderBy('joined_at')
            ->orderBy('id')
            ->get()
            ->map(fn ($membership) => [
                'id' => $membership->user->id,
                'name' => $membership->user->name,
                'avatar_url' => $membership->user->avatar_url,
                'role' => $membership->role,
                'joined_at' => $membership->joined_at?->toISOString(),
            ]);

        return response()->json(['data' => $members]);
    }
}
