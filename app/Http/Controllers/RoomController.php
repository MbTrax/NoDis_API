<?php

namespace App\Http\Controllers;

use App\Events\RoomUpdated;
use App\Http\Requests\StoreRoomRequest;
use App\Http\Requests\UpdateRoomRequest;
use App\Models\Room;
use App\Models\RoomMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class RoomController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $rooms = $request->user()
            ->rooms()
            ->with('owner:id,name,avatar_path')
            ->withCount('members')
            ->latest('rooms.created_at')
            ->get();

        return response()->json(['data' => $rooms]);
    }

    public function store(StoreRoomRequest $request): JsonResponse
    {
        $room = DB::transaction(function () use ($request) {
            $attributes = $request->safe()->only(['name', 'description']);

            if ($request->hasFile('avatar')) {
                $attributes['avatar_path'] = $request->file('avatar')->store('room-avatars', 'public');
            }

            $room = $request->user()->ownedRooms()->create($attributes);
            $room->memberships()->create([
                'user_id' => $request->user()->id,
                'role' => RoomMember::ROLE_OWNER,
                'joined_at' => now(),
            ]);

            return $room;
        });

        return response()->json([
            'data' => $room->load('owner:id,name,avatar_path')->loadCount('members'),
        ], 201);
    }

    public function show(Room $room): JsonResponse
    {
        $this->authorize('view', $room);

        return response()->json([
            'data' => $room->load([
                'owner:id,name,avatar_path',
                'members:id,name,avatar_path',
            ])->loadCount('members'),
        ]);
    }

    public function update(UpdateRoomRequest $request, Room $room): JsonResponse
    {
        $this->authorize('update', $room);

        $attributes = $request->safe()->only(['name', 'description']);
        $oldAvatar = null;

        if ($request->hasFile('avatar')) {
            $oldAvatar = $room->avatar_path;
            $attributes['avatar_path'] = $request->file('avatar')->store('room-avatars', 'public');
        }

        $room->fill($attributes);
        $roomChanged = $room->isDirty();

        if ($roomChanged) {
            $room->save();
        }

        if ($oldAvatar) {
            Storage::disk('public')->delete($oldAvatar);
        }

        $room = $room->fresh()->load('owner:id,name,avatar_path')->loadCount('members');

        if ($roomChanged) {
            RoomUpdated::dispatch($room);
        }

        return response()->json([
            'data' => $room,
        ]);
    }

    public function destroy(Room $room): JsonResponse
    {
        $this->authorize('delete', $room);

        $files = $room->messages()->whereNotNull('image_path')->pluck('image_path')->all();
        if ($room->avatar_path) {
            $files[] = $room->avatar_path;
        }

        DB::transaction(fn () => $room->delete());
        Storage::disk('public')->delete($files);

        return response()->json(null, 204);
    }
}
