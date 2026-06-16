<?php

namespace App\Services;

use App\Models\Room;
use App\Models\User;
use Illuminate\Support\Str;
use RuntimeException;

class LiveKitTokenService
{
    public function create(User $user, Room $room): string
    {
        $apiKey = config('livekit.api_key');
        $apiSecret = config('livekit.api_secret');

        if (! is_string($apiKey) || $apiKey === '' || ! is_string($apiSecret) || $apiSecret === '') {
            throw new RuntimeException('LiveKit API credentials are not configured.');
        }

        $now = time();
        $header = [
            'alg' => 'HS256',
            'typ' => 'JWT',
        ];
        $payload = [
            'iss' => $apiKey,
            'sub' => (string) $user->id,
            'name' => $user->name,
            'nbf' => $now - 5,
            'iat' => $now,
            'exp' => $now + (int) config('livekit.token_ttl', 3600),
            'jti' => (string) Str::uuid(),
            'video' => [
                'roomJoin' => true,
                'room' => 'room_'.$room->id,
                'canPublish' => true,
                'canSubscribe' => true,
                'canPublishData' => true,
            ],
        ];

        $segments = [
            $this->base64UrlEncode(json_encode($header, JSON_THROW_ON_ERROR)),
            $this->base64UrlEncode(json_encode($payload, JSON_THROW_ON_ERROR)),
        ];
        $signature = hash_hmac('sha256', implode('.', $segments), $apiSecret, true);
        $segments[] = $this->base64UrlEncode($signature);

        return implode('.', $segments);
    }

    private function base64UrlEncode(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }
}
