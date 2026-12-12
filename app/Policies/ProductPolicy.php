<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function update(User $user, Product $product): bool
    {
        return $user->businessProfile?->id === $product->business_id
            && $user->businessProfile->canSell();
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->businessProfile?->id === $product->business_id
            && $user->businessProfile->canSell();
    }
}
