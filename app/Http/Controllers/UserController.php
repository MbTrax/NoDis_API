<?php

namespace App\Http\Controllers;

use App\Http\Requests\SearchUserRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserController extends Controller
{
    public function show(Request $request, User $user): JsonResponse
    {
        $currentUserId = $request->user()->id;

        $mutualRooms = $user->rooms()
            ->select(['rooms.id', 'rooms.name', 'rooms.avatar_path'])
            ->whereHas('members', fn ($query) => $query->whereKey($currentUserId))
            ->orderBy('rooms.name')
            ->orderBy('rooms.id')
            ->get()
            ->map(fn ($room) => [
                'id' => $room->id,
                'name' => $room->name,
                'avatar_url' => $room->avatar_url,
            ]);

        return response()->json([
            'data' => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $user->avatar_url,
                'created_at' => $user->created_at?->toISOString(),
                'last_seen_at' => $user->last_seen_at?->toISOString(),
                'mutual_rooms' => $mutualRooms,
            ],
        ]);
    }

    public function search(SearchUserRequest $request): JsonResponse
    {
        $query = addcslashes($request->validated('q'), '%_\\');

        $users = User::query()
            ->select(['id', 'name', 'avatar_path'])
            ->where(function ($builder) use ($query) {
                $builder
                    ->where('name', 'like', '%'.$query.'%')
                    ->orWhere('email', 'like', '%'.$query.'%');
            })
            ->orderBy('name')
            ->limit(20)
            ->get()
            ->map(fn (User $user) => [
                'id' => $user->id,
                'name' => $user->name,
                'avatar_url' => $user->avatar_url,
            ]);

        return response()->json(['data' => $users]);
    }
}
