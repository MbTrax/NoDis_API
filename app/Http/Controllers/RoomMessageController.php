<?php

namespace App\Http\Controllers;

use App\Events\MessageCreated;
use App\Events\MessageDeleted;
use App\Http\Requests\StoreMessageRequest;
use App\Models\Message;
use App\Models\Room;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class RoomMessageController extends Controller
{
    public function index(Request $request, Room $room): JsonResponse
    {
        $this->authorize('view', $room);

        $perPage = min(max($request->integer('per_page', 50), 1), 100);
        $messages = $room->messages()
            ->with('user:id,name,avatar_path')
            ->latest('id')
            ->paginate($perPage);

        return response()->json($messages);
    }

    public function store(StoreMessageRequest $request, Room $room): JsonResponse
    {
        $this->authorize('view', $room);

        $attributes = [
            'user_id' => $request->user()->id,
            'body' => $request->input('body'),
        ];

        if ($request->hasFile('image')) {
            $attributes['image_path'] = $request->file('image')->store('message-images', 'public');
        }

        $message = $room->messages()->create($attributes)->load('user:id,name,avatar_path');

        MessageCreated::dispatch($message);

        return response()->json(['data' => $message], 201);
    }

    public function destroy(Room $room, Message $message): JsonResponse
    {
        $this->authorize('view', $room);

        if ($message->room_id !== $room->id) {
            abort(404);
        }

        $this->authorize('delete', $message);

        $messageId = $message->id;
        $roomId = $message->room_id;
        $imagePath = $message->image_path;
        $message->delete();

        MessageDeleted::dispatch($messageId, $roomId);

        if ($imagePath) {
            Storage::disk('public')->delete($imagePath);
        }

        return response()->json(null, 204);
    }
}
