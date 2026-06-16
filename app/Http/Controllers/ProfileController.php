<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateProfileRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class ProfileController extends Controller
{
    public function show(Request $request): JsonResponse
    {
        return response()->json(['user' => $request->user()]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $user = $request->user();
        $attributes = $request->safe()->only('name');
        $oldAvatar = null;

        if ($request->hasFile('avatar')) {
            $oldAvatar = $user->avatar_path;
            $attributes['avatar_path'] = $request->file('avatar')->store('avatars', 'public');
        }

        $user->update($attributes);

        if ($oldAvatar) {
            Storage::disk('public')->delete($oldAvatar);
        }

        return response()->json(['user' => $user->fresh()]);
    }
}
