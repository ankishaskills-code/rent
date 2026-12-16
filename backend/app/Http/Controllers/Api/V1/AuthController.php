<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\OwnerProfile;
use App\Models\TenantProfile;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\FirebaseTokenVerifier;
use App\Services\Auth\OtpService;
use App\Services\Auth\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function __construct(private OtpService $otp) {}

    /** POST /auth/otp/send */
    public function sendOtp(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'purpose' => ['sometimes', Rule::in(OtpService::PURPOSES)],
        ]);
        if ($this->usesFirebase()) {
            return response()->json(['message' => 'Please update the app to log in.', 'code' => 'use_firebase'], 409);
        }
        $phone = $this->phone($data['phone']);
        $purpose = $data['purpose'] ?? 'auth';

        // For password reset, don't reveal whether the number is registered.
        $exists = User::where('phone', $phone)->exists();
        if ($purpose === 'reset_password' && ! $exists) {
            return response()->json(['message' => 'If this number is registered, an OTP has been sent.']);
        }

        $this->otp->send($phone, $purpose, $request->ip());

        return response()->json([
            'message' => $purpose === 'reset_password' ? 'If this number is registered, an OTP has been sent.' : 'OTP sent.',
            'expires_in' => config('rentmatch.otp.ttl_minutes') * 60,
            'resend_in' => config('rentmatch.otp.resend_seconds'),
            'is_registered' => $purpose === 'auth' ? $exists : null,
        ]);
    }

    /** Sign-up no longer offers "agent"; an older app that still sends it gets a normal owner account. */
    public static function agentToOwner(Request $request): void
    {
        if ($request->input('role') === 'agent') {
            $request->merge(['role' => 'owner']);
        }
    }

    /** POST /auth/otp/verify — logs in, or registers a new account. */
    public function verifyOtp(Request $request): JsonResponse
    {
        self::agentToOwner($request);
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => ['required', 'digits:'.config('rentmatch.otp.length')],
            'name' => ['nullable', 'string', 'min:2', 'max:80'],
            'role' => ['nullable', Rule::in(config('rentmatch.self_registration_roles'))],
            'signup_as' => ['nullable', Rule::in(['roommate'])],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        if ($this->usesFirebase()) {
            return response()->json(['message' => 'Please update the app to log in.', 'code' => 'use_firebase'], 409);
        }
        $phone = $this->phone($data['phone']);
        $this->otp->verify($phone, 'auth', $data['code']);

        return $this->loginOrRegister($phone, $data, $request);
    }

    /** POST /auth/firebase — phone verified by Firebase Authentication; logs in or registers. */
    public function firebase(Request $request, FirebaseTokenVerifier $verifier): JsonResponse
    {
        self::agentToOwner($request);
        $data = $request->validate([
            'id_token' => ['required', 'string', 'max:4096'],
            'name' => ['nullable', 'string', 'min:2', 'max:80'],
            'role' => ['nullable', Rule::in(config('rentmatch.self_registration_roles'))],
            'signup_as' => ['nullable', Rule::in(['roommate'])],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        abort_unless($this->usesFirebase(), 404);

        $phone = PhoneNumber::normalize($verifier->verifyPhoneToken($data['id_token']))
            ?? throw ValidationException::withMessages(['id_token' => 'Only Indian mobile numbers can sign up.']);

        // New number and no name yet: ask for name and role, then the client sends the same token again
        // (Firebase ID tokens stay valid for an hour). No account is created until then.
        if (empty($data['name']) && ! User::withTrashed()->where('phone', $phone)->exists()) {
            return response()->json(['needs_signup' => true, 'phone' => '+'.$phone]);
        }

        return $this->loginOrRegister($phone, $data, $request);
    }

    /** Shared by OTP and Firebase login once the phone number is proven. */
    private function loginOrRegister(string $phone, array $data, Request $request): JsonResponse
    {
        $isNew = false;
        $user = User::withTrashed()->where('phone', $phone)->first();

        if ($user?->trashed()) {
            throw ValidationException::withMessages(['phone' => 'This account has been deleted. Contact support to restore it.']);
        }

        if (! $user) {
            $isNew = true;
            $user = DB::transaction(function () use ($phone, $data) {
                $user = User::create(['phone' => $phone, 'name' => $data['name'] ?? null]);
                if (($data['signup_as'] ?? null) === 'roommate') {
                    $user->forceFill(['signup_as' => 'roommate'])->save();
                }
                $user->forceFill(['phone_verified_at' => now()])->save();
                $this->assignSelfRole($user, $data['role'] ?? 'tenant');

                return $user;
            });
            AuditLogger::log('user.registered', $user, null, ['role' => $data['role'] ?? 'tenant'], $user->id);
        } elseif ($user->status === User::STATUS_SUSPENDED) {
            return response()->json(['message' => 'Your account has been suspended. Contact support.', 'code' => 'account_suspended'], 403);
        } elseif ($user->status === User::STATUS_DELETION_REQUESTED) {
            // Logging back in within the grace period cancels the deletion request.
            $user->forceFill(['status' => User::STATUS_ACTIVE, 'deletion_requested_at' => null])->save();
            AuditLogger::log('user.deletion_cancelled', $user, null, null, $user->id);
        }

        return $this->issueToken($user, $request, $data['device_name'] ?? null, $isNew);
    }

    /** POST /auth/login — phone + password. */
    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'string', 'max:200'],
            'device_name' => ['nullable', 'string', 'max:100'],
        ]);
        $phone = $this->phone($data['phone']);
        $key = 'login:'.$phone.'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($key, 5)) {
            return response()->json(['message' => 'Too many login attempts. Try again later.',
                'retry_after' => RateLimiter::availableIn($key)], 429);
        }

        $user = User::where('phone', $phone)->first();
        if (! $user || ! $user->password || ! Hash::check($data['password'], $user->password)) {
            RateLimiter::hit($key, 900);
            throw ValidationException::withMessages(['phone' => 'Invalid phone number or password.']);
        }
        RateLimiter::clear($key);

        if ($user->status === User::STATUS_SUSPENDED) {
            return response()->json(['message' => 'Your account has been suspended. Contact support.', 'code' => 'account_suspended'], 403);
        }
        if ($user->status === User::STATUS_DELETION_REQUESTED) {
            $user->forceFill(['status' => User::STATUS_ACTIVE, 'deletion_requested_at' => null])->save();
        }

        return $this->issueToken($user, $request, $data['device_name'] ?? null);
    }

    /** POST /auth/password/reset — with OTP (forgot password). */
    public function resetPassword(Request $request): JsonResponse
    {
        $data = $request->validate([
            'phone' => ['required', 'string', 'max:20'],
            'code' => [Rule::requiredIf(! $this->usesFirebase()), 'nullable', 'digits:'.config('rentmatch.otp.length')],
            'id_token' => [Rule::requiredIf($this->usesFirebase()), 'nullable', 'string', 'max:4096'],
            'password' => ['required', 'confirmed', Password::min(8)->letters()->numbers()],
        ]);
        $phone = $this->phone($data['phone']);
        if ($this->usesFirebase()) {
            // The Firebase token must prove the same number the reset is for.
            if (PhoneNumber::normalize(app(FirebaseTokenVerifier::class)->verifyPhoneToken($data['id_token'])) !== $phone) {
                throw ValidationException::withMessages(['id_token' => 'This code was sent to a different number.']);
            }
        } else {
            $this->otp->verify($phone, 'reset_password', $data['code']);
        }

        $user = User::where('phone', $phone)->firstOrFail();
        $user->password = $data['password'];
        $user->save();
        $user->tokens()->delete(); // sign out everywhere
        AuditLogger::log('user.password_reset', $user, null, null, $user->id);

        return response()->json(['message' => 'Password updated. Please log in again.']);
    }

    /** POST /auth/logout */
    public function logout(Request $request): JsonResponse
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Logged out.']);
    }

    /** POST /auth/logout-all */
    public function logoutAll(Request $request): JsonResponse
    {
        $request->user()->tokens()->delete();

        return response()->json(['message' => 'Logged out from all devices.']);
    }

    /** GET /auth/sessions */
    public function sessions(Request $request): JsonResponse
    {
        $currentId = $request->user()->currentAccessToken()?->id;

        return response()->json(['data' => $request->user()->tokens()->latest('last_used_at')->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'device_name' => $t->name,
                'last_used_at' => $t->last_used_at,
                'created_at' => $t->created_at,
                'is_current' => $t->id === $currentId,
            ])]);
    }

    /** DELETE /auth/sessions/{id} */
    public function revokeSession(Request $request, int $id): JsonResponse
    {
        $deleted = $request->user()->tokens()->whereKey($id)->delete();
        abort_unless($deleted, 404);

        return response()->json(['message' => 'Session revoked.']);
    }

    private function issueToken(User $user, Request $request, ?string $device, bool $isNew = false): JsonResponse
    {
        $user->forceFill(['last_login_at' => now()])->save();
        \App\Services\Devices\DeviceLinks::record($user, $request);
        $token = $user->createToken(substr($device ?: ($request->userAgent() ?: 'device'), 0, 100));

        return response()->json([
            'token' => $token->plainTextToken,
            'token_type' => 'Bearer',
            'is_new_user' => $isNew,
            'user' => new UserResource($user->load('ownerProfile', 'tenantProfile')),
        ], $isNew ? 201 : 200);
    }

    public static function assignSelfRole(User $user, string $role): void
    {
        $user->assignRole($role);
        if (in_array($role, ['owner', 'pg_owner', 'agent'], true)) {
            OwnerProfile::firstOrCreate(['user_id' => $user->id], ['type' => $role]);
        } else {
            TenantProfile::firstOrCreate(['user_id' => $user->id]);
        }
    }

    private function usesFirebase(): bool
    {
        return config('rentmatch.auth.phone_provider') === 'firebase';
    }

    private function phone(string $input): string
    {
        return PhoneNumber::normalize($input)
            ?? throw ValidationException::withMessages(['phone' => 'Enter a valid 10-digit Indian mobile number.']);
    }
}
