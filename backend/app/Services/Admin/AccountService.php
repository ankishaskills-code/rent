<?php

namespace App\Services\Admin;

use App\Models\Property;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class AccountService
{
    public function suspend(User $target, User $admin, string $reason): void
    {
        $this->guardStaffTarget($target, $admin);
        $target->forceFill(['status' => User::STATUS_SUSPENDED, 'suspension_reason' => $reason, 'suspended_at' => now()])->save();
        $target->tokens()->delete();
        AuditLogger::log('user.suspended', $target, null, ['reason' => $reason]);
    }

    public function unsuspend(User $target): void
    {
        $target->forceFill(['status' => User::STATUS_ACTIVE, 'suspension_reason' => null, 'suspended_at' => null])->save();
        AuditLogger::log('user.unsuspended', $target);
    }

    /**
     * Permanently anonymises an account (after the deletion grace period, or on admin action).
     * Keeps rows needed for financial/audit records but removes personal data.
     */
    public function purge(User $user, ?int $actorId = null): void
    {
        DB::transaction(function () use ($user, $actorId) {
            $user->tokens()->delete();
            Property::where('user_id', $user->id)->get()->each(function (Property $p) {
                $p->forceFill(['status' => Property::SUSPENDED, 'address' => null, 'lat' => null, 'lng' => null])->save();
                $p->delete();
            });
            $user->roommateProfile()->first()?->forceDelete();
            if ($user->avatar_path) {
                Storage::disk('public')->delete($user->avatar_path);
            }
            foreach ($user->hasMany(\App\Models\Verification::class)->get() as $v) {
                if ($v->document_path) {
                    Storage::disk('local')->delete($v->document_path);
                }
                $v->forceFill(['document_path' => null])->save();
            }
            DB::table('device_tokens')->where('user_id', $user->id)->delete();

            $user->forceFill([
                'name' => null, 'email' => null, 'password' => null, 'avatar_path' => null, 'remember_token' => null,
                'phone' => 'del'.$user->id, // unique placeholder; the real number is released for re-registration
                'status' => User::STATUS_DELETION_REQUESTED,
            ])->save();
            $user->delete(); // soft delete keeps foreign keys on payments/invoices intact
            AuditLogger::log('user.purged', $user, null, null, $actorId);
        });
    }

    /** Only super admins may act on staff accounts, nobody on themselves. */
    public function guardStaffTarget(User $target, User $admin): void
    {
        if ($target->id === $admin->id) {
            throw ValidationException::withMessages(['user' => 'You can\'t do this to your own account.'])->status(403);
        }
        if ($target->hasAnyRole(['admin', 'super_admin']) && ! $admin->hasRole('super_admin')) {
            throw ValidationException::withMessages(['user' => 'Only a super admin can act on staff accounts.'])->status(403);
        }
    }
}
