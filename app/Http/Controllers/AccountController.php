<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAccountRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\PersonalAccessToken;

class AccountController extends Controller
{
    public function update(UpdateAccountRequest $request): JsonResponse
    {
        $user = $request->user();
        $attributes = $request->safe()->only(['name', 'email']);
        $passwordChanged = $request->filled('password');

        if ($passwordChanged) {
            $attributes['password'] = Hash::make($request->string('password')->toString());
        }

        $user->update($attributes);

        if ($passwordChanged) {
            $currentToken = $user->currentAccessToken();
            $tokens = $user->tokens();

            if ($currentToken instanceof PersonalAccessToken) {
                $tokens->whereKeyNot($currentToken->getKey());
            }

            $tokens->delete();
        }

        return response()->json(['user' => $user->fresh()]);
    }
}
