<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\LinkPreviewController;
use App\Http\Controllers\LiveKitTokenController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoomController;
use App\Http\Controllers\RoomInviteController;
use App\Http\Controllers\RoomMemberController;
use App\Http\Controllers\RoomMessageController;
use App\Http\Controllers\RoomVoiceController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');

Route::middleware(['auth:sanctum', 'update.last_seen'])->group(function () {
    Route::get('/me', [ProfileController::class, 'show']);
    Route::patch('/me', [ProfileController::class, 'update'])->middleware('throttle:media');
    Route::patch('/me/account', [AccountController::class, 'update']);
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::post('/logout-all', [AuthController::class, 'logoutAll']);

    Route::post('/link-preview', LinkPreviewController::class)
        ->middleware('throttle:link-preview');

    Route::get('/users/search', [UserController::class, 'search']);
    Route::get('/users/{user}', [UserController::class, 'show']);

    Route::get('/rooms', [RoomController::class, 'index']);
    Route::post('/rooms', [RoomController::class, 'store'])->middleware('throttle:media');
    Route::get('/rooms/{room}', [RoomController::class, 'show']);
    Route::patch('/rooms/{room}', [RoomController::class, 'update'])->middleware('throttle:media');
    Route::delete('/rooms/{room}', [RoomController::class, 'destroy']);
    Route::get('/rooms/{room}/members', [RoomMemberController::class, 'index']);
    Route::get('/rooms/{room}/voice-participants', [RoomVoiceController::class, 'index']);
    Route::post('/rooms/{room}/voice/join', [RoomVoiceController::class, 'join']);
    Route::post('/rooms/{room}/voice/heartbeat', [RoomVoiceController::class, 'heartbeat']);
    Route::post('/rooms/{room}/voice/leave', [RoomVoiceController::class, 'leave']);
    Route::patch('/rooms/{room}/voice/state', [RoomVoiceController::class, 'updateState']);

    Route::post('/rooms/{room}/invites', [RoomInviteController::class, 'store'])
        ->middleware('throttle:invites');
    Route::post('/invites/{token}/accept', [RoomInviteController::class, 'accept'])
        ->middleware('throttle:invites');

    Route::get('/rooms/{room}/messages', [RoomMessageController::class, 'index']);
    Route::post('/rooms/{room}/messages', [RoomMessageController::class, 'store'])
        ->middleware('throttle:media');
    Route::delete('/rooms/{room}/messages/{message}', [RoomMessageController::class, 'destroy']);

    Route::get('/rooms/{room}/livekit-token', LiveKitTokenController::class)
        ->middleware('throttle:livekit');
    Route::post('/rooms/{room}/livekit-token', LiveKitTokenController::class)
        ->middleware('throttle:livekit');
});
