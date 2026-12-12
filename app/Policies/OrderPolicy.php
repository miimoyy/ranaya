<?php

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        if ($user->isAdmin() || $order->user_id === $user->id) {
            return true;
        }

        $business = $user->businessProfile;

        return $business !== null
            && $order->orderBusinesses()->where('business_id', $business->id)->exists();
    }

    public function update(User $user, Order $order): bool
    {
        $business = $user->businessProfile;

        return $business !== null
            && $order->orderBusinesses()->where('business_id', $business->id)->exists();
    }
}
