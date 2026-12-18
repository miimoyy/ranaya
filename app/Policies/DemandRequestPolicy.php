<?php

namespace App\Policies;

use App\Models\DemandRequest;
use App\Models\User;

class DemandRequestPolicy
{
    public function view(User $user, DemandRequest $demandRequest): bool
    {
        if ($user->isAdmin() || $demandRequest->user_id === $user->id) {
            return true;
        }

        $business = $user->businessProfile;

        return $business !== null
            && $business->isApproved()
            && $business->category_id === $demandRequest->category_id
            && normalize_city($business->city) === normalize_city($demandRequest->city);
    }
}
