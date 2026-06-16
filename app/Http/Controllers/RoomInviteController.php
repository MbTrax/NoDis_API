<?php

namespace App\Http\Controllers;

use App\Events\RoomMemberJoined;
use App\Models\Room;
use App\Models\RoomInvite;
use App\Models\RoomMember;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class RoomInviteController extends Controller
{
    public function store(Request $request, Room $room): JsonResponse
    {
        $this->authorize('createInvite', $room);

        $validated = $request->validate([
            'expires_at' => ['nullable', 'date', 'after:now'],
        ]);

        $invite = $room->invites()->create([
            'token' => Str::random(64),
            'created_by' => $request->user()->id,
            'expires_at' => $validated['expires_at'] ?? null,
        ]);

        return response()->json([
            'data' => $invite,
            'token' => $invite->token,
            'accept_url' => url('/api/invites/'.$invite->token.'/accept'),
        ], 201);
    }

    public function accept(Request $request, string $token): JsonResponse
    {
        $membership = null;

        $invite = DB::transaction(function () use ($request, $token, &$membership) {
            $invite = RoomInvite::where('token', $token)->lockForUpdate()->firstOrFail();

            if ($invite->used_at !== null) {
                abort(410, 'Invite has already been used.');
            }

            if ($invite->expires_at?->isPast()) {
                abort(410, 'Invite has expired.');
            }

            $membership = RoomMember::firstOrCreate(
                [
                    'room_id' => $invite->room_id,
                    'user_id' => $request->user()->id,
                ],
                [
                    'role' => RoomMember::ROLE_MEMBER,
                    'joined_at' => now(),
                ],
            );

            $invite->update([
                'used_by' => $request->user()->id,
                'used_at' => now(),
            ]);

            return $invite;
        });

        if ($membership->wasRecentlyCreated) {
            RoomMemberJoined::dispatch($membership->load('user:id,name,avatar_path'));
        }

        return response()->json([
            'message' => $membership->wasRecentlyCreated
                ? 'Invite accepted.'
                : 'Invite accepted; user was already a room member.',
            'data' => $invite->room()->withCount('members')->first(),
        ]);
    }
}
