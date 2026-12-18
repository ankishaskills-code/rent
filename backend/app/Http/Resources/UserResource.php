<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** The authenticated user's own profile. Never use for other users (exposes phone). */
class UserResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'avatar_url' => $this->avatar_path ? \Storage::disk('public')->url($this->avatar_path) : null,
            'locale' => $this->locale,
            'status' => $this->status,
            'profile_hidden' => (bool) $this->profile_hidden,
            'has_password' => $this->password !== null,
            'roles' => $this->getRoleNames()->values(),
            // Signed up as "looking for a roommate", or has made a roommate profile: shown as a roommate, not a tenant.
            'looking_for_roommate' => $this->signup_as === 'roommate' || $this->roommateProfile()->exists(),
            // ['roommate'], ['tenant'] or ['roommate', 'tenant'] — shown on the account as "Roommate, Tenant".
            'seeker_types' => $this->seekerTypes(),
            'needs_tenant_registration' => $this->needsTenantRegistration(),
            'permissions' => $this->when($this->isAdmin(), fn () => $this->getAllPermissions()->pluck('name')->values()),
            'owner_profile' => $this->whenLoaded('ownerProfile', fn () => $this->ownerProfile?->only(
                ['type', 'business_name', 'rera_number', 'gstin', 'about', 'verification_status'])),
            'tenant_profile' => $this->whenLoaded('tenantProfile', fn () => $this->tenantProfile?->only(
                ['gender', 'occupation', 'occupation_type', 'preferred_city_id'])),
            'phone_verified_at' => $this->phone_verified_at,
            'created_at' => $this->created_at,
        ];
    }
}
