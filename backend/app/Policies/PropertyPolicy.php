<?php

namespace App\Policies;

use App\Models\Property;
use App\Models\User;

class PropertyPolicy
{
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['owner', 'pg_owner', 'agent']);
    }

    /** Owners manage their own listings; a suspended listing is locked for the owner. */
    public function update(User $user, Property $property): bool
    {
        return ($property->user_id === $user->id && $property->status !== Property::SUSPENDED)
            || $this->assisting($user, $property);
    }

    public function delete(User $user, Property $property): bool
    {
        return $property->user_id === $user->id;
    }

    public function viewOwn(User $user, Property $property): bool
    {
        return $property->user_id === $user->id || $this->assisting($user, $property);
    }

    /** Staff posting a listing for an owner may work on it only while it is still a draft. */
    private function assisting(User $user, Property $property): bool
    {
        return $property->user_id !== $user->id && $property->status === Property::DRAFT
            && $user->can('listings.manage') && request()->is('api/v1/admin/*');
    }

    public function moderate(User $user): bool
    {
        return $user->can('listings.approve');
    }
}
