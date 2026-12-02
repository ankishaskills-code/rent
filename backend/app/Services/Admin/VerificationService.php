<?php

namespace App\Services\Admin;

use App\Models\OwnerProfile;
use App\Models\User;
use App\Models\Verification;
use App\Services\Audit\AuditLogger;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Verification documents are encrypted with the app key and stored on the private disk.
 * They are never publicly reachable; admins with `verifications.view_documents` stream them and each view is logged.
 */
class VerificationService
{
    public const VALIDITY_DAYS = 365;

    public function submit(User $user, array $data, UploadedFile $file): Verification
    {
        $path = 'verifications/'.$user->id.'/'.Str::uuid().'.enc';
        Storage::disk('local')->put($path, Crypt::encryptString(base64_encode($file->get())));

        $v = new Verification(collect($data)->only(['type', 'document_type', 'document_last4', 'property_id'])->all());
        $v->user_id = $user->id;
        $v->document_path = $path;
        $v->document_mime = $file->getMimeType();
        $v->document_size = $file->getSize();
        $v->status = 'pending';
        $v->save();

        if ($v->type === 'identity') {
            OwnerProfile::where('user_id', $user->id)->where('verification_status', '!=', 'verified')->update(['verification_status' => 'pending']);
        }
        AuditLogger::log('verification.submitted', $v, null, ['type' => $v->type]);

        return $v;
    }

    public function document(Verification $v): array
    {
        abort_unless($v->document_path && Storage::disk('local')->exists($v->document_path), 404, 'Document no longer available.');
        AuditLogger::log('verification.document_viewed', $v);

        return [base64_decode(Crypt::decryptString(Storage::disk('local')->get($v->document_path))), $v->document_mime ?? 'application/octet-stream'];
    }

    public function decide(Verification $v, User $admin, string $decision, ?string $reason, ?string $notes): Verification
    {
        $v->status = $decision;
        $v->reviewed_by = $admin->id;
        $v->reviewed_at = now();
        $v->rejection_reason = $decision === 'rejected' ? $reason : null;
        $v->admin_notes = $notes;
        $v->expires_at = $decision === 'verified' ? now()->addDays(self::VALIDITY_DAYS) : null;
        $v->save();

        if ($v->type === 'identity') {
            $profileStatus = $decision === 'verified' ? 'verified' : 'rejected';
            OwnerProfile::where('user_id', $v->user_id)->update([
                'verification_status' => $profileStatus, 'verified_at' => $decision === 'verified' ? now() : null,
            ]);
        }
        AuditLogger::log('verification.'.$decision, $v, null, ['reason' => $reason]);

        return $v;
    }

    /** Scheduled: expire verifications past validity and drop the owner badge. */
    public function expireDue(): int
    {
        $due = Verification::where('status', 'verified')->where('expires_at', '<=', now())->get();
        foreach ($due as $v) {
            $v->forceFill(['status' => 'expired'])->save();
            if ($v->type === 'identity') {
                OwnerProfile::where('user_id', $v->user_id)->update(['verification_status' => 'expired']);
            }
        }

        return $due->count();
    }
}
