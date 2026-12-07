<?php

namespace App\Policies;

use App\Models\Miner;
use App\Models\User;

class MinerPolicy
{
    public function view(User $user, Miner $miner): bool
    {
        return $miner->user_id === $user->id;
    }

    public function updatePool(User $user, Miner $miner): bool
    {
        return $miner->user_id === $user->id;
    }
}
