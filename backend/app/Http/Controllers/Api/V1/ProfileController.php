<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class ProfileController extends Controller
{
    /** GET /me */
    public function show(Request $request): UserResource
    {
        return new UserResource($request->user()->load('ownerProfile', 'tenantProfile'));
    }

    /** PATCH /me */
    public function update(Request $request): UserResource
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'min:2', 'max:80'],
            'email' => ['sometimes', 'nullable', 'email:rfc', 'max:150', Rule::unique('users', 'email')->ignore($user->id)],
            'locale' => ['sometimes', Rule::in(['en', 'hi'])],
            'profile_hidden' => ['sometimes', 'boolean'],
            'tenant_profile.gender' => ['sometimes', 'nullable', Rule::in(['male', 'female', 'other'])],
            'tenant_profile.occupation' => ['sometimes', 'nullable', 'string', 'max:100'],
            'tenant_profile.occupation_type' => ['sometimes', 'nullable', Rule::in(['student', 'working', 'other'])],
            'tenant_profile.preferred_city_id' => ['sometimes', 'nullable', 'exists:cities,id'],
            'owner_profile.business_name' => ['sometimes', 'nullable', 'string', 'max:120'],
            'owner_profile.rera_number' => ['sometimes', 'nullable', 'string', 'max:50'],
            'owner_profile.gstin' => ['sometimes', 'nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z\d]Z[A-Z\d]$/'],
            'owner_profile.about' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($user, $data) {
            if (array_key_exists('email', $data) && $data['email'] !== $user->email) {
                $user->email_verified_at = null;
            }
            $user->fill(collect($data)->only(['name', 'email', 'locale'])->all());
            if (array_key_exists('profile_hidden', $data)) {
                $user->profile_hidden = (bool) $data['profile_hidden'];
            }
            $user->save();

            if (isset($data['tenant_profile'])) {
                $user->tenantProfile()->updateOrCreate(['user_id' => $user->id], $data['tenant_profile']);
            }
            if (isset($data['owner_profile'])) {
                abort_unless($user->ownerProfile, 403, 'Add an owner role first.');
                $user->ownerProfile->update($data['owner_profile']);
            }
        });

        return new UserResource($user->fresh()->load('ownerProfile', 'tenantProfile'));
    }

    /** POST /me/avatar */
    public function avatar(Request $request): UserResource
    {
        $request->validate(['avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:3072', 'dimensions:min_width=100,min_height=100']]);
        $user = $request->user();
        $old = $user->avatar_path;
        // Re-encode to WebP: strips EXIF (incl. GPS location) and anything that isn't image data.
        $processed = app(\App\Services\Listings\ImageProcessor::class)->process($request->file('avatar')->getRealPath());
        $path = 'avatars/'.$user->id.'-'.bin2hex(random_bytes(6)).'.webp';
        Storage::disk('public')->put($path, $processed['variants']['thumb'], 'public');
        $user->forceFill(['avatar_path' => $path])->save();
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return new UserResource($user->load('ownerProfile', 'tenantProfile'));
    }

    /** POST /me/roles — add a self-registrable role (e.g. a tenant who also wants to list a property). */
    public function addRole(Request $request): UserResource
    {
        $data = $request->validate(['role' => ['required', Rule::in(config('rentmatch.self_registration_roles'))]]);
        $user = $request->user();
        if ($data['role'] === 'tenant' && $user->signup_as === 'roommate' && ! $user->also_tenant) {
            // "Yes, register me as a tenant too": same account, same free unlocks.
            $user->forceFill(['also_tenant' => true])->save();
            AuditLogger::log('user.role_added', $user, null, ['role' => 'tenant', 'also' => 'roommate']);
        }
        if (! $user->hasRole($data['role'])) {
            AuthController::assignSelfRole($user, $data['role']);
            AuditLogger::log('user.role_added', $user, null, ['role' => $data['role']]);
        }

        return new UserResource($user->fresh()->load('ownerProfile', 'tenantProfile'));
    }

    /** PUT /me/password — set (first time) or change password. */
    public function password(Request $request): JsonResponse
    {
        $user = $request->user();
        $data = $request->validate([
            'current_password' => [$user->password ? 'required' : 'nullable', 'string'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);

        if ($user->password && ! Hash::check($data['current_password'], $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'Current password is incorrect.']);
        }

        $user->password = $data['password'];
        $user->save();
        // Keep this session, sign out other devices.
        $user->tokens()->where('id', '!=', $user->currentAccessToken()?->id)->delete();
        AuditLogger::log('user.password_changed', $user);

        return response()->json(['message' => 'Password updated.']);
    }

    /** DELETE /me — request account deletion (processed after a grace period). */
    public function requestDeletion(Request $request): JsonResponse
    {
        $request->validate(['reason' => ['nullable', 'string', 'max:500']]);
        $user = $request->user();
        $user->forceFill(['status' => 'deletion_requested', 'deletion_requested_at' => now()])->save();
        $user->tokens()->delete();
        AuditLogger::log('user.deletion_requested', $user, null, ['reason' => $request->input('reason')]);

        return response()->json([
            'message' => 'Account deletion requested. Your listings are hidden now; the account will be deleted after 30 days. Log in again before then to cancel.',
        ]);
    }
}
