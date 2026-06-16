<?php

namespace App\Policies;

use App\Models\Room;
use App\Models\User;

class RoomPolicy
{
    public function view(User $user, Room $room): bool
    {
        return $room->members()->whereKey($user->id)->exists();
    }

    public function update(User $user, Room $room): bool
    {
        return $room->owner_id === $user->id;
    }

    public function delete(User $user, Room $room): bool
    {
        return $room->owner_id === $user->id;
    }

    public function createInvite(User $user, Room $room): bool
    {
        return $room->owner_id === $user->id;
    }
}
